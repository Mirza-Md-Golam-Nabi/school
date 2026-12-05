<?php

namespace App\Filament\Resources\StudentProfiles\Pages;

use App\Enums\StudentStatus;
use App\Filament\Resources\StudentProfiles\Concerns\HasStudentImportActions;
use App\Filament\Resources\StudentProfiles\StudentProfileResource;
use App\Models\Classes;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\Page;

class ListStudentProfiles extends Page
{
    use HasStudentImportActions;

    protected static string $resource = StudentProfileResource::class;

    protected string $view = 'filament.resources.student-profiles.pages.list-student-profiles';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            $this->studentImportActionGroup(),
            $this->studentUpdateActionGroup(),
        ];
    }

    public function getViewData(): array
    {
        $classes = Classes::active()
            ->withCount([
                'studentProfiles as student_profiles_count' => fn ($q) => $q
                    ->where('status', StudentStatus::Active)
                    ->inCurrentSession(),
            ])
            ->orderBy('order')
            ->get();

        return compact('classes');
    }
}
