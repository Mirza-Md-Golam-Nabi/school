<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A subject's two parts passed together on their added marks (e.g. ICT:
     * CQ 10 + MCQ 15, pass 8 on the two together), on an exam's subject
     * config and on a class's default for it.
     */
    public function up(): void
    {
        foreach (['exam_subject_configs', 'exam_subject_templates'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                // যৌথ pass চালু কিনা
                $table->boolean('check_joint_pass')->default(false)->after('check_practical_pass');
                // কোন দুই অংশ মিলে: written_mcq = CQ + MCQ, written_practical = CQ + Practical, mcq_practical = MCQ + Practical
                $table->string('joint_pass_parts')->nullable()->after('check_joint_pass');
                // দুই অংশের যোগফলে pass mark
                $table->unsignedSmallInteger('joint_pass_mark')->nullable()->after('joint_pass_parts');
            });
        }
    }

    public function down(): void
    {
        foreach (['exam_subject_configs', 'exam_subject_templates'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn(['check_joint_pass', 'joint_pass_parts', 'joint_pass_mark']);
            });
        }
    }
};
