<?php

namespace App\Health;

use App\Models\Site;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use InvalidArgumentException;

final class ExternalProbe
{
    public function __construct(private PublicTransport $transport) {}

    public function reachable(string $url): bool
    {
        try {
            $uri = new Uri($url);
            for ($hop = 0; $hop <= 3; $hop++) {
                $host = $uri->getHost();
                if (! in_array($uri->getScheme(), ['https', 'http'], true) || $uri->getUserInfo() !== '' || $uri->getPort() !== null
                    || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
                    || ! preg_match('/\.[a-z][a-z0-9-]*$/D', $host)
                    || preg_match('/\.(?:local|localhost|internal|lan|home|localdomain|onion|arpa)$/D', $host)
                    || $host === strtolower((string) Site::current()->primary_host)) {
                    return false;
                }

                // A records only. Reject the whole answer on any nonpublic or multicast address.
                $addresses = $this->transport->addresses($host);
                foreach ($addresses as $address) {
                    if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)
                        || (int) explode('.', $address)[0] >= 224) {
                        return false;
                    }
                }
                if (! $addresses) {
                    return false;
                }

                [$status, $redirect] = $this->transport->head((string) $uri->withFragment(''), $addresses[0]);
                if (! in_array($status, [301, 302, 303, 307, 308], true) || ! $redirect) {
                    // A site that refuses HEAD or bots is not evidence of a missing page.
                    return ($status >= 200 && $status < 300) || in_array($status, [401, 403, 405, 429], true);
                }
                $uri = UriResolver::resolve($uri, new Uri($redirect));
            }
        } catch (InvalidArgumentException) {
            return false;
        }

        return false;
    }
}
