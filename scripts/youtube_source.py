"""Stream an authorized public recording on the same PC. No cookies or media files."""
import re
import shutil
import subprocess
import sys
import threading
import os
try:
    from yt_dlp import YoutubeDL
    from yt_dlp.utils import DownloadError
except ImportError:
    print('YTDLP_MISSING')
    sys.exit(1)


def main():
    video_id, seconds, height = sys.argv[1:4]
    if not re.fullmatch(r'[a-zA-Z0-9_-]{11}', video_id):
        print('UNAVAILABLE')
        return 1
    ffmpeg = shutil.which(sys.argv[4] if len(sys.argv) > 4 else 'ffmpeg')
    if not ffmpeg:
        print('FFMPEG_MISSING')
        return 1

    url = "https://www.youtube.com/watch?v=" + video_id
    cap = min(int(height), 1080)
    options = {
        'ffmpeg_location': os.path.dirname(os.path.abspath(ffmpeg)),
        'quiet': True, 'no_warnings': True, 'noprogress': True,
        'cachedir': False, 'noplaylist': True, 'nopart': True,
        'socket_timeout': 15, 'retries': 1, 'extractor_retries': 0,
        'outtmpl': '-', 'logtostderr': True,
        'format': (f'bv[height<={cap}][vcodec^=avc1]+ba[ext=m4a]/'
                   f'b[height<={cap}][ext=mp4]/b[height<={cap}]'),
        'external_downloader': {'default': 'ffmpeg'},
        'external_downloader_args': {'ffmpeg_o': [
            '-f', 'mp4', '-movflags', 'frag_keyframe+empty_moov+default_base_moof',
            '-bsf:a', 'aac_adtstoasc', '-nostats',
        ]},
    }
    started = False
    try:
        with YoutubeDL(options) as ydl:
            info = ydl.extract_info(url, download=False)
            if (info.get('id') != video_id or info.get('is_live') or
                    info.get('has_drm') or not info.get('duration')):
                print('UNAVAILABLE')
                return 1
            if info['duration'] > int(seconds):
                print('LIMIT')
                return 1
            tracks = info.get('requested_formats') or [info]
            lengths = [f.get('filesize') or f.get('filesize_approx') or 0 for f in tracks]
            estimate = int(sum(lengths)) if all(lengths) else int(info.get('filesize_approx') or 0)
            if all(f.get('protocol') == 'https' for f in tracks):
                # Bounded reads over persistent connections on FFmpeg builds that support them.
                features = subprocess.run([ffmpeg, '-hide_banner', '-h', 'protocol=https'],
                                          stdout=subprocess.PIPE, stderr=subprocess.STDOUT, timeout=8)
                if b' -request_size ' in features.stdout:
                    ydl.params['external_downloader_args']['ffmpeg_i'] = [
                        '-multiple_requests', '1', '-request_size', '4194304',
                        '-short_seek_size', '262144',
                    ]
            print(f'READY {estimate}', flush=True)
            started = True
            ydl.process_info(info)
            return ydl._download_retcode
    except DownloadError as exc:
        if not started:
            restricted = any(word in str(exc).lower() for word in ('sign in', 'private', 'login', 'forbidden'))
            network = any(word in str(exc).lower() for word in ('timed out','network is unreachable','connection reset','getaddrinfo','certificate verify'))
            print('ACCESS' if restricted else 'NETWORK' if network else 'UNAVAILABLE')
        return 1


if __name__ == '__main__':
    timeout = threading.Timer(600, lambda: os._exit(1))
    timeout.daemon = True
    timeout.start()
    try:
        sys.exit(main())
    except Exception as exc:
        # Do not include media URLs, cookies or stderr in the response.
        print('IMPORT_ERROR:' + type(exc).__name__)
        sys.exit(1)
