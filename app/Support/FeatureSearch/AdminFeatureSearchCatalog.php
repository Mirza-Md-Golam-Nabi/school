<?php

namespace App\Support\FeatureSearch;

use App\Enums\FeatureSearchEntryKind;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Resources\Resource;
use UnitEnum;

/**
 * Everything in the admin panel the signed-in user may open, as feature-search
 * entries: every sidebar menu, read from the panel itself so a new menu is
 * found without any change here, with its other names from
 * {@see AdminFeatureKeywords}. A menu the user may not open is left out.
 */
class AdminFeatureSearchCatalog
{
    /**
     * @return list<FeatureSearchEntry>
     */
    public function entries(): array
    {
        return $this->menuEntries(Filament::getPanel('admin'));
    }

    /**
     * @return list<FeatureSearchEntry>
     */
    private function menuEntries(Panel $panel): array
    {
        $keywords = AdminFeatureKeywords::menus();
        $items = [];

        /** @var class-string<resource>|class-string<Page> $class */
        foreach ([...$panel->getResources(), ...$panel->getPages()] as $class) {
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

        return array_map(
            fn (array $item): FeatureSearchEntry => $this->menuEntry($item[0], $item[1], $keywords[$item[0]] ?? null),
            $items,
        );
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

    /**
     * @param  array{keywords: list<string>, description: string}|null  $keywords
     */
    private function menuEntry(string $id, NavigationItem $item, ?array $keywords): FeatureSearchEntry
    {
        $title = (string) $item->getLabel();
        $group = $this->groupLabel($item);

        return new FeatureSearchEntry(
            id: 'menu:'.$id,
            kind: FeatureSearchEntryKind::Menu,
            title: $title,
            breadcrumb: filled($group) ? "{$group} › {$title}" : $title,
            url: (string) $item->getUrl(),
            keywords: $keywords['keywords'] ?? [],
            description: $keywords['description'] ?? null,
        );
    }
}
