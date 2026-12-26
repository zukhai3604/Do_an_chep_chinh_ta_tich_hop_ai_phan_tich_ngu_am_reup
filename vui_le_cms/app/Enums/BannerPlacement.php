<?php

namespace App\Enums;

enum BannerPlacement: string
{
    case Homepage = 'homepage';
    case Explore = 'explore';

    public function label(): string
    {
        return match ($this) {
            self::Homepage => 'Trang chủ',
            self::Explore => 'Khám phá',
        };
    }


    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
