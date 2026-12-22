"""Desktop queue worker. The current directory is a private per-job scratch folder."""
import array
import json
import math
import os
from pathlib import Path
import shutil
import subprocess
import sys
import time
from tempfile import TemporaryDirectory

# Keep the desktop importer's optional dependencies isolated from other projects.
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / "storage/app/private/reel-python"))

class Stop(Exception):
    pass

def check():
    if Path("cancel").exists():
        raise Stop("Cancelled.")

def report(stage, **data):
    check()
    temp = Path("next.json")
    temp.write_text(json.dumps(dict(stage=stage, **data)), encoding="utf8")
    for attempt in range(10):
        try:
            os.replace(temp, "status.json")
            return
        except PermissionError:
            time.sleep(.05)
    raise Stop("Could not update the local queue.")

def download():
    from yt_dlp.utils import DownloadError
    cap = settings["height"]
    # Prefer a direct MP4 pair over segmented HLS. Use only formats listed by
    # YouTube for this public video, refreshing metadata on each attempt.
    video = f"[height<={cap}][vcodec^=avc1]"
    direct = f"bv{video}[protocol=https]+ba[ext=m4a][protocol=https]"
    combined = f"b{video}[ext=mp4]"
    adaptive = f"bv{video}+ba[ext=m4a]"
    # Some recordings have an alternate HLS track but its size can be many
    # times larger than the direct download. Only use bounded alternatives.
    hls = f"bv{video}[protocol^=m3u8][filesize_approx<420M]+ba[ext=m4a][protocol^=m3u8]"
    formats = (f"{direct}/{adaptive}/{combined}", f"{hls}/{direct}/{adaptive}/{combined}",
               f"{combined}/{direct}/{adaptive}")
    for attempt, selector in enumerate(formats, 1):
        check()
        if attempt > 1:
            report("retry", attempt=attempt, attempts=len(formats))
            time.sleep(attempt)
            check()
        # An incomplete video/audio pair must never be reused with a different stream.
        with TemporaryDirectory(dir=".") as folder:
            try:
                download_once(selector, Path(folder))
                return
            except DownloadError as exc:
                detail = str(exc).lower()
                if any(x in detail for x in ("sign in", "login", "log in", "private video",
                                             "members-only", "members only", "age-restricted",
                                             "not available in your country", "drm protected")):
                    raise Stop("YouTube requires access to this video. Choose an accessible recording.")
                if "error 429" in detail or "too many requests" in detail:
                    raise Stop("YouTube is limiting requests. Wait a while before retrying.")
                if "video unavailable" in detail or "video has been removed" in detail:
                    raise Stop("This video is unavailable. Check the link or choose another video.")
                if attempt == len(formats):
                    if "error 403" in detail or "forbidden" in detail:
                        raise Stop("YouTube refused the stream (403). Retry later or choose a video file.")
                    if "requested format" in detail:
                        raise Stop("No compatible MP4 stream is available for this video.")
                    raise Stop("Could not download this recording. Check your connection and retry.")


def download_once(selector, folder):
    from yt_dlp import YoutubeDL
    from yt_dlp.utils import DownloadError
    sizes = {}
    last = estimate = 0

    def progress(event):
        nonlocal last
        check()
        sizes[event["filename"]] = event.get("downloaded_bytes") or 0
        size = sum(sizes.values())
        if size > 500_000_000:
            raise Stop("Video exceeds 500 MB. Try 720p or a shorter recording.")
        if time.monotonic() - last > .4 or event["status"] == "finished":
            report("download", size=size, total=estimate)
            last = time.monotonic()

    opts = dict(ffmpeg_location=str(Path(ffmpeg).parent), noplaylist=True,
                js_runtimes={'node': {}}, quiet=True, no_warnings=True, cachedir=False, noprogress=True,
                socket_timeout=15, retries=3, extractor_retries=1,
                skip_unavailable_fragments=False, concurrent_fragment_downloads=4, progress_hooks=[progress],
                outtmpl=str(folder / "source.%(ext)s"), merge_output_format="mp4",
                format=selector)
    with YoutubeDL(opts) as ydl:
        info = ydl.extract_info("https://www.youtube.com/watch?v="+settings["id"], download=False)
        if (info.get("id") != settings["id"] or info.get("is_live")
                or info.get("has_drm") or not info.get("duration")):
            raise Stop("Choose an accessible, completed recording.")
        if info["duration"] > settings["seconds"]:
            raise Stop("Video exceeds your plan's duration limit.")
        estimate = int(sum(t.get("filesize") or t.get("filesize_approx") or 0
                           for t in info.get("requested_formats") or [info]))
        if estimate > 500_000_000:
            raise Stop("Video exceeds 500 MB. Try 720p or a shorter recording.")
        report("download", size=0, total=estimate)
        if ydl.process_info(info) is False:
            raise DownloadError("Incomplete stream")
    source = folder / "source.mp4"
    if not source.is_file() or not 0 < source.stat().st_size <= 500_000_000:
        raise Stop("Could not prepare an MP4 under 500 MB. Try a shorter video.")
    check()
    os.replace(source, "source.mp4")

def report_progress(phase, percent, clip):
    if clip:
        completed, count = clip
        report("render", completed=completed, count=count, percent=percent)
    else:
        report("analyze", phase=phase, percent=percent)

def analysis_progress(path, phase, seconds, clip=None):
    # FFmpeg provides the timestamp of the last processed sample in microseconds.
    try:
        with path.open("rb") as stream:
            stream.seek(max(0, path.stat().st_size - 2048))
            for line in reversed(stream.read().splitlines()):
                if line.startswith(b"out_time_us="):
                    stamp = int(line.split(b"=", 1)[1])
                    report_progress(phase, max(0, min(99, stamp // (seconds * 10000))), clip)
                    return
    except (OSError, ValueError):
        pass  # The progress file may still be opening or contain a partial record.

def run(*args, data=None, phase=None, seconds=None, clip=None):
    if phase:
        progress = Path(phase + ".progress")
        args = (args[0], "-progress", str(progress), *args[1:])
        report_progress(phase, 0, clip)
    with subprocess.Popen(args, stdin=subprocess.PIPE, stdout=subprocess.PIPE,
                          stderr=subprocess.DEVNULL) as proc:
        try:
            while True:
                check()
                try:
                    result = proc.communicate(data, timeout=1)[0]
                    break
                except subprocess.TimeoutExpired:
                    data = None
                    if phase:
                        analysis_progress(progress, phase, seconds, clip)
        finally:
            if proc.poll() is None:
                proc.kill()
                proc.wait()
        if proc.returncode:
            raise Stop("Could not process this recording. Try a different source.")
        return result

def analyze():
    report("analyze")
    probe = str(Path(ffmpeg).with_name("ffprobe" + Path(ffmpeg).suffix))
    metadata = json.loads(run(probe, "-v","error","-show_entries","stream=codec_type,duration:format=duration","-of","json","source.mp4"))
    video = next(s for s in metadata["streams"] if s["codec_type"] == "video")
    n = int(float(video.get("duration", metadata["format"]["duration"])))
    if not settings["shortest"] <= n <= settings["seconds"]:
        raise Stop("Check video length and minimum clip duration.")
    base = [ffmpeg, "-v","error","-threads","3","-i","source.mp4","-t",str(n)]
    pixels = run(*base,"-vf","fps=1,scale=32:18,format=gray","-an","-f","rawvideo","pipe:1",phase="scenes",seconds=n)
    energy, motion = [0]*n, [0]*n
    for i in range(1,n):
        a = i*576
        motion[i] = min(1, sum(abs(x-y) for x,y in zip(pixels[a:a+576], pixels[a-576:a])) / (576*65))
    if any(s["codec_type"] == "audio" for s in metadata["streams"]):
        pcm = run(*base,"-vn","-ac","1","-ar","4000","-f","s16le","pipe:1",phase="audio",seconds=n)
        for i in range(n):
            samples = array.array("h", pcm[i*8000:(i+1)*8000])
            energy[i] = math.sqrt(sum(x*x for x in samples)/4000)/32768
    data = json.dumps(dict(energy=energy, motion=motion, settings=settings)).encode()
    return json.loads(run("node",str(Path(__file__).with_name("rank.mjs")),data=data))

def main():
    report("connect")
    if not ffmpeg:
        raise Stop("Local FFmpeg installation missing.")
    download()
    rows = analyze()
    if not rows:
        raise Stop("No complete clips. Choose a shorter minimum duration.")
    font = Path(os.environ.get("WINDIR", "C:/Windows")) / "Fonts/arial.ttf"
    font_arg = "fontfile='" + font.as_posix().replace(":", r"\:") + "':" if os.name == "nt" and font.exists() else ""
    for i, row in enumerate(rows):
        run(ffmpeg, "-v","error","-threads","3","-ss",str(row["start"]),"-i","source.mp4",
            "-t",str(row["length"]),"-vf",f"fps=15,scale=288:512:force_original_aspect_ratio=increase,crop=288:512,setsar=1,drawtext={font_arg}text=PrimePortStudio Preview:fontcolor=white:fontsize=13:x=16:y=18:box=1:boxcolor=black@0.55:boxborderw=5",
            "-c:v","libx264","-threads","3","-preset","veryfast","-pix_fmt","yuv420p",
            "-c:a","aac","-movflags","+faststart",f"{i}.mp4",
            phase=f"clip-{i}", seconds=row["length"], clip=(i, len(rows)))
    report("ready",rows=rows)

if __name__ == "__main__":
    settings = json.load(sys.stdin)
    ffmpeg = shutil.which(sys.argv[1])
    try:
        main()
    except Stop as exc:
        if not Path("cancel").exists():
            report("failed",message=str(exc))
    except Exception as exc:
        report("failed",message=f"Local video processing stopped ({type(exc).__name__}). Retry or choose a file.")
