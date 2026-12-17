<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

class TrustProxies extends Middleware
{
    /**
     * Cloudflare edge networks. book-li.com is served through Cloudflare, so the
     * connecting address is always a Cloudflare edge; trusting only these ranges lets
     * request()->ip() return the visitor's real address for rate limits and logs,
     * while a request that reaches the server directly cannot spoof X-Forwarded-For.
     * Source: https://www.cloudflare.com/ips/ (checked 2026-12-17).
     *
     * @var array<int, string>|string|null
     */
    protected $proxies = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
        '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
        '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
        '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    // Host and port are not taken from forwarded headers: Cloudflare can pass a
    // visitor-supplied X-Forwarded-Host through, which would allow host spoofing.
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_PROTO;
}
