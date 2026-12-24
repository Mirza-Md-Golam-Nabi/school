<?php

namespace App\Support\UserGuide;

use Illuminate\Support\Str;

/**
 * The admin-facing user-guide markdown files under docs/documentation/user-guide,
 * named by their path without ".md" (e.g. "features/07-document-management"),
 * and the GitHub-style heading anchors the guide's own links use.
 */
class UserGuideFiles
{
    public static function root(): string
    {
        return base_path('docs/documentation/user-guide');
    }

    /**
     * Every file an admin may read in the panel, in reading order.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        $features = array_map(
            fn (string $path): string => 'features/'.basename($path, '.md'),
            glob(self::root().'/features/*.md') ?: [],
        );

        sort($features);

        return ['00-getting-started', 'panels/admin-panel', ...$features];
    }

    public static function exists(string $name): bool
    {
        return in_array($name, self::names(), true);
    }

    public static function path(string $name): string
    {
        return self::root().'/'.$name.'.md';
    }

    /**
     * The anchor GitHub gives a heading: lower case, punctuation other than
     * "-" and "_" dropped, spaces turned into "-".
     */
    public static function anchor(string $heading): string
    {
        $text = self::plain($heading);
        $text = mb_strtolower($text);
        $text = preg_replace('/[^\p{L}\p{M}\p{N}\p{Pc}\x{200C}\x{200D} -]/u', '', $text) ?? $text;

        return str_replace(' ', '-', trim($text));
    }

    /**
     * Markdown inline formatting stripped to plain text.
     */
    public static function plain(string $markdown): string
    {
        $text = preg_replace('/!?\[([^\]]*)\]\([^)]*\)/u', '$1', $markdown) ?? $markdown;
        $text = str_replace(['**', '`', '__'], '', $text);
        $text = preg_replace('/(?<![\p{L}\p{N}])\*([^*]+)\*(?![\p{L}\p{N}])/u', '$1', $text) ?? $text;

        return Str::squish($text);
    }
}
