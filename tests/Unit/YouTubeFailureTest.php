<?php

namespace Tests\Unit;

use App\Services\YouTubeFailure;
use PHPUnit\Framework\TestCase;

final class YouTubeFailureTest extends TestCase
{
    public function test_network_checks_do_not_mislabel_public_videos(): void
    {
        $limit = YouTubeFailure::fromOutput("Sign in to confirm you're not a bot");
        $this->assertSame(503, $limit->getStatusCode());
        $this->assertStringContainsString('network', $limit->getMessage());
        $this->assertSame([], $limit->getHeaders());
        $private = YouTubeFailure::fromOutput('Private video. Sign in to view.');
        $this->assertSame(422, $private->getStatusCode());
        $this->assertStringContainsString('restricts', $private->getMessage());
        $this->assertSame([], $private->getHeaders());
        $temporary = YouTubeFailure::fromOutput('Requested format is not available');
        $this->assertSame(['Retry-After' => '3'], $temporary->getHeaders());
    }
}
