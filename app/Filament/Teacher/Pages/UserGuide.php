<?php

namespace App\Filament\Teacher\Pages;

use App\Filament\Pages\UserGuide as AdminUserGuide;

/**
 * The teacher guide read inside the teacher panel - the same page as the
 * admin panel's, with the teacher guide's files. The feature search's
 * "পুরো নির্দেশিকা" links open it; it is not in the sidebar.
 */
class UserGuide extends AdminUserGuide
{
    public static function guidePanel(): string
    {
        return 'teacher';
    }

    public static function defaultFile(): string
    {
        return 'panels/teacher-panel';
    }
}
