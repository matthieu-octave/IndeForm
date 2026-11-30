<?php

namespace Tests\Feature;

use Tests\TestCase;

class ServerTimingTest extends TestCase
{
    public function test_web_pages_expose_server_timing_without_data(): void
    {
        $header = $this->get('/mentions-legales')->assertOk()->headers->get('Server-Timing');

        $this->assertMatchesRegularExpression('/^app;dur=[\d.]+;desc="PHP total", db;dur=[\d.]+;desc="\d+ SQL"$/', $header);
    }
}
