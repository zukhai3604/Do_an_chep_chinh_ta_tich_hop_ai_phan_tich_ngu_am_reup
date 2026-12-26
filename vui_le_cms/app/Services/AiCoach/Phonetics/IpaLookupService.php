<?php

namespace App\Services\AiCoach\Phonetics;

class IpaLookupService
{
    public const LABEL_ANH_ANH = 'Anh-Anh';

    public const LABEL_ANH_MY = 'Anh-Mỹ';

    public const LABEL_ANH_MY_ALT = 'Anh-Mỹ (khác)';

    public const LABEL_ANH_ANH_ALT = 'Anh-Anh (khác)';

    private static ?array $gbDictionary = null;

    private static ?array $usDictionary = null;

    public function lookup(string $word): array
    {
        $this->ensureLoaded();

        $normalized = $this->normalizeWord($word);
        $displayWord = trim($word);
        if ($displayWord === '') {
            $displayWord = $normalized;
        }

        return [
            'word' => $displayWord,
            'ipa_us' => $normalized !== '' ? (self::$usDictionary[$normalized] ?? null) : null,
            'ipa_gb' => $normalized !== '' ? (self::$gbDictionary[$normalized] ?? null) : null,
        ];
    }

    public function formatDisplay(?string $ipaGb, ?string $ipaUs): string
    {
        $lines = [];
        if ($ipaGb !== null && $ipaGb !== '') {
            foreach ($this->splitIpaVariants($ipaGb) as $index => $variant) {
                $lines[] = ($index === 0 ? self::LABEL_ANH_ANH . ': ' : self::LABEL_ANH_ANH_ALT . ': ') . $variant;
            }
        }
        if ($ipaUs !== null && $ipaUs !== '') {
            foreach ($this->splitIpaVariants($ipaUs) as $index => $variant) {
                $lines[] = ($index === 0 ? self::LABEL_ANH_MY . ': ' : self::LABEL_ANH_MY_ALT . ': ') . $variant;
            }
        }

        return $this->normalizeUserFacingLabels(implode("\n", $lines));
    }

    public function formatDisplayForLearner(?string $ipaGb, ?string $ipaUs): string
    {
        $preferGb = $this->prefersGb();
        $gb = trim((string) ($ipaGb ?? ''));
        $us = trim((string) ($ipaUs ?? ''));

        if ($preferGb && $gb !== '') {
            $lines = [];
            foreach ($this->splitIpaVariants($gb) as $index => $variant) {
                $lines[] = ($index === 0 ? self::LABEL_ANH_ANH . ': ' : self::LABEL_ANH_ANH_ALT . ': ') . $variant;
            }

            return $this->normalizeUserFacingLabels(implode("\n", $lines));
        }

        if (! $preferGb && $us !== '') {
            $lines = [];
            foreach ($this->splitIpaVariants($us) as $index => $variant) {
                $lines[] = ($index === 0 ? self::LABEL_ANH_MY . ': ' : self::LABEL_ANH_MY_ALT . ': ') . $variant;
            }

            return $this->normalizeUserFacingLabels(implode("\n", $lines));
        }

        return $this->formatDisplay($ipaGb, $ipaUs);
    }

    public function prefersGb(): bool
    {
        return (bool) config('ai_coach.ipa.prefer_gb', true);
    }

    public function pickReferenceRaw(?string $ipaGb, ?string $ipaUs): string
    {
        $gb = trim((string) ($ipaGb ?? ''));
        $us = trim((string) ($ipaUs ?? ''));

        if ($this->prefersGb()) {
            return $gb !== '' ? $gb : $us;
        }

        return $us !== '' ? $us : $gb;
    }

    public function primarySlug(?string $ipaGb, ?string $ipaUs): string
    {
        $raw = $this->pickReferenceRaw($ipaGb, $ipaUs);
        if ($raw === '') {
            return '';
        }

        $first = trim(explode(',', trim(trim($raw), '/'))[0]);

        return $this->formatIpaSlashes($first);
    }

    public function collapseIpaVariantsInText(string $text, ?string $ipaGb, ?string $ipaUs): string
    {
        $primary = $this->primarySlug($ipaGb, $ipaUs);
        if ($primary === '') {
            return trim($text);
        }

        $text = trim(preg_replace('/\/[^\/\s]{2,}\/(?:\s*,\s*\/[^\/\s]{2,}\/)*/u', $primary, $text) ?? $text);

        return trim(preg_replace('/\s{2,}/u', ' ', $text) ?? $text);
    }

    public function normalizeUserFacingLabels(string $text): string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }

        $replacements = [
            '/\bBritish English\s*:/iu' => self::LABEL_ANH_ANH . ':',
            '/\bAmerican English\s*:/iu' => self::LABEL_ANH_MY . ':',
            '/\bUK English\s*:/iu' => self::LABEL_ANH_ANH . ':',
            '/\bUS English\s*:/iu' => self::LABEL_ANH_MY . ':',
            '/^GB\s*:/imu' => self::LABEL_ANH_ANH . ':',
            '/^US\s*:/imu' => self::LABEL_ANH_MY . ':',
            '/\(GB\)/iu' => '(' . self::LABEL_ANH_ANH . ')',
            '/\(US\)/iu' => '(' . self::LABEL_ANH_MY . ')',
            '/Phiên âm mong đợi \(GB\)/iu' => 'Phiên âm mong đợi (' . self::LABEL_ANH_ANH . ')',
            '/Phiên âm mong đợi \(US\)/iu' => 'Phiên âm mong đợi (' . self::LABEL_ANH_MY . ')',
        ];

        foreach ($replacements as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return trim($text);
    }

    public function stripIpaFromText(string $text): string
    {
        $text = $this->normalizeUserFacingLabels($text);
        if ($text === '') {
            return '';
        }

        $lines = preg_split('/\R/u', $text) ?: [];
        $kept = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (preg_match('/^(?:British English|American English|UK English|US English|GB|US|' . preg_quote(self::LABEL_ANH_ANH, '/') . '|' . preg_quote(self::LABEL_ANH_MY, '/') . '(?:\s*\(khác\))?)\s*:/iu', $line)) {
                continue;
            }
            if (preg_match('/^\/[^\/]*[ˈˌəɒɜæʌθðʃʒŋɔɪʊː][^\/]*\/\s*$/u', $line)) {
                continue;
            }
            $kept[] = $line;
        }

        return trim(implode(' ', $kept));
    }

    private function splitIpaVariants(string $ipa): array
    {
        $ipa = trim($ipa);
        if ($ipa === '') {
            return [];
        }

        $inner = trim($ipa, '/');
        if (! str_contains($inner, ',')) {
            return [$this->formatIpaSlashes($ipa)];
        }

        $variants = [];
        foreach (array_map('trim', explode(',', $inner)) as $part) {
            if ($part !== '') {
                $variants[] = $this->formatIpaSlashes($part);
            }
        }

        return $variants !== [] ? $variants : [$this->formatIpaSlashes($ipa)];
    }

    private function ensureLoaded(): void
    {
        if (self::$gbDictionary !== null && self::$usDictionary !== null) {
            return;
        }

        self::$gbDictionary = $this->loadDictionary('en_UK.json');
        self::$usDictionary = $this->loadDictionary('en_US.json');
    }

    private function loadDictionary(string $filename): array
    {
        $path = resource_path('data/ipa/' . $filename);
        if (! is_readable($path)) {
            return [];
        }

        $raw = file_get_contents($path);
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return [];
        }

        $normalized = [];
        foreach ($decoded as $word => $ipa) {
            if (! is_string($word) || ! is_string($ipa)) {
                continue;
            }
            $key = $this->normalizeWord($word);
            if ($key !== '') {
                $normalized[$key] = $this->formatIpaSlashes($ipa);
            }
        }

        return $normalized;
    }

    public function normalizeWord(string $word): string
    {
        $word = mb_strtolower(trim($word));
        $word = preg_replace("/^[''']+|[''']+$/u", '', $word) ?? $word;
        $word = preg_replace('/[^a-z\'-]/u', '', $word) ?? $word;

        return trim($word, "'-");
    }

    public function formatIpaSlashes(string $ipa): string
    {
        $ipa = trim($ipa);
        if ($ipa === '') {
            return '';
        }
        if (! str_starts_with($ipa, '/')) {
            $ipa = '/' . $ipa;
        }
        if (! str_ends_with($ipa, '/')) {
            $ipa .= '/';
        }

        return $ipa;
    }

    public static function resetCache(): void
    {
        self::$gbDictionary = null;
        self::$usDictionary = null;
    }
}
