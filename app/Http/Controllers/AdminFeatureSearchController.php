<?php

namespace App\Http\Controllers;

use App\Actions\FindStudentsForFeatureSearchAction;
use App\Actions\RecordFeatureSearchMissAction;
use App\Actions\SearchAdminFeaturesAction;
use App\Http\Requests\AdminFeatureSearchRequest;
use App\Http\Requests\LogFeatureSearchMissRequest;
use App\Support\FeatureSearch\AdminFeatureSearchCatalog;
use App\Support\FeatureSearch\FeatureSearchEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * The admin panel's feature search (Ctrl+K): where in the panel the thing
 * the admin typed is, among the places they may open, how to do it from the
 * user guide, and the students it names. A search that found nothing is
 * remembered so the missing words can be added.
 */
class AdminFeatureSearchController extends Controller
{
    public function search(
        AdminFeatureSearchRequest $request,
        AdminFeatureSearchCatalog $catalog,
        SearchAdminFeaturesAction $search,
        FindStudentsForFeatureSearchAction $findStudents,
    ): JsonResponse {
        $query = (string) $request->validated('q');
        $features = $search->handle($query, $catalog->entries());
        $students = $findStudents->handle($query);

        $results = preg_match('/\d/', $query) ? [...$students, ...$features] : [...$features, ...$students];

        return response()->json([
            'results' => array_map(fn (FeatureSearchEntry $entry): array => $entry->toArray(), $results),
        ]);
    }

    public function logMiss(LogFeatureSearchMissRequest $request, RecordFeatureSearchMissAction $record): Response
    {
        $record->handle((string) $request->validated('q'), $request->user());

        return response()->noContent();
    }
}
