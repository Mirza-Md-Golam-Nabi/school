<?php

namespace App\Support\FeatureSearch;

use App\Enums\FeatureSearchEntryKind;
use App\Filament\Pages\UserGuide;
use App\Models\User;
use App\Support\UserGuide\UserGuideSections;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Resources\Resource;
use Illuminate\Support\Facades\Cache;
use UnitEnum;

/**
 * Everything in the admin panel the signed-in user may open, as feature-search
 * entries: every sidebar menu, read from the panel itself so a new menu is
 * found without any change here, with its other names from
 * {@see AdminFeatureKeywords}; then the sections, tabs and buttons inside
 * those pages from {@see AdminFeaturePlaces}; then every user-guide section
 * ({@see UserGuideSections}) with its steps. A menu the user may not open is
 * left out, and so is every place inside it and every guide section about it.
 */
class AdminFeatureSearchCatalog
{
    /**
     * The query parameter that tells a page which section, tab or button to
     * scroll to and highlight.
     */
    public const string TARGET_PARAMETER = 'fs-target';

    /**
     * @return list<FeatureSearchEntry>
     */
    public function entries(): array
    {
        $panel = Filament::getPanel('admin');
        $menus = $this->menuEntries($panel);

        return [...$menus, ...$this->placeEntries($menus), ...$this->howToEntries($panel, $menus)];
    }

    /**
     * @param  list<FeatureSearchEntry>  $menus
     * @return list<FeatureSearchEntry>
     */
    private function howToEntries(Panel $panel, array $menus): array
    {
        $menusById = collect($menus)->keyBy('id');
        $labels = $this->menuLabels($panel);
        $labelPattern = '/(?<![\p{L}\p{N}])(?:'
            .implode('|', array_map(fn (string $label): string => preg_quote($label, '/'), array_keys($labels)))
            .')(?![\p{L}\p{N}])/u';
        $guideBaseUrl = UserGuide::getUrl();
        $extras = AdminFeatureHowTos::extras();
        $entries = [];

        foreach (UserGuideSections::all() as $section) {
            $extra = $extras[$section['file'].'|'.$section['number']] ?? [];
            $menuClass = $extra['menu'] ?? $this->menuNamedIn((string) $section['menuPath'], $labels, $labelPattern);
            $menu = $menuClass !== null ? $menusById->get('menu:'.$menuClass) : null;

            if ($menuClass !== null && $menu === null) {
                continue;
            }

            $guideUrl = UserGuide::urlFor($section['file'], $section['anchor'], $guideBaseUrl);
            $place = $section['parent'] ?? trim($section['number'].' '.$section['title']);

            $entries[] = new FeatureSearchEntry(
                id: "how-to:{$section['file']}#{$section['anchor']}",
                kind: FeatureSearchEntryKind::HowTo,
                title: $section['parent'] === null ? $section['title'] : "{$section['title']} ({$this->shortTitle($section['parent'])})",
                breadcrumb: "নির্দেশিকা › {$this->shortTitle($section['chapter'])} › {$place}",
                url: $menu->url ?? $guideUrl,
                keywords: array_values(array_filter([
                    ...$extra['keywords'] ?? [],
                    $section['parent'],
                    $section['chapter'],
                    $section['menuPath'],
                ])),
                steps: $section['steps'],
                menuPath: $section['menuPath'],
                guideUrl: $guideUrl,
            );
        }

        return $entries;
    }

    /**
     * Every sidebar menu's label (whether or not the user may open it), longest first.
     *
     * @return array<string, class-string>
     */
    private function menuLabels(Panel $panel): array
    {
        $labels = [];

        foreach ([...$panel->getResources(), ...$panel->getPages()] as $class) {
            if ($class::shouldRegisterNavigation()) {
                $labels[(string) $class::getNavigationLabel()] = $class;
            }
        }

        uksort($labels, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return $labels;
    }

    /**
     * The sidebar menu a guide section's "মেনু:" line names, if any: the
     * longest menu label found in it as a whole word.
     *
     * @param  array<string, class-string>  $labels
     * @param  string  $pattern  A regex matching any of the labels as a whole word.
     * @return class-string|null
     */
    private function menuNamedIn(string $menuPath, array $labels, string $pattern): ?string
    {
        if ($menuPath === '' || ! preg_match_all($pattern, $menuPath, $matches)) {
            return null;
        }

        $longest = collect($matches[0])->sortByDesc(fn (string $label): int => mb_strlen($label))->first();

        return $labels[$longest] ?? null;
    }

    /**
     * "৭. Document Management - ডকুমেন্ট ও PDF" → "৭. Document Management".
     */
    private function shortTitle(string $title): string
    {
        return trim(explode(' - ', $title, 2)[0]);
    }

    /**
     * @param  list<FeatureSearchEntry>  $menus
     * @return list<FeatureSearchEntry>
     */
    private function placeEntries(array $menus): array
    {
        $menusById = collect($menus)->keyBy('id');
        $entries = [];

        foreach (AdminFeaturePlaces::all() as $place) {
            $menu = $menusById->get('menu:'.$place['page']);

            if ($menu === null) {
                continue;
            }

            $entries[] = new FeatureSearchEntry(
                id: "place:{$place['page']}:{$place['target']}",
                kind: FeatureSearchEntryKind::Place,
                title: $place['title'],
                breadcrumb: "{$menu->breadcrumb} › {$place['target']}",
                url: $menu->url.(str_contains($menu->url, '?') ? '&' : '?').http_build_query([self::TARGET_PARAMETER => $place['target']]),
                keywords: [$place['target'], ...$place['keywords']],
                description: $place['description'],
                target: $place['target'],
            );
        }

        return $entries;
    }

    /**
     * @return list<FeatureSearchEntry>
     */
    private function menuEntries(Panel $panel): array
    {
        $keywords = AdminFeatureKeywords::menus();

        return array_map(fn (array $menu): FeatureSearchEntry => new FeatureSearchEntry(
            id: 'menu:'.$menu['id'],
            kind: FeatureSearchEntryKind::Menu,
            title: $menu['title'],
            breadcrumb: filled($menu['group']) ? "{$menu['group']} › {$menu['title']}" : $menu['title'],
            url: $menu['url'],
            keywords: $keywords[$menu['id']]['keywords'] ?? [],
            description: $keywords[$menu['id']]['description'] ?? null,
        ), $this->accessibleMenus($panel));
    }

    /**
     * The sidebar menus the user may open, in sidebar order. Asking every
     * page whether the user may open it is slow and the search asks on every
     * keystroke, so the answer is kept for a few minutes per set of roles
     * and permissions (a change to them is seen at once).
     *
     * @return list<array{id: string, title: string, group: ?string, url: string}>
     */
    private function accessibleMenus(Panel $panel): array
    {
        /** @var User|null $user */
        $user = auth()->user();
        $classes = [...$panel->getResources(), ...$panel->getPages()];

        $fingerprint = md5(implode('|', [
            $user?->getKey(),
            $user?->user_type?->value,
            $user?->getRoleNames()->sort()->implode(','),
            $user?->getAllPermissions()->pluck('name')->sort()->implode(','),
            app()->getLocale(),
            implode(',', $classes),
        ]));

        return Cache::remember("feature-search-menus:{$fingerprint}", now()->addMinutes(10), fn (): array => $this->buildAccessibleMenus($panel, $classes));
    }

    /**
     * @param  list<class-string>  $classes
     * @return list<array{id: string, title: string, group: ?string, url: string}>
     */
    private function buildAccessibleMenus(Panel $panel, array $classes): array
    {
        $items = [];

        /** @var class-string<resource>|class-string<Page> $class */
        foreach ($classes as $class) {
            if (! $class::shouldRegisterNavigation() || ! $class::canAccess()) {
                continue;
            }

            foreach ($class::getNavigationItems() as $item) {
                $items[] = [$class, $item];
            }
        }

        foreach ($panel->getNavigationItems() as $item) {
            if ($item->isVisible()) {
                $items[] = ['nav:'.$item->getLabel(), $item];
            }
        }

        $groupOrder = array_flip(array_map(
            fn (mixed $group): string => $group instanceof NavigationGroup ? (string) $group->getLabel() : (string) $group,
            array_values($panel->getNavigationGroups()),
        ));

        usort($items, fn (array $a, array $b): int => $this->sidebarPosition($a[1], $groupOrder) <=> $this->sidebarPosition($b[1], $groupOrder));

        return array_map(fn (array $item): array => [
            'id' => $item[0],
            'title' => (string) $item[1]->getLabel(),
            'group' => $this->groupLabel($item[1]),
            'url' => (string) $item[1]->getUrl(),
        ], $items);
    }

    /**
     * Where the menu sits in the sidebar, so equally good results keep the
     * sidebar's order.
     *
     * @param  array<string, int>  $groupOrder
     * @return array{0: int, 1: int, 2: string}
     */
    private function sidebarPosition(NavigationItem $item, array $groupOrder): array
    {
        $group = $this->groupLabel($item);

        return [
            $group === null ? -1 : ($groupOrder[$group] ?? PHP_INT_MAX),
            $item->getSort() ?? 0,
            (string) $item->getLabel(),
        ];
    }

    private function groupLabel(NavigationItem $item): ?string
    {
        $group = $item->getGroup();

        return $group instanceof UnitEnum ? $group->name : $group;
    }
}
