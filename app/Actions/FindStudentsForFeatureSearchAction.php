<?php

namespace App\Actions;

use App\Enums\FeatureSearchEntryKind;
use App\Filament\Resources\StudentProfiles\StudentProfileResource;
use App\Models\StudentProfile;
use App\Support\FeatureSearch\FeatureSearchEntry;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;

/**
 * Students the feature search finds by Student ID, roll or name (English or
 * বাংলা), through a panel's student resource: only when the user may see its
 * list, and only the students its query lets them see (a class teacher, their
 * own classes' students). Each result opens the student's profile.
 */
class FindStudentsForFeatureSearchAction
{
    /**
     * @param  class-string<resource>  $resource  The panel's student profile resource, with a view page.
     * @return list<FeatureSearchEntry>
     */
    public function handle(string $query, string $resource = StudentProfileResource::class, int $limit = 5): array
    {
        $query = trim($query);

        if (mb_strlen($query) < 2 || ! $resource::canAccess()) {
            return [];
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $query).'%';

        return $resource::getEloquentQuery()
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
                url: $resource::getUrl('view', ['record' => $student]),
                description: $student->name_bn ?: null,
            ))
            ->values()
            ->all();
    }
}
