<?php

namespace App\Actions;

use App\Models\Classes;
use App\Models\StudentProfile;
use Illuminate\Support\Facades\DB;
use Throwable;

class UpdateStudentsFromSpreadsheetAction
{
    public function __construct(
        private ImportStudentsFromSpreadsheetAction $import,
        private CreateStudentProfileAction $studentProfiles,
    ) {}

    /**
     * ExportStudentsForUpdateAction-এর ফাইল (পূরণ বা সংশোধন করা) থেকে বিদ্যমান student-দের
     * তথ্য আপডেট করে। প্রতিটা রো-র student চেনা হয় class + section + session + roll_no দিয়ে
     * (ক্লাসে section না থাকলে section ছাড়া)। খালি ঘর মানে সেই তথ্য মুছে ফেলা। একটা রো-ও
     * না মিললে বা ভুল থাকলে কিছুই আপডেট হয় না - নতুন student কখনো তৈরি হয় না।
     * $allowedClassIds দিলে (ক্লাস টিচার) শুধু সেই ক্লাসগুলোর রো চলে, অন্য ক্লাসের রো ভুল ধরা হয়।
     *
     * @param  list<int>|null  $allowedClassIds
     * @return array{updated: int, errors: array<int, string>, warnings?: array<int, string>}
     */
    public function handle(string $path, ?int $defaultClassId = null, ?array $allowedClassIds = null): array
    {
        try {
            $rows = $this->import->readRows($path);
        } catch (Throwable) {
            return ['updated' => 0, 'errors' => ['ফাইলটা পড়া যায়নি - ডাউনলোড করা update ফাইলের মতো একটা .xlsx ফাইল আপলোড করুন।']];
        }

        if (isset($rows['error'])) {
            return ['updated' => 0, 'errors' => [$rows['error']]];
        }

        if ($rows === []) {
            return ['updated' => 0, 'errors' => ['ফাইলে কোনো student-এর রো পাওয়া যায়নি।']];
        }

        if (count($rows) > ImportStudentsFromSpreadsheetAction::MAX_ROWS) {
            return ['updated' => 0, 'errors' => ['একবারে সর্বোচ্চ '.ImportStudentsFromSpreadsheetAction::MAX_ROWS.' জন student আপডেট করা যায়।']];
        }

        $errors = [];
        $warnings = [];
        $updates = [];
        $rowOfStudent = [];
        $rowOfBirthCertificate = [];

        foreach ($rows as $rowNumber => $row) {
            $rowErrors = [];
            $rowWarnings = [];
            $data = $this->import->resolveStudentData($row, $defaultClassId, $rowErrors, $rowWarnings);

            if ($rowErrors === [] && $allowedClassIds !== null && ! in_array($data['current_class_id'], $allowedClassIds, true)) {
                $rowErrors[] = 'এই ক্লাসের student আপডেট করার অনুমতি আপনার নেই';
            }

            foreach ($rowWarnings as $rowWarning) {
                $warnings[] = "Row {$rowNumber}: {$rowWarning}";
            }

            $profile = $rowErrors === [] ? $this->findStudent($data, $rowErrors) : null;

            if ($profile) {
                if (isset($rowOfStudent[$profile->id])) {
                    $rowErrors[] = "এই student এই ফাইলের Row {$rowOfStudent[$profile->id]}-এও আছে";
                }

                $rowOfStudent[$profile->id] ??= $rowNumber;

                $this->checkBirthCertificate($data['birth_certificate_no'], $profile, $rowNumber, $rowOfBirthCertificate, $rowErrors);
            }

            foreach ($rowErrors as $rowError) {
                $errors[] = "Row {$rowNumber}: {$rowError}";
            }

            if ($profile && $rowErrors === []) {
                $data['same_address'] = filled($data['present_address']) && $data['present_address'] === $data['permanent_address'];
                $updates[] = [$profile, $data];
            }
        }

        if ($errors !== []) {
            return ['updated' => 0, 'errors' => $errors];
        }

        DB::transaction(function () use ($updates): void {
            foreach ($updates as [$profile, $data]) {
                $this->studentProfiles->updateFromSpreadsheet($profile, $data);
            }
        });

        $result = ['updated' => count($updates), 'errors' => []];

        return $warnings === [] ? $result : [...$result, 'warnings' => $warnings];
    }

    /**
     * ক্লাস, section (না থাকলে section ছাড়া), সেশন আর রোল মিলিয়ে ঠিক একজন active student।
     * Class 9-12-এ ফাইলের session_year হলো ব্যাচ সেশন।
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $errors
     */
    private function findStudent(array $data, array &$errors): ?StudentProfile
    {
        $class = Classes::find($data['current_class_id']);

        if (! $class) {
            return null;
        }

        $matches = StudentProfile::query()
            ->with('user')
            ->active()
            ->where('current_class_id', $class->id)
            ->where('current_section_id', $data['current_section_id'])
            ->withEnteredSession($class, $data['entered_session_year'])
            ->where('roll_no', $data['roll_no'])
            ->limit(2)
            ->get();

        if ($matches->count() === 1) {
            return $matches->first();
        }

        $errors[] = $matches->isEmpty()
            ? "roll_no {$data['roll_no']}-এর কোনো student এই ক্লাস/section ও সেশন ({$data['entered_session_year']})-এ পাওয়া যায়নি"
            : "roll_no {$data['roll_no']} এই ক্লাস/section ও সেশনে একাধিক student-এর - Student Profile থেকে আলাদা করে আপডেট করুন";

        return null;
    }

    /**
     * birth_certificate_no সিস্টেমে ইউনিক - অন্য student-এর নম্বর বা ফাইলের অন্য রো-র নম্বর দেওয়া যায় না।
     *
     * @param  array<string, int>  $rowOfBirthCertificate
     * @param  array<int, string>  $errors
     */
    private function checkBirthCertificate(?string $birthCertificateNo, StudentProfile $profile, int $rowNumber, array &$rowOfBirthCertificate, array &$errors): void
    {
        if ($birthCertificateNo === null) {
            return;
        }

        if (isset($rowOfBirthCertificate[$birthCertificateNo])) {
            $errors[] = "birth_certificate_no {$birthCertificateNo} এই ফাইলের Row {$rowOfBirthCertificate[$birthCertificateNo]}-এও আছে";

            return;
        }

        $rowOfBirthCertificate[$birthCertificateNo] = $rowNumber;

        $owner = StudentProfile::withTrashed()
            ->with('user:id,name')
            ->where('birth_certificate_no', $birthCertificateNo)
            ->whereKeyNot($profile->id)
            ->first();

        if ($owner) {
            $errors[] = "birth_certificate_no {$birthCertificateNo} আগে থেকেই {$owner->user?->name}-এর";
        }
    }
}
