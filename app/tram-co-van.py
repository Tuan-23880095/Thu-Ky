"""Trạm cố vấn của Thu Ký, chạy trên máy nhà. Chỉ dùng thư viện có sẵn của Python 3.10 trở lên.

  python thu-ky-tram.py --thu    kiểm tra kết nối và các cố vấn có trên máy
  python thu-ky-tram.py --cai    tự chạy mỗi khi đăng nhập Windows, và chạy ngay bây giờ
  python thu-ky-tram.py --go     thôi tự chạy
  python thu-ky-tram.py          chạy trong cửa sổ này

Tệp này chứa khoá riêng: không chia sẻ cho người khác. Trạm chỉ gọi ba cố vấn cố định dưới đây
và lưu tệp đính kèm thư trường vào THU_MUC_TEP. Trạm không nhận lệnh nào khác từ trang, không mở hay chạy
tệp đã lưu, không ghi đè tệp có sẵn, và không ghi nội dung nhật ký vào tệp log.
"""
import hashlib
import json
import logging
import logging.handlers
import os
import re
import shutil
import socket
import subprocess
import sys
import tempfile
import threading
import time
import unicodedata
import urllib.error
import urllib.request

DIA_CHI = '{{DIA_CHI}}'
KHOA = '{{KHOA}}'
# Thư mục nằm trong tệp này chứ không lấy từ trang: trang không bảo trạm ghi vào chỗ khác được.
THU_MUC_TEP = os.environ.get('THU_KY_THU_MUC_TEP') or '{{THU_MUC}}'
TEP_TOI_DA = 31000000
OLLAMA = os.environ.get('THU_KY_OLLAMA', 'http://localhost:11434')
MO_HINH = os.environ.get('THU_KY_MO_HINH', 'qwen3.6:27b')
TOI_DA_GIAY = int(os.environ.get('THU_KY_TOI_DA_GIAY', '600'))
CONG_KHOA = int(os.environ.get('THU_KY_CONG', '47613'))  # chỉ để không chạy hai trạm cùng lúc
WINDOWS = os.name == 'nt'
THU_MUC = os.path.join(os.environ.get('LOCALAPPDATA') or os.path.expanduser('~'), 'ThuKyTram')
log = logging.getLogger('tram')


class LoiCoVan(Exception):
    """Lỗi có thể hiện cho người dùng trên trang."""


class KhoaSai(Exception):
    pass


def gui(duong, than, cho=30, tho=False):
    yc = urllib.request.Request(DIA_CHI + duong, json.dumps(than).encode('utf-8'),
                                {'Content-Type': 'application/json', 'X-Thu-Ky-Khoa': KHOA, 'User-Agent': 'thu-ky-tram/1'})
    try:
        with urllib.request.urlopen(yc, timeout=cho) as tl:
            return tl.read(TEP_TOI_DA) if tho else json.loads(tl.read().decode('utf-8'))
    except urllib.error.HTTPError as e:
        if e.code == 401:
            raise KhoaSai from None
        raise


# ---- Ba cố vấn ----

def dung_tien_trinh(tt):
    if WINDOWS:
        subprocess.run(['taskkill', '/T', '/F', '/PID', str(tt.pid)], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL,
                       creationflags=subprocess.CREATE_NO_WINDOW)
    else:
        import signal
        try:
            os.killpg(tt.pid, signal.SIGKILL)
        except ProcessLookupError:
            pass


def chay_lenh(lenh, vao, ngung):
    """Chạy trong một thư mục trống; câu hỏi đi qua stdin nên không lẫn vào dòng lệnh."""
    them = {'creationflags': subprocess.CREATE_NO_WINDOW} if WINDOWS else {'start_new_session': True}
    han = time.monotonic() + TOI_DA_GIAY
    # Windows có thể chưa nhả thư mục ngay khi tiến trình vừa tắt.
    with tempfile.TemporaryDirectory(prefix='thu-ky-', ignore_cleanup_errors=True) as trong:
        tt = subprocess.Popen(lenh, cwd=trong, stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, **them)
        du_lieu = vao.encode('utf-8')
        while True:
            try:
                ra, _ = tt.communicate(du_lieu, timeout=1)
                return ra.decode('utf-8', 'replace'), tt.returncode
            except subprocess.TimeoutExpired:
                du_lieu = None  # communicate tự gửi tiếp phần còn lại
                if ngung.is_set() or time.monotonic() > han:
                    dung_tien_trinh(tt)
                    tt.communicate()
                    raise LoiCoVan('Quá thời gian cho phép nên trạm đã dừng.')


def hoi_claude(noi_dung, ngung):
    ra, ma = chay_lenh([shutil.which('claude'), '-p', '--tools', '', '--strict-mcp-config', '--no-session-persistence',
                        '--output-format', 'json'], noi_dung, ngung)
    try:
        d = json.loads(ra)
    except ValueError:
        raise LoiCoVan('Claude không trả lời đúng dạng (mã %s). Mở Claude Code trên máy nhà kiểm tra đăng nhập.' % ma)
    if d.get('is_error') or not isinstance(d.get('result'), str):
        raise LoiCoVan('Claude báo lỗi: %s' % str(d.get('result') or d.get('subtype') or ma)[:300])
    u = d.get('usage') or {}
    vao = sum(int(u.get(k) or 0) for k in ('input_tokens', 'cache_creation_input_tokens', 'cache_read_input_tokens'))
    return d['result'], vao, u.get('output_tokens')


def hoi_antigravity(noi_dung, ngung):
    dong = json.dumps({'event': 'user', 'message': {'content': noi_dung}}, ensure_ascii=False) + '\n'
    ra, ma = chay_lenh([shutil.which('agy'), '--sandbox', '--input-format', 'stream-json', '--output-format', 'stream-json'], dong, ngung)
    kq = None
    for d in ra.splitlines():
        try:
            s = json.loads(d)
        except ValueError:
            continue
        if isinstance(s, dict) and s.get('event') == 'result' and isinstance(s.get('result'), dict):
            kq = s['result']
    if kq is None:
        raise LoiCoVan('Antigravity không trả lời đúng dạng (mã %s). Mở agy trên máy nhà kiểm tra đăng nhập.' % ma)
    if kq.get('status') != 'SUCCESS':
        raise LoiCoVan('Antigravity báo %s: %s' % (kq.get('status'), str(kq.get('error') or '')[:300]))
    u = kq.get('usage') or {}
    return str(kq.get('response') or ''), u.get('input_tokens'), u.get('output_tokens')


def mo_ollama(duong, than=None, cho=60):
    yc = urllib.request.Request(OLLAMA + duong, None if than is None else json.dumps(than).encode('utf-8'),
                                {'Content-Type': 'application/json', 'X-Agent': 'thu-ky'})
    # Máy nội bộ: không đi qua proxy của hệ thống.
    return urllib.request.build_opener(urllib.request.ProxyHandler({})).open(yc, timeout=cho)


def hoi_ba_sau(noi_dung, ngung):
    than = {'model': MO_HINH, 'messages': [{'role': 'user', 'content': noi_dung}], 'stream': True, 'think': False,
            'options': {'num_ctx': 24576, 'temperature': 0.3}}
    han = time.monotonic() + TOI_DA_GIAY
    chu = []
    try:
        # Lần đầu nạp mô hình có thể lâu, nên chờ chữ đầu tiên tới hết thời gian cho phép.
        with mo_ollama('/api/chat', than, TOI_DA_GIAY) as tl:
            for dong in tl:
                d = json.loads(dong)
                if d.get('error'):
                    raise LoiCoVan('Ollama báo lỗi: %s' % str(d['error'])[:300])
                chu.append((d.get('message') or {}).get('content') or '')
                if d.get('done'):
                    return ''.join(chu), d.get('prompt_eval_count'), d.get('eval_count')
                if ngung.is_set() or time.monotonic() > han:
                    raise LoiCoVan('Quá thời gian cho phép nên trạm đã dừng.')
    except urllib.error.HTTPError as e:
        raise LoiCoVan('Ollama trả mã %s. Kiểm tra mô hình %s.' % (e.code, MO_HINH))
    except OSError:
        raise LoiCoVan('Không nối được Ollama trên máy nhà.')
    raise LoiCoVan('Ollama ngắt giữa chừng.')


CO_VAN = {'claude': hoi_claude, 'antigravity': hoi_antigravity, 'ba_sau': hoi_ba_sau}


def co_ollama():
    try:
        with mo_ollama('/api/tags', cho=5) as tl:
            return any(m.get('name') == MO_HINH for m in json.loads(tl.read()).get('models', []))
    except (OSError, ValueError):
        return False


def co_san():
    co = [ten for ten, lenh in (('claude', 'claude'), ('antigravity', 'agy')) if shutil.which(lenh)]
    return co + (['ba_sau'] if co_ollama() else [])


# ---- Tệp đính kèm thư trường ----

def loi_thu_muc():
    # Không tự tạo thư mục gốc: thiếu thường là do sai máy hoặc chưa cắm ổ.
    return '' if os.path.isdir(THU_MUC_TEP) else 'Không thấy thư mục %s trên máy này.' % THU_MUC_TEP


def ten_sach(ten):
    """Tên do người gửi thư đặt nên không tin được: bỏ đường dẫn, ký tự điều khiển, ký tự đảo chiều chữ, tên riêng của Windows."""
    ten = ''.join('_' if c in '<>:"/\\|?*' else c for c in unicodedata.normalize('NFC', ten) if unicodedata.category(c) not in ('Cc', 'Cf', 'Cs', 'Zl', 'Zp'))
    ten = ten.strip(' .') or 'tep'
    goc, duoi = os.path.splitext(ten)
    if re.fullmatch(r'(?i)(con|prn|aux|nul|com\d|lpt\d)', ten.split('.')[0].strip()):
        goc = '_' + goc
    return goc[:120].rstrip(' .') + duoi[:20]


def bam_tep(tep):
    with open(tep, 'rb') as t:
        return hashlib.file_digest(t, 'sha256').hexdigest() if hasattr(hashlib, 'file_digest') else hashlib.sha256(t.read()).hexdigest()


def luu_tep(t, noi_dung):
    if hashlib.sha256(noi_dung).hexdigest() != t['bam']:
        raise ValueError('sai mã kiểm')
    if not re.fullmatch(r'\d{4}-\d{2}-\d{2}', t['ngay']):
        raise ValueError('sai ngày')
    cho = os.path.join(THU_MUC_TEP, 'Thu truong', t['ngay'])
    os.makedirs(cho, exist_ok=True)
    goc, duoi = os.path.splitext(ten_sach(t['ten']))
    for lan in range(1, 1000):
        noi = os.path.join(cho, goc + (' (%d)' % lan if lan > 1 else '') + duoi)
        try:
            tep = open(noi, 'xb')  # 'x': có sẵn thì báo lỗi, không ghi đè
        except FileExistsError:
            if os.path.isfile(noi) and bam_tep(noi) == t['bam']:
                return noi  # đã lưu từ lần trước
            continue
        try:
            with tep:
                tep.write(noi_dung)
        except OSError:
            os.remove(noi)  # chính trạm vừa tạo và chưa ghi xong
            raise
        if WINDOWS:
            try:  # Đánh dấu tải từ Internet để Windows và Office mở ở chế độ bảo vệ.
                with open(noi + ':Zone.Identifier', 'w') as dau:
                    dau.write('[ZoneTransfer]\nZoneId=3\n')
            except OSError:
                pass
        return noi
    raise ValueError('quá nhiều tệp trùng tên')


def lay_tep(ds):
    for t in ds:
        try:
            noi = luu_tep(t, gui('tep', {'id': t['id']}, 180, tho=True))
        except KhoaSai:
            raise
        except urllib.error.URLError:
            raise  # mạng hoặc trang lỗi: để vòng sau thử lại
        except (OSError, ValueError) as e:
            log.warning('Chưa lưu được tệp %s: %s', t['id'], type(e).__name__)
            gui('tep-xong', {'id': t['id'], 'loi': 'Máy nhà chưa lưu được tệp (%s).' % type(e).__name__})
            continue
        gui('tep-xong', {'id': t['id'], 'noi': noi})
        log.info('Đã lưu tệp %s', t['id'])


# ---- Vòng chính ----

def lam(viec, ngung, kq):
    dau = time.monotonic()
    tra = {'id': viec['id'], 'ma': viec['ma']}
    vao = ra = None
    try:
        tra['tra_loi'], vao, ra = CO_VAN[viec['co_van']](viec['noi_dung'], ngung)
    except LoiCoVan as e:
        tra['loi'] = str(e)
    except Exception as e:  # noqa: BLE001 - trạm phải sống tiếp; chỉ ghi tên lỗi, không ghi nội dung
        tra['loi'] = 'Trạm gặp lỗi %s.' % type(e).__name__
    tra['tieu_hao'] = {'vao': vao, 'ra': ra, 'giay': round(time.monotonic() - dau)}
    log.info('Việc %s, %s: %s sau %s giây', viec['id'], viec['co_van'], 'lỗi' if 'loi' in tra else 'xong', tra['tieu_hao']['giay'])
    kq.append(tra)


def nop(tra):
    """Mạng chập chờn thì thử lại, đừng bỏ câu trả lời đã có."""
    for cho in (0, 3, 10, 30):
        time.sleep(cho)
        try:
            return gui('tra', tra)
        except KhoaSai:
            raise
        except (OSError, ValueError) as e:
            log.warning('Chưa nộp được trả lời: %s', type(e).__name__)


def mot_viec(viec):
    ngung, kq = threading.Event(), []
    luong = threading.Thread(target=lam, args=(viec, ngung, kq), daemon=True)
    luong.start()
    while luong.is_alive():
        luong.join(10)
        if luong.is_alive():
            try:
                if gui('lay', {'dang': {'id': viec['id'], 'ma': viec['ma']}}).get('huy'):
                    ngung.set()
            except KhoaSai:
                ngung.set()
            except (OSError, ValueError):
                pass
    if kq and not ngung.is_set():
        nop(kq[0])


def chay():
    giu = socket.socket()
    try:
        giu.bind(('127.0.0.1', CONG_KHOA))
    except OSError:
        print('Trạm đang chạy rồi.')
        return
    os.makedirs(THU_MUC, exist_ok=True)
    ghi = logging.handlers.RotatingFileHandler(os.path.join(THU_MUC, 'tram.log'), maxBytes=200000, backupCount=1, encoding='utf-8')
    ghi.setFormatter(logging.Formatter('%(asctime)s %(message)s'))
    log.addHandler(ghi)
    if sys.stdout:
        log.addHandler(logging.StreamHandler(sys.stdout))
    log.setLevel(logging.INFO)
    log.info('Trạm bắt đầu')
    loi_truoc = None
    while True:
        try:
            d = gui('lay', {'co_san': co_san(), 'tep': {'loi': loi_thu_muc()}})
            loi_truoc = None
            if d.get('viec'):
                mot_viec(d['viec'])
                continue
            if d.get('tep'):
                lay_tep(d['tep'])
                continue
            cho = min(60, max(3, int(d.get('cho') or 30)))
        except KhoaSai:
            log.warning('Khoá đã bị thu hồi. Tải tệp trạm mới ở Cài đặt.')
            return
        except Exception as e:  # noqa: BLE001
            if type(e).__name__ != loi_truoc:
                loi_truoc = type(e).__name__
                log.warning('Chưa nối được trang: %s', loi_truoc)
            cho = 30
        time.sleep(cho)


# ---- Cài đặt trên Windows ----

def tep_khoi_dong():
    return os.path.join(os.environ['APPDATA'], 'Microsoft', 'Windows', 'Start Menu', 'Programs', 'Startup', 'thu-ky-tram.vbs')


def cai():
    if not WINDOWS:
        raise SystemExit('Chỉ dùng --cai trên Windows.')
    pyw = os.path.join(os.path.dirname(sys.executable), 'pythonw.exe')
    lenh = '"%s" "%s"' % (pyw if os.path.exists(pyw) else sys.executable, os.path.abspath(__file__))
    with open(tep_khoi_dong(), 'w', encoding='utf-16') as t:
        t.write('CreateObject("WScript.Shell").Run "%s", 0, False\n' % lenh.replace('"', '""'))
    subprocess.Popen(['wscript.exe', tep_khoi_dong()])
    print('Đã cài. Trạm chạy ẩn và tự mở mỗi khi đăng nhập Windows.')


def go():
    if WINDOWS and os.path.exists(tep_khoi_dong()):
        os.remove(tep_khoi_dong())
    print('Đã gỡ khỏi lúc khởi động. Trạm đang chạy sẽ dừng khi tắt máy, hoặc ngay khi bấm Ngắt trên trang.')


def thu():
    co = co_san()
    for ten in CO_VAN:
        print('%-12s %s' % (ten, 'có' if ten in co else 'không thấy'))
    print(loi_thu_muc() or 'Tệp đính kèm thư trường sẽ lưu vào %s' % os.path.join(THU_MUC_TEP, 'Thu truong'))
    try:
        # Hỏi như đang bận để không nhận nhầm một việc đang chờ.
        gui('lay', {'dang': {'id': 0, 'ma': ''}})
        print('Nối được trang Thu Ký.')
    except KhoaSai:
        print('Khoá không đúng hoặc đã bị thu hồi.')
    except (OSError, ValueError) as e:
        print('Không nối được trang: %s' % type(e).__name__)


if __name__ == '__main__':
    if sys.stdout and hasattr(sys.stdout, 'reconfigure'):
        sys.stdout.reconfigure(encoding='utf-8', errors='replace')
    {'--cai': cai, '--go': go, '--thu': thu}.get(sys.argv[1] if len(sys.argv) > 1 else '', chay)()
