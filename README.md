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

Trong Cài đặt, bấm "Tạo tập lệnh nối" rồi dán vào script.google.com theo hướng dẫn trên trang. Tập lệnh (`app/google-calendar.gs`) chạy trong chính tài khoản Google đó, mỗi 10 phút lấy các mục có ngày giờ và ghi vào một lịch riêng tên Thu Ký kèm lời nhắc. Chiều ngược lại, tập lệnh chép sự kiện của những lịch được tích trong Cài đặt vào Thu Ký; không lịch nào được chép nếu chưa tích. Tập lệnh cũng gửi thư nhắc cho chính tài khoản đó: tóm tắt buổi sáng và hạn của ngày mai (`app/ThuNhac.php`), đổi giờ hoặc tắt trong Cài đặt. Mỗi chiều chỉ ghi vào phần của mình; trang không giữ quyền nào của tài khoản Google. Mục riêng tư chỉ hiện là "Việc riêng".

## Thư trường

- `app/thu-truong.gs` chạy trong tài khoản thư với quyền chỉ đọc (`gmail.readonly`, khai trong `app/thu-truong.json`). Mỗi 10 phút nó hỏi trang có việc không. Trang quyết định khi nào lấy: mỗi ngày một lần theo giờ trong Cài đặt, hoặc lấy lùi 12 tháng khi bấm nút. Đứt giữa chừng thì lần sau làm tiếp, thư trùng tự bị bỏ qua.
- Nội dung lưu dạng Markdown (`app/HtmlMd.php`), chỉ ghi tên tệp đính kèm. Tải tất cả thành một tệp .md trong Cài đặt.
- `app/DocThu.php` phân loại bằng luật, không gọi AI. `app/Gemini.php` đọc thêm bằng Gemini API, **mặc định tắt**: người dùng dán khoá và bật trong Cài đặt. Khoá nằm trong `gemini.key` cạnh `config.php` (quyền 0600), không vào CSDL, bản sao lưu hay nhật ký lỗi, không trả về trình duyệt. Thời hạn Gemini đưa ra chỉ được nhận khi câu trích có thật trong thư. Gemini lỗi thì kết quả theo luật vẫn còn.
- `app/PhanTich.php`: nút "Phân tích, phân loại việc" dưới ô ghi. Gemini tách một đoạn thành nhiều mục (không có khoá hoặc Gemini lỗi thì dùng bộ đọc câu và nói rõ), người dùng sửa rồi mới lưu. Mục có tích thì trình duyệt gửi thêm sang Hộp việc bằng phiên đăng nhập Hộp việc của người dùng. Hạn và lịch từ ngày nhận thư trở đi (thư cũ: từ hôm nay trở đi) thành mục trong khay Cần xem lại.
- Thư không nằm trong bản sao lưu hằng đêm, vì lấy lại được từ hộp thư.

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

## Sổ nhật ký

Mỗi ngày một trang (`#/so`, `app/NhatKy.php`), tự viết hoặc bấm nút nhờ Ba Sáu hay Antigravity viết qua trạm máy nhà. Lời nhắc chỉ gồm ghi chép, lịch, việc đã xong và thư của ngày đó. Antigravity không nhận mục riêng tư, thư đã gửi hay phần tự tổng kết. Viết lại không đè bài đã sửa tay hoặc bài của cố vấn khác: bản mới nằm riêng chờ chọn.

## Báo cáo theo khoảng ngày

`#/bao-cao` (`app/BaoCao.php`) đếm việc hoàn thành, tỷ lệ đúng hạn, họp và sự kiện theo loại, dự án, nhãn, từng tuần hoặc tháng; in ra hoặc tải Excel (`app/Xlsx.php`). Việc của Hộp việc đọc thẳng từ đó, ngày xong là lúc được duyệt, nên bản điền sẵn trên lịch không bị đếm lần hai. Mục riêng tư không bao giờ vào báo cáo; thư, Google Calendar và việc giao cho trợ lý AI chỉ tính khi tích.

Nhãn **Trường** (`app/Truong.php`, `sql/010`): mỗi việc thuộc Trường, Cá nhân hoặc Chưa rõ, tính bằng luật từ tiêu đề và dự án mỗi lần đọc nên việc cũ và mới đều có. Có dấu hiệu cả hai phía thì để Chưa rõ, không lặng lẽ loại ra. Chỗ người dùng chọn tay (bảng `thuoc`) thắng luật; từ khoá riêng đặt trong Cài đặt, không nằm trong mã. Báo cáo có ô "Chỉ việc của trường", hồ sơ đánh giá mặc định chỉ đưa ra việc của trường.

Tiêu chí bật **Đếm thẳng theo lịch** (`sql/011`) tự nhận các buổi khớp từ khoá, nên xoá buổi trên Google Calendar thì số giảm theo; `{số}` trong nội dung được thay khi tải Excel. Tập lệnh lịch chép từ đầu kỳ đánh giá đang mở.

**Tệp đính kèm thư trường** (`app/TepThu.php`): tập lệnh thư gửi danh mục tệp, rồi chỉ gửi nội dung khi trạm trên máy nhà đang chạy. Trạm lưu vào thư mục ghi sẵn trong tệp trạm, không ghi đè, không mở hay chạy tệp; máy chủ xoá bản tạm ngay khi trạm báo xong hoặc sau hai ngày. Tệp trong kỳ hiện ở hồ sơ đánh giá làm gợi ý minh chứng.

## Hồ sơ đánh giá hằng năm

`#/danh-gia` (`app/DanhGia.php`) xếp việc đã làm vào bộ tiêu chí của từng kỳ. Mẫu đổi thì dán lại bảng tiêu chí từ Excel (STT, nội dung, mức điểm, từ khoá); kỳ mới chép được tiêu chí của kỳ cũ. Từ khoá chỉ tạo gợi ý: việc chỉ vào hồ sơ khi người dùng xếp. Bộ tiêu chí và nội dung kê khai nằm trong CSDL, không đưa vào repo.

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
node tests/thu-truong.cjs
php tests/doc-thu.php
# cần python3 để thử cả trạm cố vấn
THU_KY_THU_CSDL=thu_ky_thu THU_KY_THU_NGUOI=root THU_KY_THU_MAT_KHAU=... php tests/api.php
```

Phép thử API xoá mọi bảng trong CSDL được chỉ định, nên tên CSDL đó phải kết thúc bằng `_thu`.
