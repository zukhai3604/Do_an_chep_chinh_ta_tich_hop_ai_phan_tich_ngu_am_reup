<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    public function getTitle(): string | Htmlable
    {
        return 'Người dùng';
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Quản lý toàn bộ tài khoản học viên và nhân sự hệ thống. Sử dụng bộ lọc (Filter) bên phải để phân loại.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Tạo tài khoản'),
        ];
    }
}
