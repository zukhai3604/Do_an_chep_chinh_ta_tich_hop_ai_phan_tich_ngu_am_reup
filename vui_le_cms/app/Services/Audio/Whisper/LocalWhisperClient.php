<?php

namespace App\Services\Audio\Whisper;

use App\Services\Audio\DTOs\WhisperResult;
use App\Services\Audio\Whisper\WhisperJsonParser;
use App\Support\WhisperPaths;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Exception;

class LocalWhisperClient
{
    public function __construct(
        protected WhisperJsonParser $parser
    ) {}

    public function transcribe(string $audioPath, string $language = 'en'): WhisperResult
    {
        if (!file_exists($audioPath)) {
            throw new Exception("Audio file not found: " . $audioPath);
        }

        WhisperPaths::extendExecutionTime();

        $wavPath = $this->convertToWav($audioPath);

        $bin = WhisperPaths::bin();
        $model = WhisperPaths::model();

        if (!is_file($bin)) {
            throw new Exception(
                'Whisper CLI không tìm thấy tại: ' . $bin . '. '
                . 'Cấu hình WHISPER_PATH trong .env hoặc đặt whisper-cli.exe tại tools/whisper/whisper-cli.exe.'
            );
        }

        if (!is_file($model)) {
            throw new Exception(
                'Whisper model không tìm thấy tại: ' . $model . '. '
                . 'Cấu hình WHISPER_MODEL_PATH trong .env hoặc tải ggml-base.en.bin vào tools/whisper/models/.'
            );
        }

        $threads = (int) config('services.whisper.threads', 4);
        $process = new Process([
            $bin,
            '-m', $model,
            '-f', $wavPath,
            '-l', $language,
            '-t', (string) $threads,
            '-ojf',
        ]);

        $process->setTimeout(1200);
        $process->run();

        if (!$process->isSuccessful()) {
            \Illuminate\Support\Facades\Log::error("Whisper CLI Failed", [
                'command' => $process->getCommandLine(),
                'output' => $process->getOutput(),
                'error' => $process->getErrorOutput()
            ]);
            @unlink($wavPath);
            throw new ProcessFailedException($process);
        }

        $jsonPath = $wavPath . '.json';
        $result = $this->parser->parse($jsonPath);

        @unlink($wavPath);
        @unlink($jsonPath);

        return $result;
    }

    protected function convertToWav(string $audioPath): string
    {
        $tempDir = storage_path('app/temp');
        if (!file_exists($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $wavPath = $tempDir . '/' . uniqid() . '.wav';

        $ffmpeg = $this->resolveFfmpegPath();

        $process = new Process([
            $ffmpeg, '-y', '-i', $audioPath,
            '-ar', '16000', '-ac', '1', '-c:a', 'pcm_s16le', $wavPath,
        ]);

        $process->run();

        if (!$process->isSuccessful()) {
            $stderr = $process->getErrorOutput();
            \Illuminate\Support\Facades\Log::error("FFmpeg Conversion Failed", [
                'audioPath' => $audioPath,
                'ffmpeg' => $ffmpeg,
                'output' => $process->getOutput(),
                'error' => $stderr,
            ]);

            if (str_contains($stderr, 'not recognized') || str_contains($stderr, 'No such file or directory')) {
                throw new Exception(
                    'FFmpeg chưa được cài hoặc chưa có trong PATH. '
                    . 'Cài ffmpeg (choco install ffmpeg) hoặc đặt binary tại tools/ffmpeg/ffmpeg.exe, '
                    . 'rồi cấu hình FFMPEG_PATH trong .env.'
                );
            }

            throw new ProcessFailedException($process);
        }

        return $wavPath;
    }

    protected function resolveFfmpegPath(): string
    {
        $configured = config('services.whisper.ffmpeg_path', 'ffmpeg');

        if ($configured !== 'ffmpeg' && $this->isUsableExecutablePath($configured)) {
            return $configured;
        }

        $bundled = base_path('tools/ffmpeg/ffmpeg.exe');
        if (PHP_OS_FAMILY === 'Windows' && is_file($bundled)) {
            return $bundled;
        }

        foreach (['/usr/bin/ffmpeg', '/usr/local/bin/ffmpeg'] as $candidate) {
            if (is_executable($candidate)) {
                return $candidate;
            }
        }

        $fromPath = trim((string) shell_exec('command -v ffmpeg 2>/dev/null'));
        if ($fromPath !== '' && is_executable($fromPath)) {
            return $fromPath;
        }

        return 'ffmpeg';
    }

    protected function isUsableExecutablePath(string $path): bool
    {
        if (! is_file($path)) {
            return false;
        }

        $normalized = str_replace('\\', '/', $path);

        if (PHP_OS_FAMILY === 'Windows') {
            return ! str_starts_with($normalized, '/');
        }

        if (preg_match('#^[A-Za-z]:/#', $normalized)) {
            return false;
        }

        if (str_ends_with(strtolower($path), '.exe')) {
            return false;
        }

        return is_executable($path);
    }
}
