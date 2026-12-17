<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/__test-client-ip', fn () => response(request()->ip().'|'.request()->getScheme()));
    }

    public function test_visitor_address_is_read_through_cloudflare(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '104.22.112.49'])
            ->withHeaders(['X-Forwarded-For' => '5.6.7.8', 'X-Forwarded-Proto' => 'https'])
            ->get('/__test-client-ip')
            ->assertSeeText('5.6.7.8|https');
    }

    public function test_spoofed_header_before_cloudflare_is_ignored(): void
    {
        // Cloudflare appends the real address after whatever the visitor sent.
        $this->withServerVariables(['REMOTE_ADDR' => '172.67.157.237'])
            ->withHeaders(['X-Forwarded-For' => '9.9.9.9, 5.6.7.8'])
            ->get('/__test-client-ip')
            ->assertSeeText('5.6.7.8|');
    }

    public function test_direct_request_cannot_spoof_its_address(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->withHeaders(['X-Forwarded-For' => '5.6.7.8'])
            ->get('/__test-client-ip')
            ->assertSeeText('203.0.113.10|');
    }
}
