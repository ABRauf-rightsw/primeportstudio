"""Exercise the actual yt-dlp/FFmpeg stream with generated media and no external video."""
import http.server
import threading
import subprocess
import sys
from unittest.mock import patch
import runpy

video = subprocess.check_output(['ffmpeg','-v','error','-f','lavfi','-i','testsrc2=size=320x180:rate=24','-f','lavfi','-i','sine=frequency=490','-t','6','-c:v','libx264','-c:a','aac','-movflags','frag_keyframe+empty_moov','-f','mp4','pipe:1'])

class TestServer(http.server.BaseHTTPRequestHandler):
    def do_GET(self):
        self.send_response(200)
        self.send_header('Content-Type','video/mp4')
        self.send_header('Content-Length',str(len(video)))
        self.end_headers()
        self.wfile.write(video)

with http.server.HTTPServer(('127.0.0.1',0),TestServer) as server:
    threading.Thread(target=server.serve_forever,daemon=True).start()
    url=f'http://127.0.0.1:{server.server_port}/test.mp4'
    info=dict(id='abcdefghijk',title='Fixture',duration=6,format_id='18',url=url,ext='mp4',protocol='http',vcodec='avc1',acodec='mp4a',extractor='youtube',extractor_key='Youtube',webpage_url=url)
    with patch('yt_dlp.YoutubeDL.YoutubeDL.extract_info',return_value=info):
        sys.argv=['scripts/youtube_source.py','abcdefghijk','30','720']
        try: runpy.run_path(sys.argv[0],run_name='__main__')
        finally: server.shutdown()
