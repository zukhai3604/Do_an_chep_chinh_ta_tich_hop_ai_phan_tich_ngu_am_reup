<?php

namespace App\Filament\Concerns;

use App\Services\Auth\CmsPermissionService;
use Illuminate\Database\Eloquent\Model;

trait AuthorizesCmsPermission
{
    protected static function cmsModule(): ?string
    {
        return null;
    }


    protected static function cmsViewAnyActions(): array
    {
        return ['view'];
    }

    protected static function cmsPermissionName(string $action): string
    {
        return app(CmsPermissionService::class)->permissionName(static::cmsModule() ?? '', $action);
    }

    public static function cmsAllows(string $action): bool
    {
        $module = static::cmsModule();

        if ($module === null || $module === '') {
            return false;
        }

        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return app(CmsPermissionService::class)->userCan($user, static::cmsPermissionName($action));
    }


    protected static function cmsAllowsAny(array $actions): bool
    {
        foreach ($actions as $action) {
            if (static::cmsAllows($action)) {
                return true;
            }
        }

        return false;
    }

    public static function canViewAny(): bool
    {
        if (static::cmsModule()) {
            return static::cmsAllowsAny(static::cmsViewAnyActions());
        }

        return parent::canViewAny();
    }

    public static function canCreate(): bool
    {
        if (static::cmsModule()) {
            return static::cmsAllows('create');
        }

        return parent::canCreate();
    }

    public static function canEdit(Model $record): bool
    {
        if (static::cmsModule()) {
            return static::cmsAllows('update');
        }

        return parent::canEdit($record);
    }

    public static function canDelete(Model $record): bool
    {
        if (static::cmsModule()) {
            return static::cmsAllows('delete');
        }

        return parent::canDelete($record);
    }

    public static function canView(Model $record): bool
    {
        if (static::cmsModule()) {
            return static::cmsAllows('view');
        }

        return parent::canView($record);
    }

    public static function shouldRegisterNavigation(): bool
    {
        if (! static::$shouldRegisterNavigation) {
            return false;
        }

        return static::canViewAny();
    }
}
