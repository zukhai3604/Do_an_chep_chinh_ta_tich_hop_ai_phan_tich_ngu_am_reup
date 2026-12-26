<?php

namespace App\Support\Cloze;

final class ClozeLevel
{
    public const EASY = 'easy';

    public const HARD = 'hard';

    /** @return list<string> */
    public static function all(): array
    {
        return [self::EASY, self::HARD];
    }

    public static function normalize(?string $level): string
    {
        $level = strtolower(trim((string) $level));

        if ($level === 'hint') {
            return self::EASY;
        }

        if (in_array($level, self::all(), true)) {
            return $level;
        }

        return self::EASY;
    }

    public static function isEasy(?string $level): bool
    {
        return self::normalize($level) === self::EASY;
    }

    public static function label(?string $level): string
    {
        return self::isEasy($level) ? 'Dễ' : 'Khó';
    }

    public static function validationRule(): string
    {
        return 'in:' . implode(',', self::all());
    }

    /** @return array{easy: list<int>, hard: list<int>} */
    public static function normalizeBlankMap(array $map): array
    {
        $easy = $map[self::EASY] ?? $map['hint'] ?? [];
        $hard = $map[self::HARD] ?? [];

        return [
            self::EASY => array_values(array_unique(array_map('intval', (array) $easy))),
            self::HARD => array_values(array_unique(array_map('intval', (array) $hard))),
        ];
    }

    /** @return list<int> */
    public static function blankIndexesForLevel(array $map, ?string $level): array
    {
        $normalized = self::normalizeBlankMap($map);

        return $normalized[self::normalize($level)] ?? [];
    }

    /** @return array{easy: list<int>, hard: list<int>} */
    public static function emptyBlankMap(): array
    {
        return [self::EASY => [], self::HARD => []];
    }

    /** @return array<string, string> */
    public static function normalizeMaskedTextMap(array $map): array
    {
        $easy = (string) ($map[self::EASY] ?? $map['hint'] ?? '');
        $hard = (string) ($map[self::HARD] ?? '');

        return [
            self::EASY => $easy,
            self::HARD => $hard,
        ];
    }
}
