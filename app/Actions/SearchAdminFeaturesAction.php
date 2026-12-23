<?php

namespace App\Actions;

use App\Enums\FeatureSearchEntryKind;
use App\Support\FeatureSearch\FeatureSearchEntry;

/**
 * Finds the admin-panel places that match what the admin typed in the
 * feature search, best first. Bangla, English and Banglish words all work;
 * a word may be the start of a longer one ("মার্কশিট" finds "মার্কশিটের"),
 * and an English word may be off by a letter or two ("atendance").
 *
 * An entry with more of the typed words matched comes first, so "exam mark"
 * puts marks entry above the plain Exams menu. An entry matching fewer than
 * half of the words is left out.
 */
class SearchAdminFeaturesAction
{
    private const int TITLE_EXACT = 10;

    private const int TITLE_PREFIX = 7;

    private const int TITLE_CONTAINS = 5;

    private const int KEYWORD_EXACT = 8;

    private const int KEYWORD_PREFIX = 6;

    private const int KEYWORD_CONTAINS = 4;

    private const int TITLE_FUZZY = 6;

    private const int KEYWORD_FUZZY = 3;

    private const int BREADCRUMB = 3;

    private const int DESCRIPTION = 2;

    /** A menu beats a section inside it when both match as well, so one plain word opens the menu. */
    private const int MENU_BONUS = 6;

    /**
     * @param  list<FeatureSearchEntry>  $entries
     * @return list<FeatureSearchEntry>
     */
    public function handle(string $query, array $entries, int $limit = 15): array
    {
        $normalizedQuery = $this->normalize($query);
        $queryTokens = $this->tokens($normalizedQuery);

        if ($queryTokens === []) {
            return [];
        }

        $needed = (int) ceil(count($queryTokens) / 2);
        $scored = [];

        foreach ($entries as $index => $entry) {
            [$matched, $score] = $this->score($entry, $normalizedQuery, $queryTokens);

            if ($matched >= $needed) {
                $scored[] = ['entry' => $entry, 'matched' => $matched, 'score' => $score, 'index' => $index];
            }
        }

        usort($scored, fn (array $a, array $b): int => [$b['matched'], $b['score'], $a['index']] <=> [$a['matched'], $a['score'], $b['index']]);

        $results = [];
        $seen = [];

        foreach ($scored as $row) {
            if (isset($seen[$row['entry']->url])) {
                continue;
            }

            $seen[$row['entry']->url] = true;
            $results[] = $row['entry'];

            if (count($results) === $limit) {
                break;
            }
        }

        return $results;
    }

    /**
     * How many of the typed words the entry matches, and how well.
     *
     * @param  list<string>  $queryTokens
     * @return array{0: int, 1: int}
     */
    private function score(FeatureSearchEntry $entry, string $normalizedQuery, array $queryTokens): array
    {
        $title = $this->normalize($entry->title);
        $titleTokens = $this->tokens($title);
        $keywordPhrases = array_map($this->normalize(...), $entry->keywords);
        $keywordTokens = array_values(array_unique(array_merge(...array_map($this->tokens(...), $keywordPhrases ?: ['']))));
        $breadcrumbTokens = $this->tokens($this->normalize($entry->breadcrumb));
        $descriptionTokens = $this->tokens($this->normalize((string) $entry->description));

        $matched = 0;
        $score = 0;

        foreach ($queryTokens as $token) {
            $best = max(
                $this->tokenScore($token, $titleTokens, self::TITLE_EXACT, self::TITLE_PREFIX, self::TITLE_CONTAINS),
                $this->tokenScore($token, $keywordTokens, self::KEYWORD_EXACT, self::KEYWORD_PREFIX, self::KEYWORD_CONTAINS),
                $this->tokenScore($token, $breadcrumbTokens, self::BREADCRUMB, self::BREADCRUMB, 0),
                $this->tokenScore($token, $descriptionTokens, self::DESCRIPTION, self::DESCRIPTION, 0),
                $this->fuzzyScore($token, $titleTokens, self::TITLE_FUZZY),
                $this->fuzzyScore($token, $keywordTokens, self::KEYWORD_FUZZY),
            );

            if ($best > 0) {
                $matched++;
                $score += $best;
            }
        }

        if ($matched === 0) {
            return [0, 0];
        }

        if ($title === $normalizedQuery) {
            $score += 15;
        } elseif (str_starts_with($title, $normalizedQuery) && mb_strlen($normalizedQuery) * 2 >= mb_strlen($title)) {
            $score += 8;
        }

        if ($entry->kind === FeatureSearchEntryKind::Menu) {
            $score += self::MENU_BONUS;
        }

        if (in_array($normalizedQuery, $keywordPhrases, true)) {
            $score += 12;
        } elseif (count($queryTokens) > 1) {
            foreach ($keywordPhrases as $phrase) {
                if (str_contains($phrase, $normalizedQuery)) {
                    $score += 6;
                    break;
                }
            }
        }

        return [$matched, $score];
    }

    /**
     * The best match of one typed word against a list of words: the same
     * word, the start of one (or one is the start of the typed word, for a
     * Bangla word with an ending like "-ের"), or found inside one.
     *
     * @param  list<string>  $haystack
     */
    private function tokenScore(string $token, array $haystack, int $exact, int $prefix, int $contains): int
    {
        $best = 0;
        $tokenLength = mb_strlen($token);

        foreach ($haystack as $word) {
            if ($word === $token) {
                return $exact;
            }

            if ($tokenLength >= 2 && str_starts_with($word, $token)) {
                $best = max($best, $prefix);
            } elseif (mb_strlen($word) >= 3 && str_starts_with($token, $word)) {
                $best = max($best, $prefix - 1);
            } elseif ($contains > 0 && $tokenLength >= 3 && str_contains($word, $token)) {
                $best = max($best, $contains);
            }
        }

        return $best;
    }

    /**
     * A typed English word off by a letter (two for a long word) still counts.
     *
     * @param  list<string>  $haystack
     */
    private function fuzzyScore(string $token, array $haystack, int $points): int
    {
        $length = strlen($token);

        if ($length < 4 || preg_match('/[^a-z]/', $token)) {
            return 0;
        }

        $allowed = $length >= 7 ? 2 : 1;

        foreach ($haystack as $word) {
            if (abs(strlen($word) - $length) <= $allowed && ! preg_match('/[^a-z]/', $word) && levenshtein($token, $word) <= $allowed) {
                return $points;
            }
        }

        return 0;
    }

    private function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{M}\p{N}+\x{200C}\x{200D}]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * The words of a normalized text, an English plural cut to its singular
     * ("marks" and "mark" are one word).
     *
     * @return list<string>
     */
    private function tokens(string $normalized): array
    {
        if ($normalized === '') {
            return [];
        }

        return array_map(
            fn (string $word): string => strlen($word) > 3 && preg_match('/^[a-z]+s$/', $word) && ! str_ends_with($word, 'ss') ? substr($word, 0, -1) : $word,
            explode(' ', $normalized),
        );
    }
}
