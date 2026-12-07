<?php

namespace MBLSolutions\AuditLogging\Tests\Unit\Support;

use Illuminate\Http\Request;
use MBLSolutions\AuditLogging\Support\ClientIp;
use MBLSolutions\AuditLogging\Tests\LaravelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestDox;

class ClientIpTest extends LaravelTestCase
{
    private const CLOUDFLARE_EDGE = '173.245.48.10';
    private const VISITOR = '203.0.113.8';

    public static function requests(): array
    {
        return [
            'Cloudflare edge with the header' => [
                ['REMOTE_ADDR' => self::CLOUDFLARE_EDGE, 'HTTP_CF_CONNECTING_IP' => self::VISITOR],
                self::VISITOR,
            ],
            'Cloudflare IPv6 edge with an IPv6 header' => [
                ['REMOTE_ADDR' => '2606:4700::1', 'HTTP_CF_CONNECTING_IP' => '2001:db8::8'],
                '2001:db8::8',
            ],
            'Header sent straight to the origin is ignored' => [
                ['REMOTE_ADDR' => '198.51.100.7', 'HTTP_CF_CONNECTING_IP' => self::VISITOR],
                '198.51.100.7',
            ],
            'Invalid header falls back to the peer' => [
                ['REMOTE_ADDR' => self::CLOUDFLARE_EDGE, 'HTTP_CF_CONNECTING_IP' => 'not-an-ip'],
                self::CLOUDFLARE_EDGE,
            ],
            'No header falls back to the peer' => [
                ['REMOTE_ADDR' => self::CLOUDFLARE_EDGE],
                self::CLOUDFLARE_EDGE,
            ],
            'Vapor request from a Cloudflare edge' => [
                [
                    'SERVER_SOFTWARE' => 'vapor',
                    'REMOTE_ADDR' => '127.0.0.1',
                    'HTTP_X_VAPOR_SOURCE_IP' => self::CLOUDFLARE_EDGE,
                    'HTTP_CF_CONNECTING_IP' => self::VISITOR,
                ],
                self::VISITOR,
            ],
            'Vapor request sent straight to API Gateway' => [
                [
                    'SERVER_SOFTWARE' => 'vapor',
                    'REMOTE_ADDR' => '127.0.0.1',
                    'HTTP_X_VAPOR_SOURCE_IP' => '198.51.100.7',
                    'HTTP_CF_CONNECTING_IP' => self::VISITOR,
                ],
                '198.51.100.7',
            ],
            'X-Vapor-Source-Ip is ignored outside Vapor' => [
                [
                    'REMOTE_ADDR' => '198.51.100.7',
                    'HTTP_X_VAPOR_SOURCE_IP' => self::CLOUDFLARE_EDGE,
                    'HTTP_CF_CONNECTING_IP' => self::VISITOR,
                ],
                '198.51.100.7',
            ],
        ];
    }

    #[Test]
    #[TestDox('Uses the client IP header only when the request came from Cloudflare: $_dataName')]
    #[DataProvider('requests')]
    public function it_resolves_the_client_ip(array $server, string $expected): void
    {
        $this->assertSame($expected, ClientIp::resolve(Request::create('/test', 'GET', [], [], [], $server)));
    }

    #[Test]
    #[TestDox('An empty client IP header setting always uses the connecting address')]
    public function it_can_be_switched_off(): void
    {
        config(['audit-logging.client_ip.header' => '']);

        $request = Request::create('/test', 'GET', [], [], [], [
            'REMOTE_ADDR' => self::CLOUDFLARE_EDGE,
            'HTTP_CF_CONNECTING_IP' => self::VISITOR,
        ]);

        $this->assertSame(self::CLOUDFLARE_EDGE, ClientIp::resolve($request));
    }

    #[Test]
    #[TestDox('Trusted networks from config replace the Cloudflare ranges')]
    public function it_uses_the_configured_trusted_networks(): void
    {
        config(['audit-logging.client_ip.trusted_networks' => '10.0.0.0/8, 192.0.2.0/24']);

        $fromConfigured = Request::create('/test', 'GET', [], [], [], [
            'REMOTE_ADDR' => '192.0.2.5',
            'HTTP_CF_CONNECTING_IP' => self::VISITOR,
        ]);
        $fromCloudflare = Request::create('/test', 'GET', [], [], [], [
            'REMOTE_ADDR' => self::CLOUDFLARE_EDGE,
            'HTTP_CF_CONNECTING_IP' => self::VISITOR,
        ]);

        $this->assertSame(self::VISITOR, ClientIp::resolve($fromConfigured));
        $this->assertSame(self::CLOUDFLARE_EDGE, ClientIp::resolve($fromCloudflare));
    }
}
