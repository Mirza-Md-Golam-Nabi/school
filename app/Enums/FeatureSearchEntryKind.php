<?php

namespace App\Enums;

/**
 * What an admin feature-search result points at. Results are grouped in the
 * search popup in this order.
 */
enum FeatureSearchEntryKind: string
{
    case Menu = 'menu';

    /**
     * The popup's heading for the results of this kind.
     */
    public function groupLabel(): string
    {
        return match ($this) {
            self::Menu => 'মেনু',
        };
    }
}
