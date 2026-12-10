<?php

namespace App\Support;

use Illuminate\Support\Str;

class CatalogSearch
{
    /**
     * Return a relevance score for text containing every query word, allowing
     * small spelling differences. A null score means the text is not relevant.
     *
     * @param  array<int, string|null>  $fields
     */
    public static function score(string $query, array $fields): ?int
    {
        $normalizedQuery = self::normalize($query);

        if ($normalizedQuery === '') {
            return null;
        }

        $normalizedText = self::normalize(implode(' ', array_filter($fields)));

        if ($normalizedText === '') {
            return null;
        }

        if (str_contains($normalizedText, $normalizedQuery)) {
            return 1000;
        }

        $queryWords = explode(' ', $normalizedQuery);
        $textWords = array_values(array_unique(explode(' ', $normalizedText)));
        $score = 0;

        foreach ($queryWords as $queryWord) {
            $bestWordScore = 0;

            foreach ($textWords as $textWord) {
                $bestWordScore = max($bestWordScore, self::wordScore($queryWord, $textWord));
            }

            if ($bestWordScore === 0) {
                return null;
            }

            $score += $bestWordScore;
        }

        return $score;
    }

    private static function normalize(string $value): string
    {
        $value = Str::ascii(mb_strtolower($value, 'UTF-8'));

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $value) ?? '');
    }

    private static function wordScore(string $queryWord, string $textWord): int
    {
        if ($queryWord === $textWord) {
            return 40;
        }

        $queryLength = strlen($queryWord);
        $textLength = strlen($textWord);

        if (min($queryLength, $textLength) >= 3
            && (str_starts_with($queryWord, $textWord) || str_starts_with($textWord, $queryWord))) {
            return max(20, 30 - abs($queryLength - $textLength));
        }

        $longestLength = max($queryLength, $textLength);
        if ($longestLength < 3) {
            return 0;
        }

        $distance = levenshtein($queryWord, $textWord);
        $maxDistance = max(1, min(3, intdiv($longestLength, 4)));

        return $distance <= $maxDistance ? 16 - ($distance * 2) : 0;
    }
}
