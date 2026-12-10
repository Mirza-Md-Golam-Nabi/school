<?php

namespace App\Http\Controllers;

use App\Enums\Permissions\FeePermission;
use App\Models\FundTransaction;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FundTransactionAttachmentController extends Controller
{
    /**
     * Stream a fund transaction's receipt/bill attachment. Financial documents,
     * so only someone allowed to see fund transactions may open one - the
     * same permission that shows the Fund Transactions list (super-admin
     * passes through Gate::before).
     */
    public function __invoke(FundTransaction $fundTransaction): Response|StreamedResponse
    {
        abort_unless(auth()->check(), 401);

        abort_unless(auth()->user()->can(FeePermission::VIEW_FUND_TRANSACTIONS->value), 403);

        abort_unless($fundTransaction->attachment_path, 404);

        $disk = Storage::disk('local');

        abort_unless($disk->exists($fundTransaction->attachment_path), 404);

        return $disk->response($fundTransaction->attachment_path);
    }
}
