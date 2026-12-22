"""Offline checks for the desktop YouTube importer. Run from the project root."""
import os
import shutil
import subprocess
from pathlib import Path
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))
from scripts import reels
from yt_dlp import YoutubeDL
from yt_dlp.utils import DownloadError

class ImportTest(unittest.TestCase):
    def setUp(self):
        self.folder = tempfile.TemporaryDirectory()
        self.addCleanup(self.folder.cleanup)
        self.addCleanup(os.chdir, os.getcwd())
        os.chdir(self.folder.name)
        reels.settings = dict(id="abcdefghijk", height=720, seconds=1800)
        reels.ffmpeg = "ffmpeg"
        for target in ("time.sleep", "report"):
            mock = patch("scripts.reels." + target)
            self.addCleanup(mock.stop)
            mock.start()

    def test_stream_failure_gets_fresh_attempt(self):
        attempts = []
        def fetch(selector, folder):
            self.assertEqual(list(folder.iterdir()), [])
            attempts.append(selector)
            if len(attempts) == 1:
                (folder / "source.mp4.part").write_bytes(b"stale")
                raise DownloadError("HTTP Error 403: Forbidden")
        with patch.object(reels, "download_once", side_effect=fetch):
            reels.download()
        self.assertEqual(len(set(attempts)), 2)
        self.assertEqual(list(Path.cwd().iterdir()), [])
        reels.report.assert_called_once_with("retry", attempt=2, attempts=3)

    def test_private_and_rate_limited_stop_immediately(self):
        for error in ("Private video", "Sign in to continue", "HTTP Error 429"):
            with patch.object(reels, "download_once", side_effect=DownloadError(error)) as fetch:
                with self.assertRaises(reels.Stop):
                    reels.download()
                self.assertEqual(fetch.call_count, 1)

    def test_each_format_is_valid(self):
        def parse(selector, folder):
            with YoutubeDL({"quiet":True}) as client:
                client.build_format_selector(selector)
            raise DownloadError("network unavailable")
        with patch.object(reels, "download_once", side_effect=parse) as fetch:
            with self.assertRaisesRegex(reels.Stop, "connection"):
                reels.download()
            self.assertEqual(fetch.call_count, 3)

    @unittest.skipUnless(shutil.which("ffmpeg") and shutil.which("node"), "Desktop tools missing")
    def test_highlight_processing_and_progress(self):
        reels.ffmpeg = shutil.which("ffmpeg")
        reels.settings.update(shortest=5, longest=6, minimum=2, maximum=2)
        subprocess.run([reels.ffmpeg,"-loglevel","error","-f","lavfi","-i",
                        "testsrc2=size=480x360:rate=24","-f","lavfi","-i","sine=frequency=500",
                        "-t","12","-c:v","libx264","-c:a","aac","source.mp4"],check=True)
        with patch.object(reels, "download"):
            reels.main()
        self.assertEqual(reels.report.call_args.args, ("ready",))
        self.assertEqual(len(reels.report.call_args.kwargs["rows"]), 2)
        for index in range(2):
            self.assertGreater(Path(f"{index}.mp4").stat().st_size, 0)
        reels.analysis_progress(Path("clip-1.progress"),"clip-1",6,(1,2))
        self.assertEqual(reels.report.call_args.args, ("render",))
        self.assertEqual(reels.report.call_args.kwargs["completed"],1)
        self.assertGreater(reels.report.call_args.kwargs["percent"],60)
        for phase in ("scenes", "audio"):
            reels.analysis_progress(Path(phase + ".progress"), phase, 12)
            self.assertGreater(reels.report.call_args.kwargs["percent"], 90)

    def test_persistent_failure_is_bounded(self):
        with patch.object(reels, "download_once", side_effect=DownloadError("HTTP Error 403")) as fetch:
            with self.assertRaisesRegex(reels.Stop, "403"):
                reels.download()
            self.assertEqual(fetch.call_count, 3)

    def test_plan_and_drm_enforced_before_transfer(self):
        with patch("yt_dlp.YoutubeDL") as client:
            session = client.return_value.__enter__.return_value
            for change in ({"duration": 1900}, {"has_drm": True}, {"is_live": True}, {"id":"unrelated"}):
                session.extract_info.return_value = {"id":"abcdefghijk","duration":35,**change}
                with self.assertRaises(reels.Stop):
                    reels.download()
            session.process_info.assert_not_called()

    def test_cancel_during_retry(self):
        def cancel(*args):
            Path("cancel").touch()
            raise DownloadError("connection lost")
        with patch.object(reels, "download_once", side_effect=cancel) as fetch:
            with self.assertRaisesRegex(reels.Stop, "Cancelled"):
                reels.download()
            self.assertEqual(fetch.call_count, 1)

if __name__ == "__main__":
    unittest.main()
