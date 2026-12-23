<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

final class VideoSource
{
    public const BLOCK = 1048576;

    private const MAX = 500000000;

    public function resolve(string $id, int $height, int $seconds): array
    {
        abort_unless(function_exists('curl_init'), 503, 'YouTube import requires PHP cURL on this host.');
        $page = 'https://www.youtube.com/watch?v='.$id;
        $command = $this->runtime()['command'];
        if (! $command) {
            $info = $this->directFormats($page, $height);
        } else {
            $format = "bv[protocol=https][height<=$height][vcodec^=avc1]+ba[protocol=https][ext=m4a]/b[protocol=https][height<=$height][ext=mp4][vcodec^=avc1]";
            $process = new Process([...$command, '--ignore-config', '--no-cache-dir', '--no-playlist', '--no-warnings',
                '--socket-timeout', '7', '--extractor-retries', '1', '--simulate', '-f', $format,
                '--print', '%(.{id,duration,is_live,has_drm,requested_formats,url,filesize,http_headers,height})j', '--', $page],
                base_path());
            if (PHP_OS_FAMILY === 'Windows') {
                $windows = getenv('SystemRoot') ?: 'C:/Windows';
                $process->setEnv(['SystemRoot' => $windows, 'WINDIR' => $windows, 'TEMP' => sys_get_temp_dir(), 'TMP' => sys_get_temp_dir(),
                    'PATH' => (getenv('PATH') ?: '').';'.$windows.'/System32;C:/Program Files/nodejs']);
            }
            try {
                $process->setTimeout(26)->run();
            } catch (ProcessTimedOutException) {
                throw YouTubeFailure::fromOutput('timed out');
            } catch (\Throwable) {
                abort(503, 'The hosting provider could not run the YouTube importer. Choose a file or direct video link.');
            }
            if (! $process->isSuccessful()) {
                throw YouTubeFailure::fromOutput($process->getErrorOutput());
            }
            $info = json_decode(trim($process->getOutput()), true);
        }
        abort_if(($info['id'] ?? null) !== $id || ! empty($info['has_drm']) || ! empty($info['is_live']) || empty($info['duration']), 422,
            'Choose an available video with a known duration.');
        abort_if($info['duration'] > $seconds, 422, 'This video exceeds your plan duration.');
        $tracks = [];
        foreach ($info['requested_formats'] ?? [$info] as $track) {
            $url = $track['url'] ?? '';
            $this->checkUrl($url);
            $size = (int) ($track['filesize'] ?? 0);
            abort_unless($size > 0 && $size <= self::MAX, 422, 'Choose a video with a known size under 500 MB.');
            $tracks[] = ['url' => $url, 'size' => $size, 'block' => self::BLOCK, 'agent' => $track['http_headers']['User-Agent'] ?? 'Mozilla/5.0'];
        }
        abort_unless(count($tracks) >= 1 && count($tracks) <= 2 && array_sum(array_column($tracks, 'size')) <= self::MAX, 422, 'Choose a smaller video under 500 MB.');

        return $tracks;
    }

    public function diagnostic(): string
    {
        if (! function_exists('curl_init')) {
            return 'Enable the PHP cURL extension.';
        }

        return $this->runtime()['status'];
    }

    // The official zipapp does not extract shared libraries into the temp directory.
    private function pythonImporter(string $archive): ?array
    {
        if (! is_file($archive)) {
            return null;
        }
        foreach (self::pythonCandidates(PHP_OS_FAMILY, config('services.youtube.python')) as $python) {
            if (str_starts_with($python, '/') && ! @is_file($python)) {
                continue;
            }
            try {
                $probe = new Process([$python, '-I', '-B', '-c',
                    'import sys, ssl, zlib; sys.exit(sys.version_info < (3, 11))'], base_path());
                if ($probe->setTimeout(2)->run() === 0) {
                    return [$python, '-I', '-B', $archive];
                }
            } catch (RuntimeException) {
                // Other supported installations may still be available.
            }
        }

        return null;
    }

    /** @return list<string> */
    public static function pythonCandidates(string $os, ?string $configured): array
    {
        $paths = [$configured];
        if ($os === 'Linux') {
            $paths[] = 'python3';
            foreach ([14, 13, 12, 11] as $minor) {
                $paths[] = "/usr/bin/python3.$minor";
                $paths[] = "/usr/local/bin/python3.$minor";
                // CloudLinux can provide newer Python versions outside the default PATH.
                $bin = "/opt/alt/python3$minor/bin";
                $paths[] = "$bin/python3.$minor";
                $paths[] = "$bin/python3";
            }
        }

        return array_values(array_unique(array_filter($paths)));
    }

    private function runtime(): array
    {
        if (config('services.youtube.php_only')) {
            return ['command' => null, 'status' => 'Direct streams only. Set YOUTUBE_PHP_ONLY=false and clear the configuration cache.'];
        }
        if (! function_exists('proc_open')) {
            return ['command' => null, 'status' => 'Direct streams only. Ask the host whether proc_open is available for the domain PHP handler.'];
        }
        $downloader = 'tools/linux-x64/2026.12.12/yt-dlp';
        $python = $this->pythonImporter(base_path($downloader.'.pyz'));
        if (PHP_OS_FAMILY === 'Windows' && app()->environment('local')) {
            if ($python) {
                return ['status' => 'Python zipapp selected.', 'command' => [...$python, '--js-runtimes', 'node']];
            }

            return ['status' => 'Local Python importer selected.', 'command' => [config('services.youtube.python'), '-B', '-c',
                'import sys; sys.path.insert(0,sys.argv.pop(1)); import yt_dlp; yt_dlp.main()', storage_path('app/private/reel-python'),
                '--js-runtimes', 'node']];
        }
        $runtime = 'tools/linux-x64/0.18.0/qjs';
        if (PHP_OS_FAMILY !== 'Linux' || (function_exists('php_uname') && ! in_array(strtolower(php_uname('m')), ['x86_64', 'amd64', ''], true))) {
            return ['command' => null, 'status' => 'Direct streams only. The bundled importer requires Linux x86-64.'];
        }
        if (! $python && (! function_exists('is_executable') || ! is_executable(base_path($downloader)))) {
            return ['command' => null, 'status' => "Direct streams only. Check $downloader and its execute permission on this host."];
        }
        $command = $python ?? [base_path($downloader)];
        $status = $python ? "Python zipapp selected. Interpreter: {$python[0]}." : 'Standalone Linux importer selected. No compatible Python 3.11+ detected.';
        if (! function_exists('is_executable') || ! is_executable(base_path($runtime))) {
            return ['command' => $command, 'status' => "$status Check $runtime and its execute permission."];
        }

        return ['command' => [...$command, '--js-runtimes', 'quickjs:'.base_path($runtime)], 'status' => $status];
    }

    // PHP-only fallback for public recordings that expose direct, sized MP4 tracks.
    private function directFormats(string $page, int $height): array
    {
        try {
            $response = Http::accept('text/html')->timeout(12)->withoutRedirecting()->get($page);
        } catch (\Throwable) {
            abort(503, 'The host could not connect to YouTube. Choose a local file.');
        }
        if ($response->status() === 429) {
            throw YouTubeFailure::fromOutput('http error 429');
        }
        abort_unless($response->successful(), 503, 'YouTube did not return the video page to this host. Try later or choose a file.');
        $html = $response->body();
        $player = null;
        // Decode one JSON object without assuming which statement follows it.
        if (preg_match('/(?:\bytInitialPlayerResponse|window\[["\']ytInitialPlayerResponse["\']\])\s*=\s*\{/', $html, $match, PREG_OFFSET_CAPTURE)) {
            $start = $match[0][1] + strlen($match[0][0]) - 1;
            $depth = 0;
            $quoted = false;
            for ($i = $start, $length = strlen($html); $i < $length; $i++) {
                $char = $html[$i];
                if ($quoted && $char === '\\') {
                    $i++;
                } elseif ($char === '"') {
                    $quoted = ! $quoted;
                } elseif (! $quoted && $char === '{') {
                    $depth++;
                } elseif (! $quoted && $char === '}' && --$depth === 0) {
                    $player = json_decode(substr($html, $start, $i - $start + 1), true);
                    break;
                }
            }
        }
        $status = $player['playabilityStatus']['status'] ?? null;
        abort_if($status === 'LOGIN_REQUIRED', 503, 'YouTube asked this server to sign in. Public videos can be affected. Try later or choose a video file.');
        abort_if(! $status, 503, 'This host could not read the video details from YouTube. Try later or choose a file.');
        abort_unless($status === 'OK', 422, 'YouTube did not allow playback on this server. Try another recording or choose a file.');
        $details = $player['videoDetails'] ?? [];
        $video = $audio = null;
        foreach ($player['streamingData']['adaptiveFormats'] ?? [] as $format) {
            if (empty($format['url']) || empty($format['contentLength']) || isset($format['drmFamilies'])) {
                continue;
            }
            $entry = ['url' => $format['url'], 'filesize' => $format['contentLength'], 'height' => $format['height'] ?? 0, 'bitrate' => $format['bitrate'] ?? 0];
            if (str_contains($format['mimeType'], 'avc1') && $entry['height'] <= $height && $entry['height'] > ($video['height'] ?? 0)) {
                $video = $entry;
            }
            if (str_starts_with($format['mimeType'], 'audio/mp4') && $entry['bitrate'] > ($audio['bitrate'] ?? 0)) {
                $audio = $entry;
            }
        }
        $tracks = $video && $audio ? [$video, $audio] : [];
        if (! $tracks) {
            // Progressive MP4 streams include audio in the same file.
            $best = null;
            foreach ($player['streamingData']['formats'] ?? [] as $format) {
                $mime = $format['mimeType'] ?? '';
                $h = (int) ($format['height'] ?? 0);
                if (empty($format['url']) || isset($format['drmFamilies']) || ! str_contains($mime, 'avc1') || ! str_contains($mime, 'mp4a') || $h > $height || $h <= ($best['height'] ?? 0)) {
                    continue;
                }
                $this->checkUrl($format['url']);
                parse_str(parse_url($format['url'], PHP_URL_QUERY) ?? '', $query);
                $size = (int) ($format['contentLength'] ?? $query['clen'] ?? 0);
                if ($size > 0 && $size <= self::MAX) {
                    $best = ['url' => $format['url'], 'filesize' => $size, 'height' => $h];
                }
            }
            abort_unless($best, 503, 'This server could not obtain a direct MP4 from YouTube. Choose a file or direct video link.');
            $tracks = [$best];
        }

        return ['id' => $details['videoId'] ?? null, 'duration' => $details['lengthSeconds'] ?? 0, 'is_live' => $details['isLive'] ?? false, 'requested_formats' => $tracks];
    }

    private function checkUrl(string $url): void
    {
        abort_unless(preg_match('~\Ahttps://[a-z0-9.-]+\.googlevideo\.com/videoplayback\?[^\s\\\\#]+\z~iD', $url), 422, 'Unsupported stream address.');
    }

    public function read(array $track, int $offset): string
    {
        $this->checkUrl($track['url']);
        // Tickets issued before this deployment still use 2 MiB offsets.
        $block = $track['block'] ?? 2097152;
        abort_if($offset < 0 || $offset % $block !== 0 || $offset >= $track['size'], 416);
        $end = min($offset + $block, $track['size']) - 1;
        $size = $track['size'];
        $bytes = '';
        $ch = curl_init($track['url']);
        curl_setopt_array($ch, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => $track['agent'], CURLOPT_RANGE => "$offset-$end",
            CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 22,
            CURLOPT_WRITEFUNCTION => static function ($ch, $part) use (&$bytes, $end, $offset) {
                if (strlen($bytes) + strlen($part) > $end - $offset + 1) {
                    return 0;
                }
                $bytes .= $part;

                return strlen($part);
            },
            CURLOPT_HEADERFUNCTION => static function ($ch, $line) use (&$range) {
                if (stripos($line, 'Content-Range:') === 0) {
                    $range = trim(substr($line, 14));
                }

                return strlen($line);
            },
        ]);
        $ok = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        abort_if(in_array($status, [403, 410], true), 410, 'The stream has expired or was refused.');
        abort_unless($ok && strlen($bytes) === $end - $offset + 1 &&
            (($status === 206 && ($range ?? null) === "bytes $offset-$end/$size") || ($status === 200 && $offset === 0 && strlen($bytes) === $size)),
            502, 'Incomplete video transfer.');

        return $bytes;
    }
}
