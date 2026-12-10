<x-filament-panels::page>
    @php
        $summary = $this->getSummary();
        $account = $this->selectedAccount();
    @endphp

    @if ($summary)
        <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 sm:p-4">
            <p class="text-xs font-bold text-gray-900 dark:text-white sm:text-base">
                {{ $account->name }}
                <span class="font-normal text-gray-500 dark:text-gray-400">&middot; {{ $this->getRangeLabel() }}</span>
            </p>

            <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
                @foreach ([
                    ['label' => 'Opening Balance', 'amount' => $summary['opening'], 'color' => 'text-gray-900 dark:text-white'],
                    ['label' => 'Received', 'amount' => $summary['received'], 'color' => 'text-success-600 dark:text-success-400'],
                    ['label' => 'Paid', 'amount' => $summary['paid'], 'color' => 'text-danger-600 dark:text-danger-400'],
                    ['label' => 'Closing Balance', 'amount' => $summary['closing'], 'color' => 'text-primary-600 dark:text-primary-400'],
                ] as $card)
                    <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                        <p class="truncate text-xs font-medium text-gray-500 dark:text-gray-400 sm:text-sm">{{ $card['label'] }}</p>
                        <p class="mt-1 text-xs font-bold sm:text-xl {{ $card['color'] }}">৳ {{ number_format($card['amount'], 2) }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
