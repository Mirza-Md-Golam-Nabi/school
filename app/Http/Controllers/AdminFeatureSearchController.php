<?php

namespace App\Http\Controllers;

use App\Actions\SearchAdminFeaturesAction;
use App\Http\Requests\AdminFeatureSearchRequest;
use App\Support\FeatureSearch\AdminFeatureSearchCatalog;
use App\Support\FeatureSearch\FeatureSearchEntry;
use Illuminate\Http\JsonResponse;

/**
 * The admin panel's feature search (Ctrl+K): where in the panel the thing
 * the admin typed is, among the places they may open.
 */
class AdminFeatureSearchController extends Controller
{
    public function __invoke(
        AdminFeatureSearchRequest $request,
        AdminFeatureSearchCatalog $catalog,
        SearchAdminFeaturesAction $search,
    ): JsonResponse {
        $results = $search->handle((string) $request->validated('q'), $catalog->entries());

        return response()->json([
            'results' => array_map(fn (FeatureSearchEntry $entry): array => $entry->toArray(), $results),
        ]);
    }
}
