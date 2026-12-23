<?php

namespace Tests\Unit;

use App\Services\VideoSource;
use App\Services\YouTubeFailure;
use PHPUnit\Framework\TestCase;

final class YouTubeFailureTest extends TestCase
{
    public function test_cpanel_python_discovery_preserves_the_configured_interpreter(): void
    {
        $preferred = '/opt/alt/python312/bin/python3.12';
        $paths = VideoSource::pythonCandidates('Linux', $preferred);
        $this->assertSame($preferred, $paths[0]);
        $this->assertSame($paths, array_unique($paths));
        $this->assertContains('/opt/alt/python313/bin/python3.13', $paths);
        $this->assertContains('/opt/alt/python311/bin/python3', $paths);
        $this->assertNotContains('/opt/alt/python39/bin/python3', $paths);
        $this->assertSame(['python'], VideoSource::pythonCandidates('Windows', 'python'));
    }

    public function test_library_load_failure_is_not_reported_as_a_youtube_timeout(): void
    {
        $failure = YouTubeFailure::fromOutput('error while loading shared libraries: libz.so.1: failed to map segment from shared object');
        $this->assertSame(503, $failure->getStatusCode());
        $this->assertStringContainsString('libraries', $failure->getMessage());
        $this->assertSame([], $failure->getHeaders());
    }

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
