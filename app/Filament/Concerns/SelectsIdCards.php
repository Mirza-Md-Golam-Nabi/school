<?php

namespace App\Filament\Concerns;

use App\Http\Requests\PrintIdCardsRequest;

/**
 * Picking a few people on the student, teacher and staff ID card pages, so
 * only their cards are viewed or downloaded as one PDF.
 */
trait SelectsIdCards
{
    /**
     * Profile IDs as strings, the way the browser's checkboxes send them.
     *
     * @var array<int, string>
     */
    public array $selectedIds = [];

    public function clearIdCardSelection(): void
    {
        $this->selectedIds = [];
    }

    /**
     * Replace the picked people among $scopeIds with $pickedIds, leaving
     * everyone picked outside that scope as they are.
     *
     * @param  array<int, int|string>  $scopeIds
     * @param  array<int, int|string>  $pickedIds
     */
    protected function replaceIdCardSelection(array $scopeIds, array $pickedIds): void
    {
        $this->selectedIds = collect($this->selectedIds)
            ->diff($scopeIds)
            ->merge(collect($pickedIds)->intersect($scopeIds))
            ->map(strval(...))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array{selectedCount: int, selectionLimit: int, selectedViewUrl: string, selectedDownloadUrl: string}
     */
    protected function idCardSelectionViewData(string $viewRoute, string $downloadRoute): array
    {
        return [
            'selectedCount' => count($this->selectedIds),
            'selectionLimit' => PrintIdCardsRequest::MAX_CARDS,
            'selectedViewUrl' => route($viewRoute, ['ids' => $this->selectedIds]),
            'selectedDownloadUrl' => route($downloadRoute, ['ids' => $this->selectedIds]),
        ];
    }
}
