# Thu Ký

Nhật ký công việc cá nhân: gõ một dòng tiếng Việt, trang tự xếp dòng đó vào đúng ngày trên lịch và đúng loại việc.

Repo này công khai và chỉ chứa mã. Nhật ký, mật khẩu và khoá không bao giờ được đưa lên đây.

## Cách ghi

| Gõ | Trang hiểu là |
|---|---|
| `họp khoa 14h30 ngày mai` | Họp, ngày mai lúc 14:30 |
| `hạn 30/12 nộp ma trận đề` | Thời hạn, 30/12 |
| `từ 04/01 đến 02/05 soạn bài HK2` | Dự án, kéo dài qua các ngày |
| `chấm xong 25 bài thực tập` | Đã làm, chỉ nằm trong nhật ký |

Thêm `#nhãn` để gắn nhãn, `@tên-dự-án` để gắn vào dự án, `!` để đánh dấu quan trọng. Shift+Enter để viết thêm chi tiết ở các dòng dưới. Câu nào đoán không chắc vẫn được lưu và nằm trong khay Cần xem lại.

## Cấu trúc

- `index.php`: điểm vào duy nhất. `.htaccess` chỉ cho mở trực tiếp `assets/`.
- `app/DocCau.php`: bộ đọc câu, không gọi AI. `app/KhoMuc.php`: đọc ghi các mục. `app/DangNhap.php`, `app/SaoLuu.php`, `app/TongKet.php`, `app/HopViec.php`, `app/CoVan.php`, `app/Api.php`.
- `sql/`: các bảng, chạy theo thứ tự và chạy lại được.
- `assets/`: giao diện JavaScript thuần. Lịch dùng [EventCalendar](https://github.com/vkurko/calendar) (MIT); phông Be Vietnam Pro và Source Serif 4 (OFL).

## Nhắc việc qua Google Calendar

Trong Cài đặt, bấm "Tạo tập lệnh nối" rồi dán vào script.google.com theo hướng dẫn trên trang. Tập lệnh (`app/google-calendar.gs`) chạy trong chính tài khoản Google đó, mỗi 10 phút lấy các mục có ngày giờ và ghi vào một lịch riêng tên Thu Ký kèm lời nhắc. Chiều ngược lại, tập lệnh chép sự kiện của những lịch được tích trong Cài đặt vào Thu Ký; không lịch nào được chép nếu chưa tích. Mỗi chiều chỉ ghi vào phần của mình; trang không giữ quyền nào của tài khoản Google. Mục riêng tư chỉ hiện là "Việc riêng".

## Dự án, tổng kết và Hộp việc

- Trang Dự án liệt kê từng khoảng thời gian, phần thời gian đã qua và các mục đã gắn.
- Cuối mỗi ngày và mỗi tuần có ô tổng kết. "Soạn nháp từ ghi chép" gom các mục trong kỳ theo luật viết sẵn, không gọi AI. Trang tuần còn nêu việc quá hạn, ngày làm việc chưa ghi và dự án 14 ngày không có ghi chép.
- Lịch hiện thêm việc và dự án có hạn của Hộp việc, viền đứt nét. Trang mở tệp SQLite của Hộp việc ở chế độ chỉ đọc (`hop_viec` trong cấu hình), không sửa gì bên đó.
- "Điền vào lịch" trong Cài đặt chép việc còn mở, dự án có hạn và các dòng OPPM thành mục sửa được (`app/DienSan.php`), rồi tự cập nhật mỗi đêm. Bảng `nguon_muc` nhớ nguồn của từng mục: điền lại không trùng, chỗ đã sửa giữ nguyên, mục đã xoá không quay lại.

## Cố vấn

Ba cố vấn (Claude, Antigravity, và Ba Sáu chạy bằng Ollama) chỉ được gọi khi bấm nút. Trang hiện nguyên văn phần sẽ gửi, bỏ được từng mục, rồi mới có nút Gửi.

- Mục riêng tư, và tên dự án riêng tư, không bao giờ gửi cho Claude hoặc Antigravity. Ba Sáu chỉ nhận khi tự tích từng mục.
- Cố vấn chỉ đề xuất. Mỗi thay đổi phải bấm Đồng ý, và hoàn tác được.
- `app/tram-co-van.py` là trạm chạy trên máy nhà: tải ở Cài đặt, tự hỏi trang có việc không, gọi cố vấn rồi nộp trả lời. Máy nhà không mở cổng nào. Tắt máy thì câu hỏi nằm chờ.

## Triển khai

Cần PHP 8.3 (pdo_mysql, pdo_sqlite, mbstring, intl, zlib) và MySQL hoặc MariaDB.

1. Đặt mã vào thư mục `thu-ky` của trang web.
2. Chép `config.mau.php` thành `private/thu-ky/config.php`, nằm **ngoài** thư mục web (cạnh `public_html`), quyền 0600, rồi điền CSDL.
3. `php bin/cai-dat.php` tạo bảng. Chạy lại sau mỗi lần cập nhật cũng không mất dữ liệu.
4. `php bin/lien-ket-mat-khau.php` in ra liên kết đặt mật khẩu dùng một lần.
5. Đặt lịch chạy mỗi đêm: `php bin/sao-luu.php`.

Khôi phục: `php bin/khoi-phuc.php <tệp sao lưu> --dong-y`. Lệnh này tự giữ một bản hiện tại trước khi thay. Bản sao lưu không chứa mật khẩu đăng nhập.

## Kiểm thử

```sh
php tests/doc-cau.php
node tests/google-calendar.cjs
# cần python3 để thử cả trạm cố vấn
THU_KY_THU_CSDL=thu_ky_thu THU_KY_THU_NGUOI=root THU_KY_THU_MAT_KHAU=... php tests/api.php
```

Phép thử API xoá mọi bảng trong CSDL được chỉ định, nên tên CSDL đó phải kết thúc bằng `_thu`.
