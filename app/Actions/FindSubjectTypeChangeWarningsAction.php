<?php

namespace App\Actions;

use App\Enums\OptionalSubjectRole;
use App\Enums\SubjectType;
use App\Models\ClassGroupSubject;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Builder;

/**
 * সিলেবাসে একটা subject-এর ধরন বদলালে কোন student-দের বাছাই ঠিক করে দিতে হবে
 * তার সতর্কবার্তা - সেভ আটকায় না, শুধু জানায়:
 * - Compulsory → ঐচ্ছিক: যারা বিষয়টা বাছেনি, তারা এর মার্কস এন্ট্রি ও রেজাল্ট থেকে বাদ পড়ে।
 * - ঐচ্ছিক → Compulsory (বা Main only / 4th only): যাদের বাছাই নতুন ধরনে আর চলে না,
 *   তাদের পুরনো বাছাই থেকে যায় - 4th subject হারায়, আর প্রোফাইল / Update Excel আটকে যায়।
 */
class FindSubjectTypeChangeWarningsAction
{
    /**
     * @return list<string>
     */
    public function handle(int $classId, ?int $groupId, Subject $subject, SubjectType $oldType, SubjectType $newType): array
    {
        if ($oldType === $newType) {
            return [];
        }

        $studentIds = $this->studentsTakingRow($classId, $groupId, $subject->id)->pluck('id');

        if ($studentIds->isEmpty()) {
            return [];
        }

        $choices = StudentOptionalSubject::query()
            ->where('class_id', $classId)
            ->where('subject_id', $subject->id)
            ->whereIn('student_id', $studentIds)
            ->get();

        $name = $subject->display_name;
        $warnings = [];

        if (! $oldType->isChosenByStudent() && $newType->isChosenByStudent()) {
            $notChosen = $studentIds->count() - $choices->pluck('student_id')->unique()->count();

            if ($notChosen > 0) {
                $warnings[] = "{$notChosen} জন শিক্ষার্থী এখনো {$name} বাছেনি। বিষয়টা এখন ঐচ্ছিক, তাই না বাছলে তারা এই বিষয়ের মার্কস এন্ট্রি ও রেজাল্টে আসবে না - Student Profile বা Update Excel থেকে বেছে দিন।";
            }
        }

        $extraCount = $choices->where('role', OptionalSubjectRole::ExtraOptional)->count();

        if ($extraCount > 0 && ! $newType->canBeExtra()) {
            $warnings[] = $newType === SubjectType::Compulsory
                ? "{$extraCount} জন শিক্ষার্থী {$name}-কে 4th subject হিসেবে নিয়েছিল। বিষয়টা এখন Compulsory, তাই তাদের কোনো 4th subject নেই - নতুন 4th subject বেছে দিন।"
                : "{$extraCount} জন শিক্ষার্থী {$name}-কে 4th subject হিসেবে নিয়েছিল, কিন্তু এটা এখন {$newType->getLabel()} - তাদের নতুন 4th subject বেছে দিন।";
        }

        $mainCount = $choices->where('role', OptionalSubjectRole::MainOptional)->count();

        if ($mainCount > 0 && ! $newType->canBeMain()) {
            $warnings[] = $newType === SubjectType::Compulsory
                ? "{$mainCount} জন শিক্ষার্থী {$name}-কে main subject হিসেবে নিয়েছিল। বিষয়টা এখন Compulsory, তাই তাদের main subject একটা কমে গেছে - প্রয়োজনে নতুন main subject বেছে দিন।"
                : "{$mainCount} জন শিক্ষার্থী {$name}-কে main subject হিসেবে নিয়েছিল, কিন্তু এটা এখন {$newType->getLabel()} - তাদের নতুন main subject বেছে দিন।";
        }

        $hasStaleChoices = ($extraCount > 0 && ! $newType->canBeExtra()) || ($mainCount > 0 && ! $newType->canBeMain());

        if ($hasStaleChoices) {
            $warnings[] = 'নতুন বিষয় বেছে না দেওয়া পর্যন্ত তাদের Student Profile সেভ বা Update Excel আপলোড আটকে যাবে।';
        }

        return $warnings;
    }

    /**
     * এই সিলেবাস সারি যাদের জন্য খাটে - ক্লাসের active student, group-এর সারি
     * হলে সেই group-এর। "All Groups" সারি সেই group-গুলোতে খাটে না যাদের এই
     * subject-এর নিজস্ব সারি আছে।
     *
     * @return Builder<StudentProfile>
     */
    private function studentsTakingRow(int $classId, ?int $groupId, int $subjectId): Builder
    {
        $groupsWithOwnRow = $groupId === null
            ? ClassGroupSubject::query()
                ->where('class_id', $classId)
                ->where('subject_id', $subjectId)
                ->whereNotNull('group_id')
                ->pluck('group_id')
            : collect();

        return StudentProfile::query()
            ->active()
            ->where('current_class_id', $classId)
            ->when($groupId !== null, fn (Builder $query) => $query->where('current_group_id', $groupId))
            ->when($groupsWithOwnRow->isNotEmpty(), fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereNull('current_group_id')
                ->orWhereNotIn('current_group_id', $groupsWithOwnRow)));
    }
}
