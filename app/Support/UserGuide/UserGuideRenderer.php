<?php

namespace App\Support\UserGuide;

use Closure;
use Illuminate\Support\Str;

/**
 * One user-guide file as HTML for the admin panel's guide page: headings get
 * the same anchors as on GitHub, so the guide's own "#..." links and the
 * feature search's links land on them, and links to another guide file open
 * that file in the panel.
 */
class UserGuideRenderer
{
    /**
     * @param  Closure(string $name): string  $urlForFile  The panel URL of a guide file.
     */
    public function render(string $name, Closure $urlForFile, string $panelId = 'admin'): string
    {
        $markdown = (string) @file_get_contents(UserGuideFiles::path($name));

        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        $html = $this->addHeadingAnchors($html);

        return $this->rewriteLinks($html, $name, $urlForFile, $panelId);
    }

    private function addHeadingAnchors(string $html): string
    {
        $used = [];

        return preg_replace_callback('/<h([1-4])>(.*?)<\/h\1>/su', function (array $match) use (&$used): string {
            $anchor = UserGuideFiles::anchor(html_entity_decode(strip_tags($match[2]), ENT_QUOTES | ENT_HTML5));
            $count = $used[$anchor] ?? 0;
            $used[$anchor] = $count + 1;
            $id = $count === 0 ? $anchor : "{$anchor}-{$count}";

            return '<h'.$match[1].' id="'.e($id).'">'.$match[2].'</h'.$match[1].'>';
        }, $html) ?? $html;
    }

    /**
     * A link to a guide file the panel does not show (the teacher guide's
     * links to admin chapters) loses its address and reads as plain text.
     *
     * @param  Closure(string $name): string  $urlForFile
     */
    private function rewriteLinks(string $html, string $name, Closure $urlForFile, string $panelId): string
    {
        $directory = str_contains($name, '/') ? dirname($name) : '';

        return preg_replace_callback('/href="([^"]+)"/u', function (array $match) use ($directory, $urlForFile, $panelId): string {
            $href = html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5);

            if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $href) || str_starts_with($href, '#')) {
                return $match[0];
            }

            [$path, $fragment] = array_pad(explode('#', $href, 2), 2, null);

            if (! str_ends_with((string) $path, '.md')) {
                return $match[0];
            }

            $target = $this->resolve($directory, substr((string) $path, 0, -3));

            if (! UserGuideFiles::exists($target, $panelId)) {
                return 'data-guide-elsewhere';
            }

            $url = $urlForFile($target).($fragment !== null ? '#'.$fragment : '');

            return 'href="'.e($url).'"';
        }, $html) ?? $html;
    }

    /**
     * "panels" + "../features/07-document-management" → "features/07-document-management".
     */
    private function resolve(string $directory, string $relative): string
    {
        $parts = $directory === '' ? [] : explode('/', $directory);

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '..') {
                array_pop($parts);
            } elseif ($segment !== '.' && $segment !== '') {
                $parts[] = $segment;
            }
        }

        return implode('/', $parts);
    }
}
