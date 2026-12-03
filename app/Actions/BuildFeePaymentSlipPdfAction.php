<?php

namespace App\Actions;

use App\Models\FeePayment;
use App\Support\Concerns\BuildsMpdfDocuments;
use Illuminate\Database\Eloquent\Collection;

class BuildFeePaymentSlipPdfAction
{
    use BuildsMpdfDocuments;

    /**
     * Render every fee payment collected under one batch (a single-invoice
     * payment, or several invoices paid together in one submission) as one
     * combined "Payment Slip" PDF.
     *
     * @param  Collection<int, FeePayment>  $payments
     */
    public function handle(Collection $payments): string
    {
        $mpdf = $this->makeMpdf('A5');

        // The signatures, QR code and "Powered by" line sit in the page footer;
        // grow the bottom margin if the footer ever needs more room than the
        // stylesheet gives it, so the fee lines never run underneath it.
        $mpdf->setAutoBottomMargin = 'stretch';

        $html = view('documents.fee-payment-slip', ['payments' => $payments])->render();

        $mpdf->WriteHTML($html);

        return $this->outputMpdfString($mpdf);
    }
}
