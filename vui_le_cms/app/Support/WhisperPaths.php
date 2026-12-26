<?php

namespace App\Support;

class WhisperPaths
{
    public static function extendExecutionTime(): void
    {
        $seconds = (int) config('services.whisper.max_execution_seconds', 1200);

        if ($seconds <= 0) {
            return;
        }

        @set_time_limit($seconds);
        @ini_set('max_execution_time', (string) $seconds);
    }

    public static function bin(): string
    {
        $configured = config('services.whisper.path', '/var/www/whisper.cpp/build/bin/whisper-cli');

        if (self::isUsableBinaryPath($configured)) {
            return $configured;
        }

        foreach (self::binCandidates() as $candidate) {
            if (self::isUsableBinaryPath($candidate)) {
                return $candidate;
            }
        }

        return $configured;
    }

    public static function model(): string
    {
        $configured = config('services.whisper.model', '/var/www/whisper.cpp/models/ggml-base.en.bin');

        if (is_file($configured)) {
            return $configured;
        }

        foreach (self::modelCandidates() as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return $configured;
    }

    public static function modelLabel(): string
    {
        return basename(str_replace('\\', '/', self::model()));
    }


    private static function binCandidates(): array
    {
        return [
            '/var/www/whisper.cpp/build/bin/whisper-cli',
            base_path('../whisper.cpp/build/bin/whisper-cli'),
            base_path('tools/whisper/whisper-cli.exe'),
            base_path('../whisper.cpp/build/bin/Release/whisper-cli.exe'),
            base_path('../whisper.cpp/build/bin/whisper-cli.exe'),
        ];
    }


    private static function modelCandidates(): array
    {
        return [
            '/var/www/whisper.cpp/models/ggml-base.en.bin',
            base_path('../whisper.cpp/models/ggml-base.en.bin'),
            base_path('tools/whisper/models/ggml-base.en.bin'),
        ];
    }

    private static function isUsableBinaryPath(string $path): bool
    {
        if (! is_file($path)) {
            return false;
        }

        $normalized = str_replace('\\', '/', $path);

        if (PHP_OS_FAMILY === 'Windows' && str_starts_with($normalized, '/')) {
            return false;
        }

        if (PHP_OS_FAMILY !== 'Windows') {
            if (preg_match('#^[A-Za-z]:/#', $normalized)) {
                return false;
            }

            if (str_ends_with(strtolower($path), '.exe')) {
                return false;
            }

            return is_executable($path);
        }

        return true;
    }
}
