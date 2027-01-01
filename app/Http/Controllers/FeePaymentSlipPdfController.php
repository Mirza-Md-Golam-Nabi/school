<?php

namespace App\Http\Controllers;

use App\Actions\BuildFeePaymentSlipPdfAction;
use App\Models\FeePayment;
use App\Support\Concerns\SanitizesFilenames;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FeePaymentSlipPdfController extends Controller
{
    use SanitizesFilenames;

    /**
     * Stream every fee payment sharing this batch id as one combined "Payment
     * Slip" PDF - shown in the browser, or saved to the device with ?download=1.
     */
    public function __invoke(Request $request, string $batchId, BuildFeePaymentSlipPdfAction $action): Response
    {
        $payments = $this->slipPayments($batchId);
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        return response($action->handle($payments), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$this->fileName($payments)}\"",
        ]);
    }

    /**
     * The same slip as a page of the panel, with its own Print, Share and
     * Download buttons (see FeePaymentSlipPlugin).
     */
    public function page(string $batchId): View
    {
        $payments = $this->slipPayments($batchId);

        return view('documents.fee-payment-slip', [
            'payments' => $payments,
            'forBrowser' => true,
            'pdfUrl' => route('fee-payments.slip.download', ['batchId' => $batchId, 'download' => 1]),
            'fileName' => $this->fileName($payments),
            'backUrl' => url(Filament::getCurrentOrDefaultPanel()->getPath()),
        ]);
    }

    /**
     * @return Collection<int, FeePayment>
     */
    private function slipPayments(string $batchId): Collection
    {
        $payments = FeePayment::with(['student.user', 'student.class', 'student.section', 'student.group', 'invoice.feeType', 'receivedBy.teacherProfile'])
            ->where('payment_batch_id', $batchId)
            ->orderBy('id')
            ->get();

        abort_if($payments->isEmpty(), 404);

        return $payments;
    }

    /**
     * @param  Collection<int, FeePayment>  $payments
     */
    private function fileName(Collection $payments): string
    {
        $firstPayment = $payments->first();
        $studentName = $this->sanitizeFilenameSegment($firstPayment->student->user?->name ?? 'student');
        $baseReceiptNo = preg_replace('#/\d+$#', '', $firstPayment->receipt_no);

        return "payment-slip-{$studentName}-{$baseReceiptNo}.pdf";
    }
}
