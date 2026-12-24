<?php

namespace App\Enums\Permissions;

enum RoutinePermission: string
{
    /**
     * See the routine sets and download their PDFs.
     */
    case VIEW_CLASS_ROUTINES = 'view_class_routines';

    /**
     * The "routine in-charge": create, change, publish and delete routine
     * sets and fill in their periods. The admin role has it; a teacher gets
     * it as a direct permission from Class Routines → Routine In-charges.
     */
    case MANAGE_CLASS_ROUTINES = 'manage_class_routines';

    /**
     * Choose which teachers are routine in-charges.
     */
    case ASSIGN_ROUTINE_INCHARGES = 'assign_routine_incharges';
}
