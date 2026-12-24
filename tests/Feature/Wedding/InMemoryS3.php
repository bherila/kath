<?php

namespace Tests\Feature\Wedding;

use Aws\CommandInterface;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Closure;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\RequestInterface;

/**
 * Storage for a real S3Client to talk to in tests: set it as a disk's
 * `handler`. Behaves like S3 where the backup depends on it (ETags, If-Match,
 * Content-MD5, multipart, atomic puts) and records every operation. Anything
 * it does not know, deletes included, fails the test.
 */
class InMemoryS3
{
    /** @var array<string, array{body: string, type: string, etag: string}> */
    public array $objects = [];

    /** @var list<array{string, string}> operation and key */
    public array $calls = [];

    /** Called before each operation; may return an S3 error code to fail with. */
    public ?Closure $intercept = null;

    /** @var array<string, array{type: string, parts: array<int, string>}> */
    public array $uploads = [];

    public function put(string $key, string $body, string $type = 'application/octet-stream', ?string $etag = null): void
    {
        $this->objects[$key] = ['body' => $body, 'type' => $type, 'etag' => $etag ?? md5($body)];
    }

    /** @return list<string> */
    public function keys(string $prefix = ''): array
    {
        $keys = array_values(array_filter(array_keys($this->objects), fn (string $key): bool => str_starts_with($key, $prefix)));
        sort($keys);

        return $keys;
    }

    /** @return list<string> keys written, in order */
    public function written(): array
    {
        return array_values(array_map(
            fn (array $call): string => $call[1],
            array_filter($this->calls, fn (array $call): bool => in_array($call[0], ['PutObject', 'CompleteMultipartUpload'], true)),
        ));
    }

    public function __invoke(CommandInterface $command, RequestInterface $request): PromiseInterface
    {
        $name = $command->getName();
        $key = (string) ($command['Key'] ?? $command['Prefix']);
        $this->calls[] = [$name, $key];

        $error = $this->intercept === null ? null : ($this->intercept)($name, $key, $this);
        if ($error !== null) {
            return $this->fail($command, $error, 403);
        }

        $body = (string) $request->getBody();
        if (in_array($name, ['PutObject', 'UploadPart'], true) && $command['ContentMD5'] !== base64_encode(md5($body, true))) {
            return $this->fail($command, 'BadDigest', 400);
        }

        $object = $this->objects[$key] ?? null;
        if (in_array($name, ['GetObject', 'HeadObject'], true)) {
            if ($object === null) {
                return $this->fail($command, $name === 'GetObject' ? 'NoSuchKey' : 'NotFound', 404);
            }
            if (isset($command['IfMatch']) && $command['IfMatch'] !== '"'.$object['etag'].'"') {
                return $this->fail($command, 'PreconditionFailed', 412);
            }
        }

        return Create::promiseFor(new Result(match ($name) {
            'ListObjectsV2' => ['Contents' => array_map(fn (string $key): array => [
                'Key' => $key,
                'Size' => strlen($this->objects[$key]['body']),
                'ETag' => '"'.$this->objects[$key]['etag'].'"',
            ], $this->keys($key))],
            'HeadObject' => ['ContentLength' => strlen($object['body'])],
            'GetObject' => [
                'Body' => Utils::streamFor($object['body']),
                'ContentLength' => strlen($object['body']),
                'ContentType' => $object['type'],
                'ETag' => '"'.$object['etag'].'"',
            ],
            'PutObject' => $this->store($key, $body, $command['ContentType'], md5($body)),
            'CreateMultipartUpload' => $this->startUpload($command['ContentType']),
            'UploadPart' => $this->storePart($command['UploadId'], $command['PartNumber'], $body),
            'CompleteMultipartUpload' => $this->completeUpload($key, $command['UploadId'], $command['MultipartUpload']['Parts']),
            'AbortMultipartUpload' => $this->abortUpload($command['UploadId']),
        }));
    }

    /** @return array{ETag: string} */
    private function store(string $key, string $body, string $type, string $etag): array
    {
        $this->put($key, $body, $type, $etag);

        return ['ETag' => '"'.$etag.'"'];
    }

    /** @return array{UploadId: string} */
    private function startUpload(string $type): array
    {
        $id = 'upload-'.count($this->calls);
        $this->uploads[$id] = ['type' => $type, 'parts' => []];

        return ['UploadId' => $id];
    }

    /** @return array{ETag: string} */
    private function storePart(string $uploadId, int $number, string $body): array
    {
        $this->uploads[$uploadId]['parts'][$number] = $body;

        return ['ETag' => '"'.md5($body).'"'];
    }

    /**
     * @param  list<array{PartNumber: int, ETag: string}>  $parts
     * @return array{ETag: string}
     */
    private function completeUpload(string $key, string $uploadId, array $parts): array
    {
        $upload = $this->uploads[$uploadId];
        unset($this->uploads[$uploadId]);
        $bodies = array_map(fn (array $part): string => $upload['parts'][$part['PartNumber']], $parts);

        return $this->store($key, implode('', $bodies), $upload['type'], self::multipartEtag($bodies));
    }

    /** @return array{} */
    private function abortUpload(string $uploadId): array
    {
        unset($this->uploads[$uploadId]);

        return [];
    }

    /** @param list<string> $parts */
    public static function multipartEtag(array $parts): string
    {
        return md5(implode('', array_map(fn (string $part): string => md5($part, true), $parts))).'-'.count($parts);
    }

    private function fail(CommandInterface $command, string $code, int $status): PromiseInterface
    {
        return Create::rejectionFor(new S3Exception("{$code} at https://storage.example.test", $command, [
            'code' => $code,
            'response' => new Response($status),
        ]));
    }
}
