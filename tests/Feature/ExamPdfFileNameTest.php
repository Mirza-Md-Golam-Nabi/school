<?php

use App\Enums\Gender;
use App\Enums\PromotionStatus;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Models\AdmitCard;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamType;
use App\Models\Marksheet;
use App\Models\Section;
use App\Models\StudentClassHistory;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\ExamPdfFileName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->class = Classes::create(['name' => 'Class 7', 'order' => 7, 'is_active' => true]);
    $this->section = Section::create(['class_id' => $this->class->id, 'name' => 'A', 'is_active' => true]);
    $this->exam = Exam::create([
        'exam_type_id' => ExamType::create(['name' => 'Annual Exam', 'is_active' => true])->id,
        'class_id' => $this->class->id,
        'session_year' => 2026,
        'start_date' => '2026-12-01',
        'end_date' => '2026-12-10',
        'is_published' => true,
    ]);
    $this->student = StudentProfile::create([
        'user_id' => User::factory()->create(['name' => 'Rahim Uddin', 'user_type' => UserType::Student, 'is_active' => true])->id,
        'roll_no' => 5,
        'current_class_id' => $this->class->id,
        'current_section_id' => $this->section->id,
        'session_year' => 2026,
        'gender' => Gender::Male,
        'status' => StudentStatus::Active,
    ]);
    $this->marksheet = Marksheet::create(['student_id' => $this->student->id, 'exam_id' => $this->exam->id]);
});

it('names a student\'s marksheet and admit card by class, section, roll, name, exam and session', function () {
    $admitCard = AdmitCard::create(['student_id' => $this->student->id, 'exam_id' => $this->exam->id, 'page_size' => 'A4']);

    expect(ExamPdfFileName::forStudent($this->marksheet))->toBe('marksheet-Class-7-A-Roll-05-Rahim-Uddin-Annual-Exam-2026.pdf')
        ->and(ExamPdfFileName::forStudent($admitCard))->toBe('admit-card-Class-7-A-Roll-05-Rahim-Uddin-Annual-Exam-2026.pdf');
});

it('leaves the section out when the student has none', function () {
    $this->student->update(['current_section_id' => null]);

    expect(ExamPdfFileName::forStudent($this->marksheet->fresh()))->toBe('marksheet-Class-7-Roll-05-Rahim-Uddin-Annual-Exam-2026.pdf');
});

it('keeps the roll and section of the exam\'s class after the student is promoted', function () {
    StudentClassHistory::create([
        'student_id' => $this->student->id,
        'class_id' => $this->class->id,
        'section_id' => $this->section->id,
        'roll_no' => 5,
        'session_year' => 2026,
        'status' => PromotionStatus::Promoted,
    ]);
    $nextClass = Classes::create(['name' => 'Class 8', 'order' => 8, 'is_active' => true]);
    $this->student->update(['current_class_id' => $nextClass->id, 'current_section_id' => null, 'roll_no' => 31, 'session_year' => 2027]);

    expect(ExamPdfFileName::forStudent($this->marksheet->fresh()))->toBe('marksheet-Class-7-A-Roll-05-Rahim-Uddin-Annual-Exam-2026.pdf');

    StudentClassHistory::query()->delete();

    expect(ExamPdfFileName::forStudent($this->marksheet->fresh()))->toBe('marksheet-Class-7-Rahim-Uddin-Annual-Exam-2026.pdf');
});

it('names a whole class\'s PDF by class, exam and session, then which students it holds', function () {
    expect(ExamPdfFileName::forClass('marksheets', $this->class, $this->exam))->toBe('marksheets-Class-7-Annual-Exam-2026.pdf')
        ->and(ExamPdfFileName::forClass('marksheets', $this->class, $this->exam, 'passed'))->toBe('marksheets-Class-7-Annual-Exam-2026-passed.pdf')
        ->and(ExamPdfFileName::forClass('admit-cards', $this->class, $this->exam))->toBe('admit-cards-Class-7-Annual-Exam-2026.pdf');
});

it('opens a marksheet with a Bangla student name and unsafe characters without an error', function () {
    Storage::fake('local');
    Storage::disk('local')->put('marksheets/test.pdf', '%PDF-1.4 test');
    $this->student->user->update(['name' => 'রহিম / উদ্দিন 100%']);
    $this->marksheet->update(['is_generated' => true, 'file_path' => 'marksheets/test.pdf']);

    $response = $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])))
        ->get(route('marksheets.view', $this->marksheet))
        ->assertOk();

    expect($response->headers->get('Content-Disposition'))
        ->toContain("filename*=utf-8''".rawurlencode('marksheet-Class-7-A-Roll-05-রহিম-উদ্দিন-100%-Annual-Exam-2026.pdf'))
        ->and(ExamPdfFileName::attachmentHeader('marksheets-সপ্তম শ্রেণি-100%.pdf'))
        ->toStartWith('attachment; ')
        ->toContain("filename*=utf-8''".rawurlencode('marksheets-সপ্তম শ্রেণি-100%.pdf'));
});
