<?php

namespace MBLSolutions\AuditLogging\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

class ClientIp
{
    /**
     * Published at https://www.cloudflare.com/ips-v4 and https://www.cloudflare.com/ips-v6.
     * Override with audit-logging.client_ip.trusted_networks when they change.
     *
     * @var array<int, string>
     */
    public const CLOUDFLARE_NETWORKS = [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    /**
     * The visitor's IP. The client IP header (CF-Connecting-IP by default) is used only when the
     * request came straight from a trusted network, so a caller can't fake it. Otherwise the peer address.
     */
    public static function resolve(Request $request): ?string
    {
        $header = config('audit-logging.client_ip.header', 'CF-Connecting-IP');
        $peer = self::peerAddress($request);

        if (! $header || $peer === null || ! IpUtils::checkIp($peer, self::trustedNetworks())) {
            return $peer;
        }

        $clientIp = $request->headers->get($header);

        return self::isIp($clientIp) ? $clientIp : $peer;
    }

    /**
     * The address that connected to us. On Vapor REMOTE_ADDR is always 127.0.0.1, and the runtime puts
     * API Gateway's source IP in X-Vapor-Source-Ip, replacing any value the caller sent.
     */
    private static function peerAddress(Request $request): ?string
    {
        if ($request->server('SERVER_SOFTWARE') === 'vapor') {
            $sourceIp = $request->headers->get('X-Vapor-Source-Ip');

            if (self::isIp($sourceIp)) {
                return $sourceIp;
            }
        }

        return $request->ip();
    }

    /**
     * @return array<int, string>
     */
    private static function trustedNetworks(): array
    {
        $networks = config('audit-logging.client_ip.trusted_networks');

        if (is_string($networks)) {
            $networks = array_filter(array_map('trim', explode(',', $networks)));
        }

        return $networks ?: self::CLOUDFLARE_NETWORKS;
    }

    private static function isIp(mixed $value): bool
    {
        return is_string($value) && filter_var($value, FILTER_VALIDATE_IP) !== false;
    }
}
