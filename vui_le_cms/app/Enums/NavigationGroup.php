<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum NavigationGroup: string implements HasLabel
{
    case CONTENT = 'content';
    case REPORTS = 'reports';
    case USER_MANAGEMENT = 'users';
    case SYSTEM = 'system';
    case FEEDBACK = 'feedback';
    case MARKETING = 'marketing';

    public function getLabel(): string
    {
        return match ($this) {
            self::CONTENT         => 'Nội dung',
            self::REPORTS         => 'Báo cáo học tập',
            self::USER_MANAGEMENT => 'Người dùng',
            self::SYSTEM          => 'Hệ thống',
            self::FEEDBACK        => 'Phản hồi',
            self::MARKETING       => 'Quảng bá',
        };
    }
}
