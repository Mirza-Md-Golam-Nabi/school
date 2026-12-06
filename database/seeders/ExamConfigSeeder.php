<?php

namespace Database\Seeders;

use App\Enums\ClassLevel;
use App\Enums\CountMethod;
use App\Enums\ExamConfigType;
use App\Enums\ResultRounding;
use App\Models\Classes;
use App\Models\ExamType;
use App\Models\ExamTypeConfig;
use App\Models\ResultRule;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class ExamConfigSeeder extends Seeder
{
    private const RESULT_RULE_NAME = 'Annual Result';

    /**
     * name => ExamTypeConfig values. Main = result goes to Academic History
     * and Promotion; General = result of its own only.
     *
     * @var array<string, array{type: ExamConfigType, count_method: CountMethod, best_n_count: int|null}>
     */
    private array $examTypes = [
        'Half Yearly' => [
            'type' => ExamConfigType::General,
            'count_method' => CountMethod::All,
            'best_n_count' => null,
        ],
        'Annual' => [
            'type' => ExamConfigType::Main,
            'count_method' => CountMethod::All,
            'best_n_count' => null,
        ],
        'Tutorial' => [
            'type' => ExamConfigType::General,
            'count_method' => CountMethod::BestN,
            'best_n_count' => 3,
        ],
        // College (Class 12) only - see Exams\Class12ExamSeeder.
        'Pre-test' => [
            'type' => ExamConfigType::General,
            'count_method' => CountMethod::All,
            'best_n_count' => null,
        ],
    ];

    /**
     * The Annual result: Tutorial (best 3 of the rounds) 20% + Annual 80%.
     * exam type name => [weight_percent, must_pass]
     *
     * @var array<string, array{0: int, 1: bool}>
     */
    private array $resultRuleComponents = [
        'Tutorial' => [20, false],
        'Annual' => [80, true],
    ];

    public function run(): void
    {
        $examTypes = collect();

        foreach ($this->examTypes as $name => $config) {
            $examType = ExamType::firstOrCreate(
                ['name' => $name],
                ['is_active' => true]
            );

            ExamTypeConfig::updateOrCreate(
                ['exam_type_id' => $examType->id],
                [
                    'type' => $config['type'],
                    'count_method' => $config['count_method'],
                    'best_n_count' => $config['best_n_count'],
                ]
            );

            $examTypes->put($name, $examType);
        }

        $this->seedResultRule($examTypes);
    }

    /**
     * One rule for every active school class that no other rule covers yet.
     * College classes (Class 11-12) follow their own rules (Exams\Class11ExamSeeder,
     * Exams\Class12ExamSeeder), so they are taken off this one.
     *
     * @param  Collection<string, ExamType>  $examTypes
     */
    private function seedResultRule(Collection $examTypes): void
    {
        $rule = ResultRule::firstOrCreate(
            ['name' => self::RESULT_RULE_NAME],
            [
                'target_exam_type_id' => $examTypes->get('Annual')->id,
                'full_marks' => null,
                'rounding' => ResultRounding::Nearest,
            ]
        );

        $sortOrder = 0;

        foreach ($this->resultRuleComponents as $examTypeName => [$weightPercent, $mustPass]) {
            $rule->components()->updateOrCreate(
                ['exam_type_id' => $examTypes->get($examTypeName)->id],
                ['weight_percent' => $weightPercent, 'must_pass' => $mustPass, 'sort_order' => $sortOrder++]
            );
        }

        $classIds = Classes::active()
            ->where('level', '!=', ClassLevel::College)
            ->whereDoesntHave('resultRules', fn ($rules) => $rules->whereKeyNot($rule->id))
            ->pluck('id');

        $rule->classes()->syncWithoutDetaching($classIds);
        $rule->classes()->detach(Classes::where('level', ClassLevel::College)->pluck('id'));
    }
}
