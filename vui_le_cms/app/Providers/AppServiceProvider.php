<?php

namespace App\Providers;

use App\Services\AiCoach\Phonetics\IpaLookupService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{

    public function register(): void
    {
        $this->app->singleton(IpaLookupService::class);


        $cloudName = env('CLOUDINARY_CLOUD_NAME', 'vuile_mock_cloud');
        if ($cloudName === 'vuile_mock_cloud' || empty($cloudName)) {
            $envPath = base_path('.env');
            if (file_exists($envPath)) {
                $envContent = file_get_contents($envPath);
                preg_match_all('/^([A-Z0-9_]+)=(.*)$/m', $envContent, $matches, PREG_SET_ORDER);

                $dynamicVars = [];
                foreach ($matches as $match) {
                    $key = trim($match[1]);
                    $val = trim($match[2], " \t\n\r\0\x0B\"");
                    if (str_starts_with($key, 'CLOUDINARY_')) {
                        $_ENV[$key] = $val;
                        $_SERVER[$key] = $val;
                        putenv("$key=$val");
                        $dynamicVars[$key] = $val;
                    }
                }


                if (isset($dynamicVars['CLOUDINARY_CLOUD_NAME'])) {
                    config(['filesystems.disks.cloudinary.cloud' => $dynamicVars['CLOUDINARY_CLOUD_NAME']]);
                }
                if (isset($dynamicVars['CLOUDINARY_API_KEY'])) {
                    config(['filesystems.disks.cloudinary.key' => $dynamicVars['CLOUDINARY_API_KEY']]);
                }
                if (isset($dynamicVars['CLOUDINARY_API_SECRET'])) {
                    config(['filesystems.disks.cloudinary.secret' => $dynamicVars['CLOUDINARY_API_SECRET']]);
                }
                if (isset($dynamicVars['CLOUDINARY_URL'])) {
                    config(['filesystems.disks.cloudinary.url' => $dynamicVars['CLOUDINARY_URL']]);
                    config(['cloudinary.cloud_url' => $dynamicVars['CLOUDINARY_URL']]);
                } else if (isset($dynamicVars['CLOUDINARY_API_KEY']) && isset($dynamicVars['CLOUDINARY_API_SECRET']) && isset($dynamicVars['CLOUDINARY_CLOUD_NAME'])) {
                    $url = 'cloudinary://'.$dynamicVars['CLOUDINARY_API_KEY'].':'.$dynamicVars['CLOUDINARY_API_SECRET'].'@'.$dynamicVars['CLOUDINARY_CLOUD_NAME'];
                    config(['cloudinary.cloud_url' => $url]);
                }
            }
        }

    }


    public function boot(): void
    {
        $compiledViewsPath = config('view.compiled');
        if (is_string($compiledViewsPath) && $compiledViewsPath !== '' && ! is_dir($compiledViewsPath)) {
            @mkdir($compiledViewsPath, 0775, true);
        }

        if (! $this->app->runningInConsole()) {
            $request = request();

            if ($request->hasHeader('Host')) {
                \Illuminate\Support\Facades\URL::forceRootUrl($request->getSchemeAndHttpHost());
                config(['session.secure' => $request->isSecure()]);
            }
        } else {
            $appUrl = config('app.url');
            if (is_string($appUrl) && $appUrl !== '') {
                \Illuminate\Support\Facades\URL::forceRootUrl($appUrl);
            }
        }


        \Illuminate\Support\Facades\Vite::createAssetPathsUsing(
            fn (string $path) => '/'.ltrim($path, '/')
        );


        \Illuminate\Database\Eloquent\Relations\Relation::morphMap([
            'comment' => \App\Models\Comment::class,
            'audio' => \App\Models\Audio::class,
            'playlist' => \App\Models\Playlist::class,
        ]);

        \App\Models\AudioLine::observe(\App\Observers\AudioLineObserver::class);
        \App\Models\AppNotification::observe(\App\Observers\AppNotificationObserver::class);
        \App\Models\AudioScript::observe(\App\Observers\AudioScriptObserver::class);

        \Illuminate\Support\Facades\Gate::policy(\App\Models\User::class, \App\Policies\UserPolicy::class);
        \Illuminate\Support\Facades\Gate::policy(\App\Models\Playlist::class, \App\Policies\PlaylistPolicy::class);


        \Illuminate\Support\Facades\Gate::before(function ($user, $ability) {
            if ($user->isAdmin()) {
                return true;
            }
        });

        $permissionService = app(\App\Services\Auth\CmsPermissionService::class);

        foreach ($permissionService->allPermissionNames() as $permission) {
            \Illuminate\Support\Facades\Gate::define($permission, function ($user) use ($permission) {
                return $user->hasPermission($permission);
            });
        }

        foreach (array_keys(config('cms_permissions.legacy_map', [])) as $legacyPermission) {
            \Illuminate\Support\Facades\Gate::define($legacyPermission, function ($user) use ($legacyPermission) {
                if ($user->hasPermission($legacyPermission)) {
                    return true;
                }

                foreach (config("cms_permissions.legacy_map.{$legacyPermission}", []) as $mapped) {
                    if ($user->hasPermission($mapped)) {
                        return true;
                    }
                }

                return false;
            });
        }


        \Illuminate\Support\Facades\Event::subscribe(\App\Listeners\UserLearningHistorySubscriber::class);


        \Illuminate\Support\Facades\Event::subscribe(\App\Listeners\AnalyticsAggregator::class);


        \Illuminate\Support\Facades\Event::listen(\App\Events\AudioViewed::class, [\App\Listeners\UpdateAudioAnalytics::class, 'handleAudioViewed']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\AudioPlayed::class, [\App\Listeners\UpdateAudioAnalytics::class, 'handleAudioPlayed']);
        \Illuminate\Support\Facades\Event::listen(\App\Events\ClozeAttemptSubmitted::class, [\App\Listeners\UpdateAudioAnalytics::class, 'handleClozeAttemptSubmitted']);

        \Illuminate\Support\Facades\Event::listen(
            \App\Events\UserActivityCompleted::class,
            \App\Listeners\ProcessUserActivity::class,
        );

        \Illuminate\Support\Facades\Event::listen(
            \App\Events\SnapshotSwitched::class,
            \App\Listeners\SnapshotSwitchedListener::class,
        );
        \Illuminate\Support\Facades\Event::listen(
            \App\Events\SnapshotPublished::class,
            \App\Listeners\ClearSnapshotCache::class,
        );
        \Illuminate\Support\Facades\Event::listen(
            \App\Events\InvalidateCacheEvent::class,
            \App\Listeners\ClearApiCacheListener::class,
        );

        \App\Filament\Support\CmsActionConfirmations::bootDefaults();
        \App\Filament\Support\CmsFilamentLocale::boot();

        $forgetFilterOptions = fn () => \App\Support\Cache\AudioFilterOptionsCache::forget();
        foreach ([
            \App\Models\AudioCategory::class,
            \App\Models\AudioSource::class,
            \App\Models\AudioDifficulty::class,
            \App\Models\AudioTag::class,
            \App\Models\AudioTopic::class,
        ] as $modelClass) {
            $modelClass::saved($forgetFilterOptions);
            $modelClass::deleted($forgetFilterOptions);
        }
    }
}
