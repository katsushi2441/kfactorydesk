#!/usr/bin/env python3
"""kfactorydesk の計画ソルバー（OR-Tools）の入口。POST /solve に JSON、GET /health。
環境変数: SOLVER_HOST（既定 127.0.0.1）・SOLVER_PORT（既定 18413）・SOLVER_TOKEN（入れると Authorization: Bearer が要る）。
SOLVER_SOCKET にファイルの道筋を入れると、ポートを開けずにそのソケットで待つ（前に置く nginx から proxy_pass http://unix:… でつなぐ）。
同時に解くのは1件だけ（CPU を使い切るので、重なったら待たせる）。"""
import json, os, threading, hmac
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from model import solve

TOKEN = os.environ.get('SOLVER_TOKEN', '')
LOCK = threading.Lock()
MAX_BODY = 8 * 1024 * 1024


class H(BaseHTTPRequestHandler):
    def _send(self, code, obj):
        b = json.dumps(obj, ensure_ascii=False).encode()
        self.send_response(code); self.send_header('Content-Type', 'application/json; charset=utf-8'); self.send_header('Content-Length', str(len(b))); self.end_headers(); self.wfile.write(b)

    def _auth(self):
        return not TOKEN or hmac.compare_digest(self.headers.get('Authorization', ''), 'Bearer ' + TOKEN)

    def do_GET(self):
        if self.path == '/health':
            if self.headers.get('Authorization') and not self._auth():   # 合言葉を付けて聞かれたときは、合っているかも答える
                return self._send(401, {'error': 'unauthorized'})
            return self._send(200, {'ok': True})
        self._send(404, {'error': 'not found'})

    def do_POST(self):
        if self.path != '/solve':
            return self._send(404, {'error': 'not found'})
        if not self._auth():
            return self._send(401, {'error': '合言葉が違います'})
        n = int(self.headers.get('Content-Length') or 0)
        if n <= 0 or n > MAX_BODY:
            return self._send(413, {'error': '本文の大きさが正しくありません'})
        try:
            data = json.loads(self.rfile.read(n))
        except ValueError:
            return self._send(400, {'error': 'JSON が読めません'})
        try:
            with LOCK:
                out = solve(data)
        except (ValueError, KeyError, TypeError) as e:
            return self._send(422, {'error': str(e)})
        except RuntimeError as e:
            return self._send(409, {'error': str(e)})
        except Exception as e:   # 思わぬ誤りでも、返事をせずに切らない（本体が理由を記録に残せるように）
            import traceback
            traceback.print_exc()
            return self._send(500, {'error': '%s: %s' % (type(e).__name__, e)})
        self._send(200, out)

    def log_message(self, fmt, *a):
        print('%s %s' % (self.address_string(), fmt % a), flush=True)


if __name__ == '__main__':
    sock = os.environ.get('SOLVER_SOCKET', '')
    if sock:
        import socket
        class UnixServer(ThreadingHTTPServer):
            address_family = socket.AF_UNIX
            def server_bind(self):
                if os.path.exists(self.server_address):
                    os.unlink(self.server_address)
                self.socket.bind(self.server_address)
                os.chmod(self.server_address, 0o660)
            def get_request(self):
                conn, _ = self.socket.accept()
                return conn, ('unix', 0)
        print(f'kfactorydesk solver on {sock} (token {"あり" if TOKEN else "なし"})', flush=True)
        UnixServer(sock, H).serve_forever()
    host, port = os.environ.get('SOLVER_HOST', '127.0.0.1'), int(os.environ.get('SOLVER_PORT', '18413'))
    print(f'kfactorydesk solver on {host}:{port} (token {"あり" if TOKEN else "なし"})', flush=True)
    ThreadingHTTPServer((host, port), H).serve_forever()
