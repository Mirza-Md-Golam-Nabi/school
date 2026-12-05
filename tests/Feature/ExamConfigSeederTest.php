<?php

use App\Enums\CountMethod;
use App\Enums\ExamConfigType;
use App\Models\Classes;
use App\Models\ExamType;
use App\Models\ResultRule;
use Database\Seeders\ClassSeeder;
use Database\Seeders\ExamConfigSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    test()->seed(ClassSeeder::class);
});

it('creates the exam types with their current config types', function () {
    test()->seed(ExamConfigSeeder::class);

    $configs = ExamType::with('examTypeConfig')->get()->keyBy('name');

    expect($configs['Annual']->examTypeConfig->type)->toBe(ExamConfigType::Main)
        ->and($configs['Half Yearly']->examTypeConfig->type)->toBe(ExamConfigType::General)
        ->and($configs['Tutorial']->examTypeConfig->type)->toBe(ExamConfigType::General)
        ->and($configs['Tutorial']->examTypeConfig->count_method)->toBe(CountMethod::BestN)
        ->and($configs['Tutorial']->examTypeConfig->best_n_count)->toBe(3);
});

it('builds the Annual result from Tutorial 20% and Annual 80% for every active class', function () {
    test()->seed(ExamConfigSeeder::class);

    $rule = ResultRule::with('components.examType', 'targetExamType')->sole();

    expect($rule->targetExamType->name)->toBe('Annual')
        ->and($rule->componentsSummary())->toBe('Tutorial 20% + Annual 80%')
        ->and(ResultRule::componentsProblem($rule->components->toArray(), $rule->target_exam_type_id))->toBeNull()
        ->and($rule->classes()->pluck('classes.id')->sort()->values()->all())
        ->toBe(Classes::active()->pluck('id')->sort()->values()->all());
});

it('is idempotent when run twice', function () {
    test()->seed(ExamConfigSeeder::class);
    test()->seed(ExamConfigSeeder::class);

    expect(ExamType::count())->toBe(3)
        ->and(ResultRule::count())->toBe(1)
        ->and(ResultRule::sole()->components()->count())->toBe(2);
});
