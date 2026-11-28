<?php

namespace App\Support;

class PublicUrl
{
    /**
     * Whether the URL is HTTPS and every address its host resolves to is public, so outbound
     * requests can't be pointed at loopback, private-network or cloud metadata addresses.
     */
    public static function isPublic(string $url): bool
    {
        if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            return false;
        }

        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');

        if ($host === '') {
            return false;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        if ($addresses === []) {
            return false;
        }

        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
                || self::inNonPublicRange($address)) {
                return false;
            }
        }

        return true;
    }

    /**
     * IPv4 ranges PHP's private/reserved flags don't cover: carrier-grade NAT, IETF protocol assignments and
     * benchmarking networks.
     */
    private static function inNonPublicRange(string $address): bool
    {
        $ip = ip2long($address);

        if ($ip === false) {
            return false;
        }

        foreach (['100.64.0.0/10', '192.0.0.0/24', '198.18.0.0/15'] as $range) {
            [$network, $bits] = explode('/', $range);
            $mask = -1 << (32 - (int) $bits);

            if (($ip & $mask) === (ip2long($network) & $mask)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        return array_values(array_filter(array_map(
            fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null,
            $records,
        )));
    }
}
