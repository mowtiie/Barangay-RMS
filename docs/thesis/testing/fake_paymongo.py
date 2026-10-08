"""A stand-in for the PayMongo Links API, used only against the isolated test copy of the app."""
import json, uuid
from http.server import BaseHTTPRequestHandler, HTTPServer

LINKS = {}


class H(BaseHTTPRequestHandler):
    def log_message(self, *a):
        pass

    def _send(self, code, obj):
        b = json.dumps(obj).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(b)))
        self.end_headers()
        self.wfile.write(b)

    def do_POST(self):
        n = int(self.headers.get('Content-Length') or 0)
        body = json.loads(self.rfile.read(n) or b'{}')
        if self.path.rstrip('/') == '/v1/links':
            attr = body['data']['attributes']
            lid = 'link_' + uuid.uuid4().hex[:12]
            LINKS[lid] = attr
            self._send(200, {'data': {'id': lid, 'type': 'link', 'attributes': {'amount': attr['amount'], 'remarks': attr.get('remarks'), 'checkout_url': 'http://127.0.0.1:8098/checkout/' + lid, 'status': 'unpaid'}}})
        else:
            self._send(404, {'errors': [{'detail': 'not found'}]})

    def do_GET(self):
        if self.path.startswith('/v1/links/'):
            lid = self.path.rsplit('/', 1)[1]
            a = LINKS.get(lid)
            if not a:
                self._send(404, {'errors': [{'detail': 'not found'}]})
            else:
                self._send(200, {'data': {'id': lid, 'type': 'link', 'attributes': {'amount': a['amount'], 'remarks': a.get('remarks'), 'status': 'paid'}}})
        else:
            self._send(200, {'ok': True})


HTTPServer(('127.0.0.1', 8098), H).serve_forever()
