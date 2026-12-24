<?php

namespace App\Actions;

use App\Enums\FeatureSearchEntryKind;
use App\Filament\Resources\StudentProfiles\StudentProfileResource;
use App\Models\StudentProfile;
use App\Support\FeatureSearch\FeatureSearchEntry;
use Illuminate\Database\Eloquent\Builder;

/**
 * Students the admin feature search finds by Student ID, roll or name
 * (English or বাংলা), for an admin who may see the student list. Each result
 * opens the student's profile.
 */
class FindStudentsForFeatureSearchAction
{
    /**
     * @return list<FeatureSearchEntry>
     */
    public function handle(string $query, int $limit = 5): array
    {
        $query = trim($query);

        if (mb_strlen($query) < 2 || ! StudentProfileResource::canAccess()) {
            return [];
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query).'%';

        return StudentProfileResource::getEloquentQuery()
            ->where(function (Builder $builder) use ($query, $like): void {
                $builder->where('student_id_no', 'like', addcslashes($query, '\\%_').'%')
                    ->orWhere('name_bn', 'like', $like)
                    ->orWhereHas('user', fn (Builder $user): Builder => $user->where('name', 'like', $like));

                if (ctype_digit($query)) {
                    $builder->orWhere('roll_no', $query);
                }
            })
            ->orderBy('current_class_id')
            ->orderBy('roll_no')
            ->limit($limit)
            ->get()
            ->map(fn (StudentProfile $student): FeatureSearchEntry => new FeatureSearchEntry(
                id: 'student:'.$student->getKey(),
                kind: FeatureSearchEntryKind::Student,
                title: (string) ($student->user?->name ?? $student->name_bn),
                breadcrumb: collect([
                    $student->class?->name,
                    $student->section?->name ? 'Section '.$student->section->name : null,
                    $student->roll_no !== null ? 'Roll '.$student->roll_no : null,
                    $student->student_id_no ? 'ID '.$student->student_id_no : null,
                ])->filter()->implode(' · '),
                url: StudentProfileResource::getUrl('view', ['record' => $student]),
                description: $student->name_bn ?: null,
            ))
            ->values()
            ->all();
    }
}
