<?php
declare(strict_types=1);

namespace ThuKy;

/** Lỗi được phép hiện cho người dùng, kèm mã HTTP. */
final class LoiYeuCau extends \RuntimeException
{
    public function __construct(string $thongBao, public readonly int $ma = 400, public readonly array $kem = [])
    {
        parent::__construct($thongBao);
    }
}
