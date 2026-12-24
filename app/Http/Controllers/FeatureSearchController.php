<?php

namespace App\Http\Controllers;

use App\Actions\FindStudentsForFeatureSearchAction;
use App\Actions\RecordFeatureSearchMissAction;
use App\Actions\SearchFeaturesAction;
use App\Http\Requests\FeatureSearchRequest;
use App\Http\Requests\LogFeatureSearchMissRequest;
use App\Support\FeatureSearch\FeatureSearchCatalog;
use App\Support\FeatureSearch\FeatureSearchEntry;
use App\Support\FeatureSearch\FeatureSearchPanels;
use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The admin and teacher panels' feature search (Ctrl+K): where in the
 * current panel the thing the user typed is, among the places they may open, how to do it from the
 * user guide, and the students it names. A search that found nothing is
 * remembered so the missing words can be added.
 */
class FeatureSearchController extends Controller
{
    public function search(
        FeatureSearchRequest $request,
        FeatureSearchCatalog $catalog,
        SearchFeaturesAction $search,
        FindStudentsForFeatureSearchAction $findStudents,
    ): JsonResponse {
        $query = (string) $request->validated('q');
        $panelId = Filament::getCurrentPanel()->getId();
        $features = $search->handle($query, $catalog->entries($panelId));
        $students = $findStudents->handle($query, FeatureSearchPanels::config($panelId)['studentResource']);

        $results = preg_match('/\d/', $query) ? [...$students, ...$features] : [...$features, ...$students];

        return response()->json([
            'results' => array_map(fn (FeatureSearchEntry $entry): array => $entry->toArray(), $results),
        ]);
    }

    public function logMiss(LogFeatureSearchMissRequest $request, RecordFeatureSearchMissAction $record): Response
    {
        $record->handle((string) $request->validated('q'), $request->user(), Filament::getCurrentPanel()->getId());

        return response()->noContent();
    }
}
