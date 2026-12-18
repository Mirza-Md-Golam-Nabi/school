<?php

namespace App\Http\Controllers;

use App\Actions\Faq\SyncFaqsAction;
use App\Http\Requests\SyncFaqsRequest;
use Illuminate\Http\JsonResponse;

class CentralFaqsController extends Controller
{
    /**
     * Replaces this school's FAQ with the central app's list.
     */
    public function __invoke(SyncFaqsRequest $request, SyncFaqsAction $action): JsonResponse
    {
        return response()->json([
            'synced' => $action->handle($request->faqs()),
        ]);
    }
}
