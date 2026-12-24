<?php

namespace App\Actions;

use App\Enums\FeatureSearchEntryKind;
use App\Support\FeatureSearch\FeatureSearchEntry;
use App\Support\FeatureSearch\FeatureSearchSynonyms;

/**
 * Finds the admin-panel places that match what the admin typed in the
 * feature search, best first. Bangla, English and Banglish words all work;
 * a word may be the start of a longer one ("মার্কশিট" finds "মার্কশিটের"),
 * an English word may be off by a letter or two ("atendance"), a word also
 * finds its synonyms in the other language, and question words like
 * "কিভাবে" are left out ({@see FeatureSearchSynonyms}).
 *
 * An entry with more of the typed words matched comes first, so "exam mark"
 * puts marks entry above the plain Exams menu. An entry matching fewer than
 * half of the words is left out.
 *
 * The entries' words are read once by {@see index()}; a caller that searches
 * the same entries again (every keystroke) can keep that index.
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

    /** A word found through a synonym ("exam" for "পরীক্ষা") counts a little less than the word typed. */
    private const int SYNONYM_PENALTY = 1;

    /**
     * @param  list<FeatureSearchEntry>  $entries
     * @return list<FeatureSearchEntry>
     */
    public function handle(string $query, array $entries, int $limit = 15): array
    {
        return $this->search($query, $this->index($entries), $limit);
    }

    /**
     * Each entry with its words, ready to search.
     *
     * @param  list<FeatureSearchEntry>  $entries
     * @return list<array{entry: FeatureSearchEntry, title: string, titleWords: array<string, int>, keywordPhrases: list<string>, keywordWords: array<string, int>, breadcrumbWords: array<string, int>, descriptionWords: array<string, int>}>
     */
    public function index(array $entries): array
    {
        return array_map(function (FeatureSearchEntry $entry): array {
            $title = $this->normalize($entry->title);
            $keywordPhrases = array_values(array_filter(array_map($this->normalize(...), $entry->keywords)));

            return [
                'entry' => $entry,
                'title' => $title,
                'titleWords' => $this->words($this->tokens($title)),
                'keywordPhrases' => $keywordPhrases,
                'keywordWords' => $this->words(array_merge([], ...array_map($this->tokens(...), $keywordPhrases))),
                'breadcrumbWords' => $this->words($this->tokens($this->normalize($entry->breadcrumb))),
                'descriptionWords' => $this->words($this->tokens($this->normalize((string) $entry->description))),
            ];
        }, array_values($entries));
    }

    /**
     * @param  list<array{entry: FeatureSearchEntry, title: string, titleWords: array<string, int>, keywordPhrases: list<string>, keywordWords: array<string, int>, breadcrumbWords: array<string, int>, descriptionWords: array<string, int>}>  $index
     * @return list<FeatureSearchEntry>
     */
    public function search(string $query, array $index, int $limit = 15): array
    {
        $normalizedQuery = $this->normalize($query);
        $queryTokens = $this->tokens($normalizedQuery);
        $meaningful = array_values(array_diff($queryTokens, FeatureSearchSynonyms::stopWords()));

        if ($meaningful !== [] && $meaningful !== $queryTokens) {
            $queryTokens = $meaningful;
            $normalizedQuery = implode(' ', $meaningful);
        }

        if ($queryTokens === []) {
            return [];
        }

        $alternatives = array_map(
            fn (string $token): array => array_map(
                fn (string $word): array => [$word, mb_strlen($word), (bool) preg_match('/^[a-z]+$/', $word)],
                FeatureSearchSynonyms::expand($token),
            ),
            $queryTokens,
        );

        $needed = (int) ceil(count($queryTokens) / 2);
        $scored = [];

        foreach ($index as $position => $row) {
            [$matched, $score] = $this->score($row, $normalizedQuery, $alternatives);

            if ($matched >= $needed) {
                $scored[] = ['entry' => $row['entry'], 'matched' => $matched, 'score' => $score, 'position' => $position];
            }
        }

        usort($scored, fn (array $a, array $b): int => [$b['matched'], $b['score'], $a['position']] <=> [$a['matched'], $a['score'], $b['position']]);

        $results = [];
        $seen = [];

        foreach ($scored as $row) {
            if (isset($seen[$row['entry']->id])) {
                continue;
            }

            $seen[$row['entry']->id] = true;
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
     * @param  array{entry: FeatureSearchEntry, title: string, titleWords: array<string, int>, keywordPhrases: list<string>, keywordWords: array<string, int>, breadcrumbWords: array<string, int>, descriptionWords: array<string, int>}  $row
     * @param  list<list<array{0: string, 1: int, 2: bool}>>  $alternatives  Each typed word with its synonyms (word, length, is plain English).
     * @return array{0: int, 1: int}
     */
    private function score(array $row, string $normalizedQuery, array $alternatives): array
    {
        $matched = 0;
        $score = 0;

        foreach ($alternatives as $words) {
            $best = 0;

            foreach ($words as $position => [$word, $length, $isEnglish]) {
                $wordScore = max(
                    $this->wordScore($word, $length, $row['titleWords'], self::TITLE_EXACT, self::TITLE_PREFIX, self::TITLE_CONTAINS),
                    $this->wordScore($word, $length, $row['keywordWords'], self::KEYWORD_EXACT, self::KEYWORD_PREFIX, self::KEYWORD_CONTAINS),
                    $this->wordScore($word, $length, $row['breadcrumbWords'], self::BREADCRUMB, self::BREADCRUMB, 0),
                    $this->wordScore($word, $length, $row['descriptionWords'], self::DESCRIPTION, self::DESCRIPTION, 0),
                );

                if ($position === 0 && $isEnglish && $wordScore < self::TITLE_FUZZY) {
                    $wordScore = max(
                        $wordScore,
                        $this->fuzzyScore($word, $row['titleWords'], self::TITLE_FUZZY),
                        $this->fuzzyScore($word, $row['keywordWords'], self::KEYWORD_FUZZY),
                    );
                }

                $best = max($best, $position === 0 ? $wordScore : $wordScore - self::SYNONYM_PENALTY);
            }

            if ($best > 0) {
                $matched++;
                $score += $best;
            }
        }

        if ($matched === 0) {
            return [0, 0];
        }

        $title = $row['title'];

        if ($title === $normalizedQuery) {
            $score += 15;
        } elseif (str_starts_with($title, $normalizedQuery) && mb_strlen($normalizedQuery) * 2 >= mb_strlen($title)) {
            $score += 8;
        }

        if ($row['entry']->kind === FeatureSearchEntryKind::Menu && count($alternatives) === 1) {
            $score += self::MENU_BONUS;
        }

        if (in_array($normalizedQuery, $row['keywordPhrases'], true)) {
            $score += 12;
        } elseif (count($alternatives) > 1) {
            foreach ($row['keywordPhrases'] as $phrase) {
                if (str_contains($phrase, $normalizedQuery)) {
                    $score += 6;
                    break;
                }
            }
        }

        return [$matched, $score];
    }

    /**
     * The best match of one typed word against a set of words: the same word,
     * the start of one (or one is the start of the typed word, for a Bangla
     * word with an ending like "-ের"), or found inside one.
     *
     * @param  array<string, int>  $haystack  Word => its length.
     */
    private function wordScore(string $word, int $length, array $haystack, int $exact, int $prefix, int $contains): int
    {
        if (isset($haystack[$word])) {
            return $exact;
        }

        $best = 0;

        foreach ($haystack as $candidate => $candidateLength) {
            $candidate = (string) $candidate;

            if ($length >= 2 && str_starts_with($candidate, $word)) {
                return $prefix;
            }

            if ($candidateLength >= 3 && str_starts_with($word, $candidate)) {
                $best = max($best, $prefix - 1);
            } elseif ($contains > 0 && $length >= 3 && str_contains($candidate, $word)) {
                $best = max($best, $contains);
            }
        }

        return $best;
    }

    /**
     * A typed English word off by a letter (two for a long word) still counts.
     *
     * @param  array<string, int>  $haystack  Word => its length.
     */
    private function fuzzyScore(string $word, array $haystack, int $points): int
    {
        $length = strlen($word);

        if ($length < 4) {
            return 0;
        }

        $allowed = $length >= 7 ? 2 : 1;

        foreach ($haystack as $candidate => $candidateLength) {
            $candidate = (string) $candidate;

            if (abs($candidateLength - $length) <= $allowed && strlen($candidate) === $candidateLength && levenshtein($word, $candidate) <= $allowed) {
                return $points;
            }
        }

        return 0;
    }

    /**
     * @param  list<string>  $tokens
     * @return array<string, int> Word => its length in letters.
     */
    private function words(array $tokens): array
    {
        $words = [];

        foreach ($tokens as $token) {
            $words[$token] = mb_strlen($token);
        }

        return $words;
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
