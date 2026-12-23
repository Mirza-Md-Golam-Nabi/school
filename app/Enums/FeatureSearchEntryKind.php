<?php

namespace App\Enums;

/**
 * What an admin feature-search result points at. Results are grouped in the
 * search popup in this order.
 */
enum FeatureSearchEntryKind: string
{
    case Menu = 'menu';

    /** A section, tab or button inside a page, which the page scrolls to and highlights. */
    case Place = 'place';

    /**
     * The popup's heading for the results of this kind.
     */
    public function groupLabel(): string
    {
        return match ($this) {
            self::Menu => 'মেনু',
            self::Place => 'পেজের ভেতরে',
        };
    }
}
