<?php

namespace App\Filament\Support;

use Filament\Forms\Components\FileUpload;


final class ImageCropPreset
{
    public const RATIO_SQUARE = '1:1';

    public const RATIO_BANNER_HOME = '2.8:1';


    public const RATIO_BANNER = self::RATIO_BANNER_HOME;

    public const RATIO_BANNER_EXPLORE = '2.4:1';


    public const MAX_IMAGE_KB = 5120;


    public const MAX_AVATAR_KB = 2048;


    public const MAX_AUDIO_KB = 51200;

    public static function audioThumbnail(FileUpload $field): FileUpload
    {
        return self::applySquareCrop($field, size: 800)
            ->maxSize(self::MAX_IMAGE_KB)
            ->helperText('Tỉ lệ vuông 1:1 — khớp ảnh bìa trên app (home, player, danh sách). Tối đa 5MB.');
    }

    public static function playlistCover(FileUpload $field): FileUpload
    {
        return self::applySquareCrop($field, size: 600)
            ->maxSize(self::MAX_IMAGE_KB)
            ->helperText('Tỉ lệ vuông 1:1 — khớp ảnh playlist trên app (100×100). Tối đa 5MB.');
    }

    public static function homeBanner(FileUpload $field): FileUpload
    {
        return self::applyAspectRatioCrop(
            field: $field,
            ratio: self::RATIO_BANNER_HOME,
            width: 1400,
            height: 500,
        )
            ->maxSize(self::MAX_IMAGE_KB)
            ->helperText('Tỉ lệ 2.8:1 — banner tab Trang chủ (cao 120px, full width). Tối đa 5MB.');
    }

    public static function exploreBanner(FileUpload $field): FileUpload
    {
        return self::applyAspectRatioCrop(
            field: $field,
            ratio: self::RATIO_BANNER_EXPLORE,
            width: 1400,
            height: 583,
        )
            ->maxSize(self::MAX_IMAGE_KB)
            ->helperText('Tỉ lệ 2.4:1 — banner tab Khám phá (cao 140px, full width). Tối đa 5MB.');
    }


    public static function banner(FileUpload $field): FileUpload
    {
        return self::homeBanner($field);
    }

    public static function avatarEditor(FileUpload $field): FileUpload
    {
        return $field
            ->imageEditor()
            ->circleCropper()
            ->maxSize(self::MAX_AVATAR_KB)
            ->imageEditorAspectRatioOptions([self::RATIO_SQUARE])
            ->helperText('Ảnh vuông 1:1, hiển thị tròn trên app. Tối đa 2MB.');
    }

    private static function applySquareCrop(FileUpload $field, int $size): FileUpload
    {
        return self::applyAspectRatioCrop($field, self::RATIO_SQUARE, $size, $size);
    }

    private static function applyAspectRatioCrop(
        FileUpload $field,
        string $ratio,
        int $width,
        int $height,
    ): FileUpload {
        return $field
            ->imageEditor()
            ->imageAspectRatio($ratio)
            ->imageEditorAspectRatioOptions([$ratio])
            ->automaticallyOpenImageEditorForAspectRatio()
            ->automaticallyCropImagesToAspectRatio()
            ->automaticallyResizeImagesMode('cover')
            ->automaticallyResizeImagesToWidth((string) $width)
            ->automaticallyResizeImagesToHeight((string) $height);
    }
}
