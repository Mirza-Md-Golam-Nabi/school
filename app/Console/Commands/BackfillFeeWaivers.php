<?php

namespace App\Console\Commands;

use App\Actions\BackfillFeeWaiversAction;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('fees:backfill-waivers {--apply : Save the rows - without it only the list is shown}')]
#[Description('Lists fee invoices whose waiver is not yet in the waiver report (fee_waivers), and with --apply records it: one row per fee payment that gave a waiver (exact date), and the rest as one estimated row dated when the invoice last changed. Invoice amounts do not change.')]
class BackfillFeeWaivers extends Command
{
    public function handle(BackfillFeeWaiversAction $backfillWaivers): int
    {
        $missing = $backfillWaivers->findMissing();

        if ($missing->isEmpty()) {
            $this->info('Every invoice waiver is already in the waiver report - nothing to do.');

            return self::SUCCESS;
        }

        $this->table(
            ['Invoice', 'Student', 'Class', 'Fee Type', 'Period', 'Waiver', 'Already Recorded', 'From Payments', 'Estimated'],
            $missing->map(fn (array $row): array => [
                $row['invoice']->id,
                ($row['invoice']->student?->user?->name ?? '-').' (Roll: '.($row['invoice']->student?->roll_no ?? '-').')',
                $row['invoice']->student?->class?->name ?? '-',
                $row['invoice']->feeType?->name ?? '-',
                $row['invoice']->month
                    ? Carbon::create()->month($row['invoice']->month)->format('M').' '.$row['invoice']->year
                    : (string) $row['invoice']->year,
                number_format((float) $row['invoice']->waiver_amount, 2),
                number_format($row['recorded'], 2),
                number_format((float) $row['counter']->sum('waiver_amount'), 2),
                number_format($row['estimated'], 2),
            ])->all(),
        );

        if (! $this->option('apply')) {
            $this->warn("Nothing saved. {$missing->count()} invoice(s) would get waiver rows. Run again with --apply.");

            return self::SUCCESS;
        }

        $backfillWaivers->backfill($missing);

        $this->info("Recorded the waivers of {$missing->count()} invoice(s).");

        return self::SUCCESS;
    }
}
