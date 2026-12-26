<?php

namespace App\Console\Commands;

use App\Services\AiCoach\Phonetics\IpaLookupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class BuildIpaDictionaryCommand extends Command
{
    protected $signature = 'ipa:build
                            {--download : Tải en_UK.txt / en_US.txt từ ipa-dict GitHub}';

    protected $description = 'Build en_UK.json và en_US.json từ resources/data/ipa/source/';

    private const SOURCE_BASE_URL = 'https://raw.githubusercontent.com/open-dict-data/ipa-dict/master/data';

    private const LOCALES = [
        'en_UK' => 'en_UK',
        'en_US' => 'en_US',
    ];

    public function handle(IpaLookupService $ipaLookup): int
    {
        $outputDir = resource_path('data/ipa');
        $sourceDir = $outputDir . '/source';

        if (! is_dir($sourceDir) && ! @mkdir($sourceDir, 0775, true) && ! is_dir($sourceDir)) {
            $this->error("Cannot create directory: {$sourceDir}");

            return self::FAILURE;
        }

        foreach (self::LOCALES as $locale => $filename) {
            $sourcePath = $sourceDir . '/' . $filename . '.txt';

            if ($this->option('download')) {
                if (! $this->downloadSource($filename, $sourcePath)) {
                    return self::FAILURE;
                }
            }

            if (! is_readable($sourcePath)) {
                $this->error("Missing source file: {$sourcePath}");
                $this->line('Place en_UK.txt and en_US.txt in resources/data/ipa/source/,');
                $this->line('or run: php artisan ipa:build --download');

                return self::FAILURE;
            }

            $entries = $this->parseSourceFile($sourcePath, $ipaLookup);
            if ($entries === []) {
                $this->error("No entries parsed from {$sourcePath}");

                return self::FAILURE;
            }

            $jsonPath = $outputDir . '/' . $locale . '.json';
            $encoded = json_encode($entries, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            if ($encoded === false) {
                $this->error("Failed to encode JSON for {$locale}");

                return self::FAILURE;
            }

            file_put_contents($jsonPath, $encoded . PHP_EOL);
            $this->info(sprintf('%s: %d entries → %s', $locale, count($entries), $jsonPath));
        }

        IpaLookupService::resetCache();
        $this->info('Done.');

        return self::SUCCESS;
    }

    private function downloadSource(string $filename, string $targetPath): bool
    {
        $url = self::SOURCE_BASE_URL . '/' . $filename . '.txt';
        $this->line("Downloading {$url} ...");

        try {
            $response = Http::timeout(120)->get($url);
            if (! $response->successful()) {
                $this->error("Download failed (HTTP {$response->status()}): {$url}");

                return false;
            }
            file_put_contents($targetPath, $response->body());
            $this->line("Saved: {$targetPath}");

            return true;
        } catch (\Throwable $e) {
            $this->error('Download error: ' . $e->getMessage());

            return false;
        }
    }

    private function parseSourceFile(string $path, IpaLookupService $ipaLookup): array
    {
        $entries = [];
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return [];
        }

        while (($line = fgets($handle)) !== false) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (! preg_match('/^(\S+)\s+(\S.+)$/u', $line, $matches)) {
                continue;
            }

            $word = $ipaLookup->normalizeWord($matches[1]);
            $ipa = $ipaLookup->formatIpaSlashes(trim($matches[2]));
            if ($word === '' || $ipa === '') {
                continue;
            }

            if (! isset($entries[$word])) {
                $entries[$word] = $ipa;
            }
        }

        fclose($handle);
        ksort($entries);

        return $entries;
    }
}
