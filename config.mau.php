<?php
// Mẫu cấu hình. Chép tệp này ra NGOÀI thư mục web rồi điền giá trị thật:
//   domains/hopviec.diemdanhsv.com/private/thu-ky/config.php   (quyền 0600)
// Không điền giá trị thật vào tệp mẫu này: repo đang công khai.
return [
    // Địa chỉ gốc của trang. Khi chuyển sang tên miền con riêng chỉ cần đổi hai dòng này.
    'nguon' => 'https://hopviec.diemdanhsv.com',
    'goc' => '/thu-ky/',

    'csdl' => [
        'may' => '127.0.0.1',
        'cong' => 3306,
        'ten' => 'TEN_CSDL',
        'nguoi_dung' => 'NGUOI_DUNG_CSDL',
        'mat_khau' => 'MAT_KHAU_CSDL',
    ],

    // Thư mục giữ bản sao lưu mỗi đêm, cũng phải nằm ngoài thư mục web.
    'thu_muc_sao_luu' => __DIR__ . '/sao-luu',
    'so_ban_sao_luu' => 30,

    // Tệp dữ liệu của Hộp việc, chỉ đọc, để hiện việc có hạn trên lịch. Bỏ dòng này thì tự tìm cạnh public_html;
    // đặt null để tắt.
    // 'hop_viec' => '/đường/dẫn/hopviec-data/hopviec.sqlite',

    // Khoá Gemini không đặt ở đây: dán trong Cài đặt, trang tự giữ ở tệp gemini.key cạnh tệp này.
];
