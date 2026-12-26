<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Services\Audio\Whisper\LocalWhisperClient;
use App\Services\Audio\Whisper\WhisperJsonParser;
use App\Services\Audio\Whisper\WhisperCsvParser;
use App\Services\Audio\AudioLineService;
use App\Services\Audio\AudioProgressManager;
use App\Services\Audio\DbAudioProgressService;

class AudioServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(WhisperJsonParser::class, WhisperJsonParser::class);
        $this->app->singleton(WhisperCsvParser::class, WhisperCsvParser::class);
        $this->app->singleton(LocalWhisperClient::class, LocalWhisperClient::class);
        
        $this->app->singleton(AudioLineService::class, AudioLineService::class);
        $this->app->singleton(DbAudioProgressService::class, DbAudioProgressService::class);
        $this->app->singleton(AudioProgressManager::class, AudioProgressManager::class);
    }

    public function boot(): void
    {
        //
    }
}
