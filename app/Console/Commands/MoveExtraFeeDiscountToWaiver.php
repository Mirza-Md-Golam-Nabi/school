<?php

namespace App\Console\Commands;

use App\Actions\MoveExtraFeeDiscountToWaiverAction;
use Carbon\Carbon;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('fees:move-extra-discount-to-waiver {--year= : Only invoices of this year} {--apply : Save the changes - without it only the list is shown}')]
#[Description('Lists fee invoices whose Discount is more than the student\'s assigned fee discount, and with --apply moves the extra to Waiver so reports show it as waived. Net amount, payments and status do not change.')]
class MoveExtraFeeDiscountToWaiver extends Command
{
    public function handle(MoveExtraFeeDiscountToWaiverAction $moveExtraDiscount): int
    {
        $apply = (bool) $this->option('apply');
        $year = filled($this->option('year')) ? (int) $this->option('year') : null;

        $extraDiscounts = $moveExtraDiscount->findExtraDiscounts($year);

        if ($extraDiscounts->isEmpty()) {
            $this->info('No invoice has more discount than its assigned fee discount - nothing to move.');

            return self::SUCCESS;
        }

        $this->table(
            ['Invoice', 'Student', 'Class', 'Fee Type', 'Period', 'Original', 'Discount', 'Assigned', 'To Waiver', 'Note'],
            $extraDiscounts->map(fn (array $row): array => [
                $row['invoice']->id,
                ($row['invoice']->student?->user?->name ?? '-').' (Roll: '.($row['invoice']->student?->roll_no ?? '-').')',
                $row['invoice']->student?->class?->name ?? '-',
                $row['invoice']->feeType?->name ?? '-',
                $row['invoice']->month
                    ? Carbon::create()->month($row['invoice']->month)->format('M').' '.$row['invoice']->year
                    : (string) $row['invoice']->year,
                number_format((float) $row['invoice']->original_amount, 2),
                number_format((float) $row['invoice']->discount_amount, 2),
                number_format($row['assigned'], 2),
                number_format($row['extra'], 2),
                $row['assigned'] > 0 ? '' : 'No assigned discount - check',
            ])->all(),
        );

        $total = number_format((float) $extraDiscounts->sum('extra'), 2);

        if (! $apply) {
            $this->warn("Nothing saved. {$extraDiscounts->count()} invoice(s), ৳{$total} in all, would move from Discount to Waiver.");
            $this->line('Check the list (rows marked "check" have no assigned discount for that fee type and year), then run again with --apply.');

            return self::SUCCESS;
        }

        $moveExtraDiscount->moveToWaiver($extraDiscounts);

        $this->info("Moved ৳{$total} from Discount to Waiver on {$extraDiscounts->count()} invoice(s).");

        return self::SUCCESS;
    }
}
