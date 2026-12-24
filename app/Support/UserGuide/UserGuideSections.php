<?php

namespace App\Support\UserGuide;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Every "##" and "###" section of a panel's user guide, as the feature
 * search shows it: its title, where in the panel it is (the section's
 * "**মেনু:**" line, or its parent section's) and its first steps.
 *
 * Read once per change of the guide files and kept in the cache.
 */
class UserGuideSections
{
    private const int MAX_STEPS = 6;

    private const int MAX_STEP_LENGTH = 240;

    /**
     * @return list<array{file: string, anchor: string, number: ?string, title: string, chapter: string, parent: ?string, menuPath: ?string, steps: list<string>}>
     */
    public static function all(string $panelId = 'admin'): array
    {
        $files = UserGuideFiles::names($panelId);
        $version = md5(implode('|', array_map(
            fn (string $name): string => $name.':'.@filemtime(UserGuideFiles::path($name)),
            $files,
        )));

        return Cache::rememberForever("user-guide-sections:{$version}", function () use ($files): array {
            $sections = [];

            foreach ($files as $name) {
                array_push($sections, ...self::parse($name, (string) @file_get_contents(UserGuideFiles::path($name))));
            }

            return $sections;
        });
    }

    /**
     * @return list<array{file: string, anchor: string, number: ?string, title: string, chapter: string, parent: ?string, menuPath: ?string, steps: list<string>}>
     */
    public static function parse(string $file, string $markdown): array
    {
        $lines = preg_split('/\R/u', $markdown) ?: [];
        $chapter = '';
        $sections = [];
        $current = null;
        $parentIndex = null;
        $inCode = false;

        foreach ($lines as $line) {
            if (str_starts_with(ltrim($line), '```')) {
                $inCode = ! $inCode;

                continue;
            }

            if ($inCode) {
                continue;
            }

            if (preg_match('/^(#{1,4})\s+(.+?)\s*#*$/u', $line, $heading)) {
                $level = strlen($heading[1]);

                if ($level === 1) {
                    $chapter = UserGuideFiles::plain($heading[2]);

                    continue;
                }

                if ($current !== null) {
                    $sections[] = $current;

                    if ($current['level'] === 2) {
                        $parentIndex = array_key_last($sections);
                    }
                }

                if ($level === 2) {
                    $parentIndex = null;
                }

                $parent = $level === 3 && $parentIndex !== null ? $sections[$parentIndex] : null;

                if ($level === 4) {
                    $current = null;

                    continue;
                }

                [$number, $title] = self::withoutNumber(UserGuideFiles::plain($heading[2]));

                $current = [
                    'file' => $file,
                    'anchor' => UserGuideFiles::anchor($heading[2]),
                    'number' => $number,
                    'title' => $title,
                    'chapter' => $chapter,
                    'parent' => $parent === null ? null : trim($parent['number'].' '.$parent['title']),
                    'menuPath' => $level === 3 ? $parent['menuPath'] ?? null : null,
                    'steps' => [],
                    'bullets' => [],
                    'paragraph' => null,
                    'level' => $level,
                ];

                continue;
            }

            if ($current === null) {
                continue;
            }

            self::readLine($current, trim($line));
        }

        if ($current !== null) {
            $sections[] = $current;
        }

        return array_values(array_filter(array_map(self::finish(...), $sections)));
    }

    /**
     * @param  array<string, mixed>  $section
     */
    private static function readLine(array &$section, string $line): void
    {
        if ($line === '' || str_starts_with($line, '|') || str_starts_with($line, '`[') || str_starts_with($line, '---')) {
            return;
        }

        if (preg_match('/^\*\*মেনু:\*\*\s*(.+)$/u', $line, $match)) {
            $section['menuPath'] = UserGuideFiles::plain($match[1]);

            return;
        }

        if (preg_match('/^\*\*(ধাপ\s*[^:*]+):\*\*\s*(.+)$/u', $line, $match)) {
            $section['steps'][] = UserGuideFiles::plain($match[1]).': '.UserGuideFiles::plain($match[2]);

            return;
        }

        if (preg_match('/^(?:[-*]|\d+\.|[০-৯]+\.)\s+(.+)$/u', $line, $match)) {
            $section['bullets'][] = UserGuideFiles::plain($match[1]);

            return;
        }

        if ($section['paragraph'] === null && ! str_starts_with($line, '**মনে রাখুন') && ! str_starts_with($line, '>')) {
            $section['paragraph'] = UserGuideFiles::plain($line);
        }
    }

    /**
     * @param  array<string, mixed>  $section
     * @return array{file: string, anchor: string, number: ?string, title: string, chapter: string, parent: ?string, menuPath: ?string, steps: list<string>}|null
     */
    private static function finish(array $section): ?array
    {
        if ($section['title'] === 'সূচিপত্র') {
            return null;
        }

        $steps = $section['steps'] ?: array_slice($section['bullets'], 0, 4) ?: array_filter([$section['paragraph']]);
        $steps = array_map(fn (string $step): string => Str::limit($step, self::MAX_STEP_LENGTH), array_slice(array_values($steps), 0, self::MAX_STEPS));

        if ($steps === [] && $section['menuPath'] === null && $section['level'] === 3) {
            return null;
        }

        return [
            'file' => $section['file'],
            'anchor' => $section['anchor'],
            'number' => $section['number'],
            'title' => $section['title'],
            'chapter' => $section['chapter'],
            'parent' => $section['parent'],
            'menuPath' => $section['menuPath'],
            'steps' => $steps,
        ];
    }

    /**
     * "১.১৪ মার্কস এন্ট্রি" → ["১.১৪", "মার্কস এন্ট্রি"]; a title without a number keeps it whole.
     *
     * @return array{0: ?string, 1: string}
     */
    private static function withoutNumber(string $heading): array
    {
        if (preg_match('/^(\S*[০-৯0-9]\S*?)\.?\s+(.+)$/u', $heading, $match)) {
            return [$match[1], $match[2]];
        }

        return [null, $heading];
    }
}
