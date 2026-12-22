"""Run on the owner's machine. No inbound port or customer installation."""
from concurrent.futures import ThreadPoolExecutor
import http.client
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import sys
import tempfile
import time
import threading
from urllib.parse import urlsplit

ROOT = Path(__file__).resolve().parents[1]
CHUNK = 1024 * 1024
shutdown = threading.Event()

class Disconnected(Exception):
    pass

class Gateway:
    def __init__(self, url, token):
        self.url = urlsplit(url)
        if not self.url.hostname or self.url.username or self.url.password or self.url.query or self.url.fragment:
            raise ValueError("Set REEL_SITE_URL to the public HTTPS site address.")
        if self.url.scheme != "https" and not (self.url.scheme == "http" and self.url.hostname in ("127.0.0.1","localhost")):
            raise ValueError("HTTPS required outside localhost.")
        if not re.fullmatch(r"[a-f0-9]{64}", token):
            raise ValueError("Set REEL_WORKER_TOKEN to the same 64 hex digits as on the host.")
        self.token = token
        self.connection = None

    def post(self, path, data, lease="", offset=None):
        binary = isinstance(data,bytes)
        body = data if binary else json.dumps(data).encode()
        headers = {"Authorization":"Bearer "+self.token,"Accept":"application/json",
                   "Content-Type":"application/octet-stream" if binary else "application/json"}
        if lease:
            headers["X-Reel-Lease"] = lease
        if offset is not None:
            headers["X-Reel-Offset"] = str(offset)
        for retry in range(3):
            try:
                if not self.connection:
                    cls = http.client.HTTPSConnection if self.url.scheme == "https" else http.client.HTTPConnection
                    self.connection = cls(self.url.hostname,self.url.port,timeout=30)
                self.connection.request("POST", self.url.path.rstrip("/")+"/api/reel-worker/"+path, body, headers)
                response = self.connection.getresponse()
                payload = response.read(65536)
                if response.status == 410:
                    raise Disconnected()
                if response.status == 200:
                    return json.loads(payload)
                if response.status < 500:
                    raise RuntimeError("Host returned HTTP "+str(response.status))
                raise OSError("Host unavailable")
            except (OSError,http.client.HTTPException):
                if self.connection:
                    self.connection.close()
                    self.connection = None
                if path=="claim" or retry==2:
                    raise
                time.sleep(1+retry)

def validate(settings):
    if not re.fullmatch(r"[\w-]{11}", settings["id"],re.ASCII):
        raise ValueError("Invalid video id")
    if not (settings["height"] in (720,1080) and 1<=settings["maximum"]<=30
            and 5<=settings["shortest"]<=settings["longest"]<=180
            and 1<=settings["seconds"]<=14400):
        raise ValueError("Invalid settings")
    return {**settings,"minimum":settings["maximum"]}

def process(api, item, ffmpeg, script=None):
    job,lease=item["job"],item["lease"]
    if not re.fullmatch(r"[a-f0-9-]{36}",job) or not re.fullmatch(r"[a-f0-9]{64}",lease):
        raise ValueError("Invalid job")
    def report(data):
        api.post(job+"/progress",data,lease)
    settings=validate(item["settings"])
    with tempfile.TemporaryDirectory(prefix="primeport-") as folder:
        root=Path(folder)
        env={k:v for k,v in os.environ.items() if not k.startswith("REEL_")}
        with subprocess.Popen([sys.executable,"-B",str(script or ROOT/"scripts/reels.py"),ffmpeg],
                              cwd=root,stdin=subprocess.PIPE,stdout=subprocess.DEVNULL,
                              stderr=subprocess.DEVNULL,env=env) as proc:
            started=time.monotonic()
            try:
                proc.stdin.write(json.dumps(settings).encode())
                proc.stdin.close()
                last=None
                sent=0
                while True:
                    done=proc.poll() is not None
                    try:
                        state=json.loads((root/"status.json").read_text(encoding="utf8"))
                    except (OSError,ValueError):
                        state={"stage":"connect"}
                    if done:
                        break
                    now=time.monotonic()
                    if now-started>1800:
                        raise TimeoutError()
                    if state["stage"] not in ("ready","failed") and (state!=last or now-sent>5):
                        report(state)
                        last,sent=state,now
                    time.sleep(1)
            finally:
                if proc.poll() is None:
                    (root/"cancel").touch()
                    try:
                        proc.wait(timeout=4)
                    except subprocess.TimeoutExpired:
                        proc.kill()
                        proc.wait()
        if state["stage"]=="failed":
            report(state)
            return
        if state["stage"]!="ready" or proc.returncode:
            raise RuntimeError("Processing did not finish")
        names=["source"]+[str(i) for i in range(len(state["rows"]))]
        sizes={name:(root/(name+".mp4")).stat().st_size for name in names}
        total=sum(sizes.values())
        if sizes["source"]>500000000 or total-sizes["source"]>300000000:
            raise ValueError("Batch too large")
        uploaded=0
        last=0
        for name in names:
            offset=0
            with (root/(name+".mp4")).open("rb") as media:
                while chunk:=media.read(CHUNK):
                    if time.monotonic()-last>2:
                        report({"stage":"transfer","size":uploaded,"total":total})
                        last=time.monotonic()
                    api.post(job+"/upload/"+name,chunk,lease,offset)
                    offset+=len(chunk)
                    uploaded+=len(chunk)
        report({**state,"files":sizes})

def serve(api,ffmpeg):
    while not shutdown.is_set():
        item=None
        try:
            item=api.post("claim",{})
            if not item.get("job"):
                shutdown.wait(8)
                continue
            print("Processing",item["job"],flush=True)
            process(api,item,ffmpeg)
            print("Finished",item["job"],flush=True)
        except Disconnected:
            print("Cancelled or expired",flush=True)
        except Exception as exc:
            print("Worker error:",type(exc).__name__,str(exc) if type(exc) is RuntimeError else "",flush=True)
            if item and item.get("job"):
                try:
                    api.post(item["job"]+"/progress",{"stage":"failed","message":"Video processing stopped. Retry or choose a shorter recording."},item["lease"])
                except Exception:
                    pass
            shutdown.wait(10)

if __name__=="__main__":
    ffmpeg=shutil.which(os.environ.get("YOUTUBE_FFMPEG","ffmpeg"))
    if not ffmpeg or not shutil.which("node") or not Path(ffmpeg).with_name("ffprobe"+Path(ffmpeg).suffix).exists():
        sys.exit("Install FFmpeg, ffprobe and Node on the worker computer.")
    sys.path.insert(0,str(ROOT/"storage/app/private/reel-python"))
    import yt_dlp
    slots=int(os.environ.get("REEL_CONCURRENCY","2"))
    if not 1<=slots<=8:
        sys.exit("Set REEL_CONCURRENCY between 1 and 8.")
    workers=[Gateway(os.environ.get("REEL_SITE_URL",""),os.environ.get("REEL_WORKER_TOKEN","")) for _ in range(slots)]
    print("Hosted worker started with",slots,"slots. Keep this window open.",flush=True)
    with ThreadPoolExecutor(slots) as pool:
        try:
            list(pool.map(lambda api:serve(api,ffmpeg),workers))
        except KeyboardInterrupt:
            shutdown.set()
            print("Finishing active jobs before closing.", flush=True)
