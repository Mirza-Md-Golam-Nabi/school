<?php

namespace App\Filament\Pages;

use App\Support\UserGuide\UserGuideFiles;
use App\Support\UserGuide\UserGuideRenderer;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/**
 * The admin user guide (docs/documentation/user-guide) read inside the panel.
 * Not in the sidebar: the feature search's "পুরো নির্দেশিকা" links open it
 * at the right section. Anyone signed in to the admin panel may read it. The
 * teacher panel's page extends this one with the teacher guide.
 */
class UserGuide extends Page
{
    protected string $view = 'filament.pages.user-guide';

    protected static ?string $slug = 'user-guide';

    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public string $file = '';

    public function mount(): void
    {
        if ($this->file === '') {
            $this->file = static::defaultFile();
        }

        abort_unless(UserGuideFiles::exists($this->file, static::guidePanel()), 404);
    }

    /**
     * Whose guide files this page shows (see UserGuideFiles::names()).
     */
    public static function guidePanel(): string
    {
        return 'admin';
    }

    public static function defaultFile(): string
    {
        return 'panels/admin-panel';
    }

    public function getTitle(): string|Htmlable
    {
        return 'ব্যবহার নির্দেশিকা';
    }

    /**
     * The panel URL of one guide file, optionally at a heading's anchor. A
     * caller building many links can pass the page's own URL once.
     */
    public static function urlFor(string $file, ?string $anchor = null, ?string $pageUrl = null): string
    {
        return ($pageUrl ?? static::getUrl()).'?'.http_build_query(['file' => $file]).($anchor !== null ? '#'.$anchor : '');
    }

    public function contentHtml(): string
    {
        return app(UserGuideRenderer::class)->render($this->file, fn (string $name): string => static::urlFor($name), static::guidePanel());
    }

    /**
     * The guide's files with their chapter titles, for the side list.
     *
     * @return array<string, string>
     */
    public function chapters(): array
    {
        $chapters = [];

        foreach (UserGuideFiles::names(static::guidePanel()) as $name) {
            $firstLine = strtok((string) @file_get_contents(UserGuideFiles::path($name)), "\n");
            $chapters[$name] = UserGuideFiles::plain(ltrim((string) $firstLine, '# '));
        }

        return $chapters;
    }
}
