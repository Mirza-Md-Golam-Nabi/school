<?php

namespace App\Filament\Resources\Exams\Pages;

use App\Filament\Resources\Exams\ExamResource;
use App\Filament\Resources\ResultPublishSchedules\ResultPublishScheduleResource;
use App\Models\Classes;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\Page;

class ListExams extends Page
{
    protected static string $resource = ExamResource::class;

    protected string $view = 'filament.resources.exams.pages.list-exams';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('resultPublishSchedule')
                ->label('Result Publish Schedule')
                ->icon('heroicon-o-clock')
                ->color('gray')
                ->visible(fn (): bool => ResultPublishScheduleResource::canViewAny())
                ->url(ResultPublishScheduleResource::getUrl()),

            CreateAction::make(),
        ];
    }

    public function getViewData(): array
    {
        $classes = Classes::active()
            ->withCount([
                'exams',
                'exams as published_exams_count' => fn ($query) => $query->where('is_published', true),
                'exams as pending_exams_count' => fn ($query) => $query->where('is_published', false),
            ])
            ->orderBy('order')
            ->get();

        return compact('classes');
    }
}
