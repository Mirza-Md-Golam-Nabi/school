<?php

namespace App\Filament\Resources\ResultRules\Pages\Concerns;

use App\Models\ResultRule;
use App\Support\CommonAttendanceSteps;
use Filament\Notifications\Notification;

/**
 * After a rule is saved: when its attendance part uses the common School
 * Settings steps but is worth other marks, the admin is told to change the
 * share - the rule is kept, and the steps are scaled until they do.
 */
trait WarnsAboutCommonAttendanceSteps
{
    protected function warnAboutCommonAttendanceSteps(ResultRule $rule): void
    {
        $warning = CommonAttendanceSteps::mismatchWarning($rule->load('components')->commonAttendancePartMarks() ?? 0);

        if ($warning === null) {
            return;
        }

        Notification::make()
            ->title(__('Check the attendance marks'))
            ->body($warning)
            ->warning()
            ->persistent()
            ->send();
    }
}
