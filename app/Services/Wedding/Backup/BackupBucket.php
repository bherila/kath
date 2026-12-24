<?php

namespace App\Services\Wedding\Backup;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\StreamInterface;
use Throwable;

/**
 * The few S3 operations the backup needs, on either bucket. There is
 * deliberately no delete here. Files are streamed one part at a time.
 */
class BackupBucket
{
    /** Also the largest file sent in a single request. */
    public const PART_BYTES = 8 * 1024 * 1024;

    private const MAX_PARTS = 10_000;

    private function __construct(private readonly S3Client $client, private readonly string $bucket) {}

    public static function open(string $disk): self
    {
        // A client of its own rather than the shared disk's: with timeouts, so
        // a stalled connection cannot hang the run, and without the SDK's
        // optional CRC32 headers, which not every S3-compatible provider
        // accepts (each request carries Content-MD5 instead).
        $storage = Storage::build([
            ...(array) config("filesystems.disks.{$disk}"),
            'throw' => true,
            'http' => ['connect_timeout' => 10, 'timeout' => 300],
            'request_checksum_calculation' => 'when_required',
            'response_checksum_validation' => 'when_required',
        ]);

        if (! $storage instanceof AwsS3V3Adapter) {
            throw new BackupException("Disk [{$disk}] is not an S3 disk.");
        }

        return new self($storage->getClient(), (string) config("filesystems.disks.{$disk}.bucket"));
    }

    /**
     * @return array<string, array{size: int, etag: string}> by key, in key order
     */
    public function list(string $prefix): array
    {
        $objects = [];
        foreach ($this->client->getPaginator('ListObjectsV2', ['Bucket' => $this->bucket, 'Prefix' => $prefix]) as $page) {
            foreach ($page['Contents'] ?? [] as $object) {
                $objects[(string) $object['Key']] = [
                    'size' => (int) $object['Size'],
                    'etag' => trim((string) ($object['ETag'] ?? ''), '"'),
                ];
            }
        }

        return $objects;
    }

    /** Size of an object, or null when there is none. */
    public function size(string $key): ?int
    {
        try {
            return (int) $this->client->headObject(['Bucket' => $this->bucket, 'Key' => $key])['ContentLength'];
        } catch (AwsException $e) {
            if ($e->getStatusCode() === 404) {
                return null;
            }

            throw $e;
        }
    }

    /**
     * Open an object for streaming. With $etag, storage refuses (HTTP 412) if
     * the object has changed since it was listed.
     *
     * @return array{body: StreamInterface, size: int, content_type: string, etag_is_md5: bool}
     */
    public function read(string $key, ?string $etag = null): array
    {
        $result = $this->client->getObject([
            'Bucket' => $this->bucket,
            'Key' => $key,
            // Not buffered to disk first, and no limit on the whole download,
            // only on how long storage may go quiet.
            '@http' => ['stream' => true, 'timeout' => 0, 'read_timeout' => 60],
            ...($etag !== null ? ['IfMatch' => '"'.$etag.'"'] : []),
        ]);

        return [
            'body' => $result['Body'],
            'size' => (int) $result['ContentLength'],
            'content_type' => (string) ($result['ContentType'] ?? '') ?: 'application/octet-stream',
            // Multipart ETags ("…-12") and those of KMS or customer-key
            // encrypted objects are not the MD5 of the content.
            'etag_is_md5' => preg_match('/^"?[0-9a-f]{32}"?$/', (string) ($result['ETag'] ?? '')) === 1
                && ! str_starts_with((string) ($result['ServerSideEncryption'] ?? ''), 'aws:kms')
                && empty($result['SSECustomerAlgorithm']),
        ];
    }

    /** Read a small object whole. */
    public function contents(string $key): string
    {
        $object = $this->read($key);

        return $object['size'] === 0 ? '' : $this->readExactly($object['body'], $object['size']);
    }

    /**
     * Stream $body to $key. The length and any expected checksum are checked
     * before the object is committed, so a cut-off or altered read never
     * becomes an object. Storage checks each request against its Content-MD5.
     *
     * @return string SHA-256 of what was stored
     */
    public function write(string $key, StreamInterface $body, int $size, string $contentType, ?string $md5 = null, ?string $sha256 = null): string
    {
        $target = ['Bucket' => $this->bucket, 'Key' => $key];
        $hashes = ['md5' => hash_init('md5'), 'sha256' => hash_init('sha256')];
        $next = function (int $bytes) use ($body, $hashes): string {
            $chunk = $bytes === 0 ? '' : $this->readExactly($body, $bytes);
            hash_update($hashes['md5'], $chunk);
            hash_update($hashes['sha256'], $chunk);

            return $chunk;
        };
        $verify = function () use ($hashes, $md5, $sha256): string {
            $actual = hash_final($hashes['sha256']);
            if (($md5 !== null && ! hash_equals($md5, hash_final($hashes['md5'])))
                || ($sha256 !== null && ! hash_equals($sha256, $actual))) {
                throw new BackupException('The content read does not match its checksum.');
            }

            return $actual;
        };

        if ($size <= self::PART_BYTES) {
            $content = $next($size);
            $actual = $verify();
            $this->client->putObject([...$target, 'Body' => $content, 'ContentType' => $contentType, 'ContentMD5' => $this->contentMd5($content)]);
        } else {
            $partSize = max(self::PART_BYTES, (int) ceil($size / self::MAX_PARTS));
            $upload = [...$target, 'UploadId' => $this->client->createMultipartUpload([...$target, 'ContentType' => $contentType])['UploadId']];

            try {
                $parts = [];
                for ($sent = 0; $sent < $size; $sent += strlen($content)) {
                    $content = $next(min($partSize, $size - $sent));
                    $number = count($parts) + 1;
                    $result = $this->client->uploadPart([...$upload, 'PartNumber' => $number, 'Body' => $content, 'ContentMD5' => $this->contentMd5($content)]);
                    $parts[] = ['PartNumber' => $number, 'ETag' => $result['ETag']];
                }
                $actual = $verify();
                $this->client->completeMultipartUpload([...$upload, 'MultipartUpload' => ['Parts' => $parts]]);
            } catch (Throwable $e) {
                try {
                    $this->client->abortMultipartUpload($upload);
                } catch (Throwable) {
                    // Left for the bucket's rule for incomplete uploads.
                }

                throw $e;
            }
        }

        if ($this->size($key) !== $size) {
            throw new BackupException('The stored copy has the wrong size.');
        }

        return $actual;
    }

    private function readExactly(StreamInterface $body, int $bytes): string
    {
        $content = '';
        while (strlen($content) < $bytes) {
            $chunk = $body->read($bytes - strlen($content));
            if ($chunk === '') {
                throw new BackupException('Storage stopped sending before the end of the file.');
            }
            $content .= $chunk;
        }

        return $content;
    }

    private function contentMd5(string $content): string
    {
        return base64_encode(md5($content, true));
    }
}
