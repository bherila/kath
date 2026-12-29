<?php

namespace App\Health;

/** Each connection is pinned to one prechecked address. Never follow redirects in cURL. */
class PublicTransport
{
    /** @return list<string> */
    public function addresses(string $host): array
    {
        return gethostbynamel($host.'.') ?: [];
    }

    /** @return array{int, ?string} */
    public function head(string $url, string $ip): array
    {
        $host = parse_url($url, PHP_URL_HOST);
        $port = parse_url($url, PHP_URL_SCHEME) === 'https' ? 443 : 80;
        $bytes = 0;
        $curl = curl_init($url);
        $configured = curl_setopt_array($curl, [
            CURLOPT_PROXY => '',
            CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"],
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT => 'ContentHealth/1.0',
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 4,
            // HEAD does not download a body. Limit the headers separately.
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$bytes): int {
                $bytes += strlen($line);

                return $bytes > 16384 ? 0 : strlen($line);
            },
        ]);
        if (! $configured || curl_exec($curl) === false) {
            return [0, null];
        }

        return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), curl_getinfo($curl, CURLINFO_REDIRECT_URL) ?: null];
    }
}
