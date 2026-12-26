"""Phép thử trạm cố vấn với claude, agy và Ollama giả. Gọi từ tests/api.php: python3 tram.py <tệp trạm>"""
import importlib.util
import json
import os
import stat
import sys
import tempfile
import threading
import time
from http.server import BaseHTTPRequestHandler, HTTPServer

tam = tempfile.mkdtemp()
GIA = {
    'claude': '''v = sys.stdin.read()
assert '--tools' in sys.argv and sys.argv[sys.argv.index('--tools') + 1] == ''
if 'TREO' in v: time.sleep(60)
if 'HONG' in v: print(json.dumps({'is_error': True, 'result': 'het han muc'})); sys.exit(1)
print(json.dumps({'is_error': False, 'result': 'Chào ' + str(len(v)), 'usage': {'input_tokens': 5, 'cache_read_input_tokens': 7, 'output_tokens': 3}}))''',
    'agy': '''v = json.loads(sys.stdin.readline())
assert '--sandbox' in sys.argv and v['event'] == 'user' and not os.listdir('.')
print(json.dumps({'event': 'init'})); print(json.dumps({'event': 'result', 'result': {'status': 'SUCCESS', 'response': v['message']['content'][:4], 'usage': {'input_tokens': 9, 'output_tokens': 2}}}))''',
}
for ten, than in GIA.items():
    p = os.path.join(tam, ten)
    with open(p, 'w', encoding='utf-8') as t:
        t.write('#!%s\nimport json, os, sys, time\n%s\n' % (sys.executable, than))
    os.chmod(p, os.stat(p).st_mode | stat.S_IXUSR)


class Ollama(BaseHTTPRequestHandler):
    def do_GET(self):
        self.tra([{'models': [{'name': 'qwen3.6:27b'}]}])

    def do_POST(self):
        d = json.loads(self.rfile.read(int(self.headers['Content-Length'])))
        assert self.headers['X-Agent'] == 'thu-ky' and d['model'] == 'qwen3.6:27b'
        self.tra([{'message': {'content': 'Xin '}}, {'message': {'content': 'chào'}, 'done': True, 'prompt_eval_count': 4, 'eval_count': 2}])

    def tra(self, ds):
        self.send_response(200)
        self.end_headers()
        self.wfile.write('\n'.join(json.dumps(d) for d in ds).encode())

    def log_message(self, *a):
        pass


may = HTTPServer(('127.0.0.1', 0), Ollama)
threading.Thread(target=may.serve_forever, daemon=True).start()
os.environ.update(PATH=tam + os.pathsep + os.environ['PATH'], THU_KY_OLLAMA='http://127.0.0.1:%d' % may.server_port, THU_KY_TOI_DA_GIAY='2')
sys.dont_write_bytecode = True
spec = importlib.util.spec_from_file_location('tram', sys.argv[1])
tram = importlib.util.module_from_spec(spec)
spec.loader.exec_module(tram)
so = 0


def la(ten, mong, duoc):
    global so
    so += 1
    if mong != duoc:
        raise SystemExit('HỎNG %s: mong %r, được %r' % (ten, mong, duoc))


def loi(ham, vao):
    try:
        ham(vao, threading.Event())
    except tram.LoiCoVan as e:
        return str(e)


ngung = threading.Event()
la('cố vấn có sẵn', ['claude', 'antigravity', 'ba_sau'], tram.co_san())
la('claude', ('Chào 3', 12, 3), tram.hoi_claude('ấấấ', ngung))
la('claude, phần gửi dài', 'Chào 90000', tram.hoi_claude('ấ' * 90000, ngung)[0])
la('claude báo lỗi', 'Claude báo lỗi: het han muc', loi(tram.hoi_claude, 'HONG'))
la('antigravity', ('ấ\n"x', 9, 2), tram.hoi_antigravity('ấ\n"x yz', ngung))
la('ba sáu', ('Xin chào', 4, 2), tram.hoi_ba_sau('x', ngung))
dau = time.monotonic()
la('treo thì dừng', 'Quá thời gian cho phép nên trạm đã dừng.', loi(tram.hoi_claude, 'TREO'))
la('dừng đúng lúc', True, time.monotonic() - dau < 6)

# Một vòng thật với trang: nhận việc, trả lời, rồi hết việc. Trang đã được tests/api.php chuẩn bị sẵn.
d = tram.gui('lay', {'co_san': tram.co_san()})
la('nhận được việc', 'ba_sau', d['viec']['co_van'])
kq = []
tram.lam(d['viec'], ngung, kq)
la('nộp được', {'nhan': True}, tram.gui('tra', kq[0]))
la('nộp lần hai bị bỏ qua', {'nhan': False}, tram.gui('tra', kq[0]))
la('hết việc', None, tram.gui('lay', {'co_san': tram.co_san()})['viec'])
tram.KHOA = 'sai'
try:
    tram.gui('lay', {})
    la('khoá sai', 'KhoaSai', 'không lỗi')
except tram.KhoaSai:
    so += 1
print('Đạt %d phép thử trạm' % so)
