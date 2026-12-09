<?php

namespace App\Console\Commands;

use App\Actions\CheckAccountLedgerAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('accounts:check-ledger {--apply : Save the fixes - without it only the lists are shown}')]
#[Description('Checks that every school account balance equals its ledger, that fund transaction ledger entries show the current title, and that fund transactions match their category type. With --apply, posts a missing opening balance entry and corrects old titles. Account balances are never changed.')]
class CheckAccountLedger extends Command
{
    public function handle(CheckAccountLedgerAction $checkLedger): int
    {
        $apply = (bool) $this->option('apply');

        $balanceMismatches = $checkLedger->findBalanceMismatches();
        $staleDescriptions = $checkLedger->findStaleFundDescriptions();
        $typeMismatches = $checkLedger->findTypeMismatches();

        if ($balanceMismatches->isEmpty() && $staleDescriptions->isEmpty() && $typeMismatches->isEmpty()) {
            $this->info('Every account balance matches its ledger - nothing to fix.');

            return self::SUCCESS;
        }

        if ($balanceMismatches->isNotEmpty()) {
            $this->line('Accounts whose balance does not match the ledger:');
            $this->table(
                ['Account', 'Balance', 'Ledger', 'Difference', 'Fix'],
                $balanceMismatches->map(fn (array $row): array => [
                    "#{$row['account']->id} {$row['account']->name}",
                    number_format($row['balance'], 2),
                    number_format($row['ledger'], 2),
                    number_format($row['difference'], 2),
                    $row['fixable'] ? 'Post as Opening Balance' : 'Check by hand',
                ])->all(),
            );
        }

        if ($staleDescriptions->isNotEmpty()) {
            $this->line('Fund transaction ledger entries showing an old title:');
            $this->table(
                ['Ledger Entry', 'Fund Transaction', 'Ledger Shows', 'Current Title'],
                $staleDescriptions->map(fn (array $row): array => [
                    $row['entry']->id,
                    $row['fundTransaction']->id,
                    (string) $row['entry']->description,
                    $row['fundTransaction']->title,
                ])->all(),
            );
        }

        if ($typeMismatches->isNotEmpty()) {
            $this->line('Fund transactions whose type differs from their category (check by hand - not changed here):');
            $this->table(
                ['Fund Transaction', 'Title', 'Account', 'Amount', 'Type', 'Category', 'Category Type'],
                $typeMismatches->map(fn ($fundTransaction): array => [
                    $fundTransaction->id,
                    $fundTransaction->title,
                    $fundTransaction->schoolAccount?->name ?? '-',
                    number_format((float) $fundTransaction->amount, 2),
                    $fundTransaction->type->getLabel(),
                    $fundTransaction->category->name,
                    $fundTransaction->category->type->getLabel(),
                ])->all(),
            );
        }

        $fixableCount = $balanceMismatches->where('fixable', true)->count();

        if (! $apply) {
            $this->warn("Nothing saved. --apply would post {$fixableCount} opening balance entr(y/ies) and correct {$staleDescriptions->count()} title(s).");

            return self::SUCCESS;
        }

        $checkLedger->fix($balanceMismatches, $staleDescriptions);

        $this->info("Posted {$fixableCount} opening balance entr(y/ies) and corrected {$staleDescriptions->count()} title(s). Rows marked \"Check by hand\" were not changed.");

        return self::SUCCESS;
    }
}
