<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The two parts of a subject passed together on their added marks (e.g.
 * ICT: CQ + MCQ must reach 8 between them).
 */
enum JointPassParts: string implements HasLabel
{
    case WrittenMcq = 'written_mcq';
    case WrittenPractical = 'written_practical';
    case McqPractical = 'mcq_practical';

    /**
     * The parts' keys (mcq / written / practical), as the marks columns name them.
     *
     * @return array{0: string, 1: string}
     */
    public function parts(): array
    {
        return match ($this) {
            self::WrittenMcq => ['written', 'mcq'],
            self::WrittenPractical => ['written', 'practical'],
            self::McqPractical => ['mcq', 'practical'],
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::WrittenMcq => 'CQ + MCQ',
            self::WrittenPractical => 'CQ + Practical',
            self::McqPractical => 'MCQ + Practical',
        };
    }
}
