<?php

namespace App\Services;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class YouTubeFailure extends HttpException
{
    public static function fromOutput(string $output): self
    {
        // Never return raw importer output, signed URLs or account information.
        $error = strtolower($output);

        return match (true) {
            (bool) preg_match('/error while loading shared libraries|failed to map segment from shared object/', $error) => new self(503, 'The host could not load the video importer libraries. Ask the site administrator to check Python and hosting permissions.'),
            (bool) preg_match('/private video|video is private|members.only|join this channel|age.restricted|confirm your age|drm protected/', $error) => new self(422, 'YouTube restricts access to this video. Choose another video or your original file.'),
            (bool) preg_match('/not a bot|unusual traffic|automated queries|too many requests|http error 429/', $error) => new self(503, 'YouTube is limiting requests from this network. Public videos can be affected. Try later or choose a video file.'),
            (bool) preg_match('/sign in|login required|log in/', $error) => new self(422, 'YouTube asked this importer to sign in. The video may still be public. Try later or choose a video file.'),
            (bool) preg_match('/permission denied|cannot execute|failed to load|glibc|no such file or directory|no module named/', $error) => new self(503, 'This host cannot start the YouTube importer. Use a file or direct video link.'),
            (bool) preg_match('/timed out|connection reset|temporarily unavailable|http error 50[0234]|requested format is not available|challenge solving failed/', $error) => new self(503, 'YouTube did not return a usable stream. Try again later or choose a video file.', null, ['Retry-After' => '3']),
            default => new self(422, 'No accessible MP4 stream was returned by YouTube. Retry later or choose your recording.'),
        };
    }
}
