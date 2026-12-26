<?php


namespace App\Filament\Support;


final class CmsContentLabels

{


    public const PHIEN_BAN = 'Phiên bản';


    public const PHIEN_BAN_NOI_DUNG = 'Phiên bản nội dung';


    public const TACH_DONG_LOI = 'Đồng bộ lời với âm thanh';


    public const TAO_CAC_DOAN_LOI = 'Tạo các đoạn lời';


    public const SUA_LOI_THOAI = 'Sửa lời thoại';


    public const LUU_LOI_THOAI = 'Lưu lời thoại';

    public const KIEM_TRA_LAI_LOI = 'Kiểm tra lại lời';


    public const SECTION_LOI_THOAI = 'Lời thoại';


    public const XEM_TRUOC_LOI = 'Xem trước';


    public const DA_KHOP_AUDIO = 'Đã khớp audio';


    public const CHUA_KHOP_AUDIO = 'Chưa khớp audio';


    public const DANG_XU_LY_AUDIO = 'Đang xử lý audio…';


    public static function modalSuaLoiThoai(?int $version = null): string

    {

        if ($version !== null) {

            return 'Sửa lời thoại — phiên bản v' . $version;

        }


        return self::SUA_LOI_THOAI;

    }


    public static function modalSuaLoiThoaiMoTa(): string

    {

        return 'Gõ lời tiếng Anh nghe được trong file audio (ô trái). '
            . 'Bên phải đánh dấu từ cần xem lại (cam/đỏ). '
            . 'Sau khi sửa, bấm **' . self::KIEM_TRA_LAI_LOI . '** rồi **' . self::LUU_LOI_THOAI . '** khi đã khớp audio. '
            . 'Tiếp theo quay lại trang bài nghe và mở **' . self::TACH_DONG_LOI . '**.';

    }


    public static function trangThaiPhienBan(?string $status): string

    {

        return match ($status) {

            'draft' => 'Bản nháp',

            'published' => 'Đang phát hành',

            'pending_publish' => 'Chờ phát hành',

            'archived' => 'Đã lưu trữ',

            default => 'Không rõ',

        };

    }

}
