<?php

namespace App\Enums;

/**
 * What an admin feature-search result points at. The popup groups results by
 * kind, the group with the best result first.
 */
enum FeatureSearchEntryKind: string
{
    case Menu = 'menu';

    /** A section, tab or button inside a page, which the page scrolls to and highlights. */
    case Place = 'place';

    /** A user-guide section: its steps show in the popup, with a link to the guide. */
    case HowTo = 'how-to';

    /** A student found by name, Student ID or roll. */
    case Student = 'student';

    /**
     * The popup's heading for the results of this kind.
     */
    public function groupLabel(): string
    {
        return match ($this) {
            self::Menu => 'মেনু',
            self::Place => 'পেজের ভেতরে',
            self::HowTo => 'কীভাবে করবেন',
            self::Student => 'শিক্ষার্থী',
        };
    }
}
