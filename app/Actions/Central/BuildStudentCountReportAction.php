<?php

namespace App\Actions\Central;

use App\Models\StaffProfile;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;

class BuildStudentCountReportAction
{
    /**
     * এই স্কুলের মোট active student, teacher ও staff সংখ্যা - মাসিক push আর সেন্ট্রালের
     * pull, দুই জায়গাতেই হুবহু এই রিপোর্টটাই যায়। সেন্ট্রাল এই তিন সংখ্যা দিয়ে মাসিক বিল
     * করে। শুধু সংখ্যা যায়, কোনো student বা কর্মীর তথ্য নয়।
     *
     * @return array{school_id: string, total_students: int, total_teachers: int, total_staff: int, reported_at: string}
     */
    public function handle(): array
    {
        return [
            'school_id' => (string) config('central.school_id'),
            'total_students' => StudentProfile::query()->active()->count(),
            'total_teachers' => TeacherProfile::query()->active()->count(),
            'total_staff' => StaffProfile::query()->active()->count(),
            'reported_at' => now()->toIso8601String(),
        ];
    }
}
