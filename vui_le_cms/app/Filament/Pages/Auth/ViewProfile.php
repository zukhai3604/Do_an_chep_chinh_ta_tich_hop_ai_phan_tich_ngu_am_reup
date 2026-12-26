<?php

namespace App\Filament\Pages\Auth;

use App\Filament\Resources\UserResource;
use App\Filament\Support\CmsEntityUrls;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Placeholder;
use Filament\Pages\Page;
use Filament\Pages\Concerns\HasTopbar;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Filament\Schemas\Components\EmbeddedSchema;
use Illuminate\Support\Facades\Route;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use LogicException;

class ViewProfile extends Page
{
    use HasTopbar;

    protected static bool $isDiscovered = false;

    protected static ?string $title = 'Thông tin cá nhân';

    protected string $view = 'filament-panels::auth.pages.edit-profile';

    public static function getLabel(): string
    {
        return 'Thông tin cá nhân';
    }

    public static function getRelativeRouteName(Panel $panel): string
    {
        return 'profile';
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return 'profile';
    }

    public static function registerRoutes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        if (filled(static::getCluster())) {
            Route::name(static::prependClusterRouteBaseName($panel, ''))
                ->prefix(static::prependClusterSlug($panel, ''))
                ->group(fn () => static::routes($panel, $configuration));

            return;
        }

        static::routes($panel, $configuration);
    }

    public static function getRouteName(?Panel $panel = null): string
    {
        $panel ??= Filament::getCurrentOrDefaultPanel();

        return $panel->generateRouteName('auth.' . static::getRelativeRouteName($panel));
    }

    public static function isSimple(): bool
    {
        return Filament::isProfilePageSimple();
    }

    public function getUser(): Authenticatable & Model
    {
        $user = Filament::auth()->user();

        if (! $user instanceof Model) {
            throw new LogicException('The authenticated user object must be an Eloquent model.');
        }

        return $user;
    }

    public function mount(): void
    {
        $user = $this->getUser()->fresh();

        if ($user instanceof User) {
            $user->loadMissing('roles');
        }
    }


    protected function getHeaderActions(): array
    {
        return [
            $this->makeEditProfileAction('edit_profile_header'),
        ];
    }

    protected function makeEditProfileAction(string $name = 'edit_profile'): Action
    {
        return Action::make($name)
            ->label('Chỉnh sửa thông tin cá nhân')
            ->icon('heroicon-o-pencil-square')
            ->action(fn () => $this->redirect(EditProfile::getUrl()));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Thông tin cá nhân')
                    ->schema([
                        Grid::make(3)->schema([
                            Grid::make(1)->schema([
                                Placeholder::make('avatar_view')
                                    ->label('Ảnh đại diện')
                                    ->content(function (): HtmlString {
                                        $user = $this->getUser();

                                        return new HtmlString(
                                            '<img src="' . e(CmsEntityUrls::userAvatarUrl($user instanceof User ? $user : null)) . '" class="cms-avatar cms-avatar--md cms-avatar--brand" alt="" />'
                                        );
                                    }),
                            ])->columnSpan(1),

                            Grid::make(2)->schema([
                                Placeholder::make('name_view')
                                    ->label('Họ tên')
                                    ->content(fn (): string => e($this->getUser()->name ?: '—')),
                                Placeholder::make('email_view')
                                    ->label('Email')
                                    ->content(fn (): string => e($this->getUser()->email ?: '—')),
                                Placeholder::make('phone_view')
                                    ->label('Số điện thoại')
                                    ->content(fn (): string => e($this->getUser()->phone ?: '—')),
                                Placeholder::make('birth_date_view')
                                    ->label('Ngày sinh')
                                    ->content(function (): string {
                                        $birthDate = $this->getUser()->birth_date;

                                        return filled($birthDate)
                                            ? Carbon::parse($birthDate)->format('d/m/Y')
                                            : '—';
                                    }),
                                Placeholder::make('gender_view')
                                    ->label('Giới tính')
                                    ->content(fn (): string => UserResource::genderLabel($this->getUser()->gender)),
                                Placeholder::make('roles_view')
                                    ->label('Vai trò')
                                    ->visible(fn (): bool => $this->getUser() instanceof User)
                                    ->content(fn (): HtmlString => UserResource::roleBadgesHtml(
                                        $this->getUser() instanceof User ? $this->getUser() : null,
                                    )),
                                Placeholder::make('status_view')
                                    ->label('Trạng thái')
                                    ->content(fn (): HtmlString => UserResource::statusBadgeHtml($this->getUser()->status)),
                            ])->columnSpan(2),
                        ]),
                    ]),
            ]);
    }

    public function defaultForm(Schema $schema): Schema
    {
        return $schema
            ->inlineLabel(! static::isSimple())
            ->statePath('data');
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([EmbeddedSchema::make('form')])
                    ->id('form'),
            ]);
    }

    public function getTitle(): string | Htmlable
    {
        return static::getLabel();
    }
}
