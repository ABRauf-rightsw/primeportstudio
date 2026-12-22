<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;

final class VideoSource
{
    public const BLOCK = 2097152;

    private const MAX = 500000000;

    public function resolve(string $id, int $height, int $seconds): array
    {
        abort_unless(function_exists('curl_init'), 503, 'YouTube import requires PHP cURL on this host.');
        $page = 'https://www.youtube.com/watch?v='.$id;
        $command = $this->command();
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
            } catch (\Throwable) {
                abort(503, 'The hosting provider could not run the YouTube importer. Choose a file or direct video link.');
            }
            if (! $process->isSuccessful()) {
                $error = strtolower($process->getErrorOutput());
                abort_if(preg_match('/sign in|login|private video|members.only|age.restricted|drm protected/', $error), 422,
                    'YouTube requires access to this recording. Choose another video or your original file.');
                abort_if(preg_match('/permission denied|cannot execute|failed to load|glibc|not found/', $error), 503,
                    'This host cannot start the YouTube importer. Use a file or direct video link.');
                abort(422, 'No accessible MP4 stream was returned by YouTube. Retry later or choose your recording.');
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
            $tracks[] = ['url' => $url, 'size' => $size, 'agent' => $track['http_headers']['User-Agent'] ?? 'Mozilla/5.0'];
        }
        abort_unless(count($tracks) >= 1 && count($tracks) <= 2 && array_sum(array_column($tracks, 'size')) <= self::MAX, 422, 'Choose a smaller video under 500 MB.');

        return $tracks;
    }

    private function command(): ?array
    {
        if (config('services.youtube.php_only') || ! function_exists('proc_open')) {
            return null;
        }
        if (PHP_OS_FAMILY === 'Windows' && app()->environment('local')) {
            return [config('services.youtube.python'), '-B', '-c',
                'import sys; sys.path.insert(0,sys.argv.pop(1)); import yt_dlp; yt_dlp.main()', storage_path('app/private/reel-python'),
                '--js-runtimes', 'node'];
        }
        $dir = base_path('tools/linux-x64');
        if (PHP_OS_FAMILY !== 'Linux' || (function_exists('php_uname') && php_uname('m') !== 'x86_64') || ! is_executable("$dir/yt-dlp") || ! is_executable("$dir/qjs")) {
            return null;
        }

        return ["$dir/yt-dlp", '--js-runtimes', "quickjs:$dir/qjs"];
    }

    // PHP-only fallback for public recordings that expose direct, sized MP4 tracks.
    private function directFormats(string $page, int $height): array
    {
        try {
            $html = Http::timeout(10)->withoutRedirecting()->get($page)->body();
        } catch (\Throwable) {
            abort(503, 'The host could not connect to YouTube. Choose a local file.');
        }
        preg_match('/ytInitialPlayerResponse\s*=\s*(\{.*?\})\s*;\s*(?:var |<\/script>)/s', $html, $match);
        $player = json_decode($match[1] ?? '', true);
        abort_unless(($player['playabilityStatus']['status'] ?? '') === 'OK', 422, 'YouTube did not provide a playable public recording. Choose your video file.');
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
        abort_unless($video && $audio, 422, 'Direct MP4 tracks are unavailable on this host. Choose a file or direct video link.');

        return ['id' => $details['videoId'] ?? null, 'duration' => $details['lengthSeconds'] ?? 0, 'is_live' => $details['isLive'] ?? false, 'requested_formats' => [$video, $audio]];
    }

    private function checkUrl(string $url): void
    {
        abort_unless(preg_match('~\Ahttps://[a-z0-9.-]+\.googlevideo\.com/videoplayback\?[^\s\\\\#]+\z~iD', $url), 422, 'Unsupported stream address.');
    }

    public function read(array $track, int $offset): string
    {
        $this->checkUrl($track['url']);
        abort_if($offset < 0 || $offset % self::BLOCK !== 0 || $offset >= $track['size'], 416);
        $end = min($offset + self::BLOCK, $track['size']) - 1;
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
