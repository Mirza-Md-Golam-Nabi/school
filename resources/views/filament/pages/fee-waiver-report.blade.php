<x-filament-panels::page>
    @php
        $money = fn (float $amount): string => '৳ '.number_format($amount, 2);
    @endphp

    <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 sm:p-4">
        {{ $this->getTableFiltersForm() }}
    </div>

    @if ($hasMissingWaivers)
        <div class="rounded-xl bg-warning-50 p-3 text-xs text-warning-800 ring-1 ring-warning-600/20 dark:bg-warning-950 dark:text-warning-300 sm:text-sm">
            কিছু পুরনো মওকুফ এখনো এই রিপোর্টে আনা হয়নি, তাই মোট মওকুফ কম দেখাতে পারে। সফটওয়্যার পরিচালনাকারী (developer)-কে জানান।
        </div>
    @endif

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ([
            ['label' => 'নির্ধারিত ছাড় (Discount)', 'amount' => $summary['discount'], 'color' => 'text-info-600 dark:text-info-400'],
            ['label' => 'মওকুফ (Waiver)', 'amount' => $summary['waiver'], 'color' => 'text-warning-600 dark:text-warning-400'],
            ['label' => 'Default (অনাদায়ী)', 'amount' => $summary['default'], 'color' => 'text-danger-600 dark:text-danger-400'],
            ['label' => 'মোট ছেড়ে দেওয়া', 'amount' => $summary['total'], 'color' => 'text-gray-900 dark:text-white'],
        ] as $card)
            <div class="rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 sm:p-4">
                <p class="truncate text-xs font-medium text-gray-500 dark:text-gray-400 sm:text-sm">{{ $card['label'] }}</p>
                <p class="mt-1 text-xs font-bold sm:text-xl {{ $card['color'] }}">{{ $money($card['amount']) }}</p>
            </div>
        @endforeach
    </div>

    <p class="text-xs text-gray-500 dark:text-gray-400">
        Session, Class, Section ও Fee Type সবগুলোতে খাটে। Date Given শুধু মওকুফ (যেদিন দেওয়া হয়েছে) ও Default (যেদিন চিহ্নিত হয়েছে)-এ খাটে; Given By শুধু মওকুফে। নির্ধারিত ছাড় invoice-এর সাথেই আসে, তার আলাদা তারিখ নেই।
    </p>

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ([['title' => 'ক্লাস অনুযায়ী', 'rows' => $byClass], ['title' => 'Fee Type অনুযায়ী', 'rows' => $byFeeType]] as $group)
            <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <p class="px-3 pt-3 text-xs font-bold text-gray-900 dark:text-white sm:px-4 sm:text-base">{{ $group['title'] }}</p>
                <div class="overflow-x-auto">
                    <table class="mt-2 w-full text-xs sm:text-sm">
                        <thead class="bg-gray-50 text-gray-500 dark:bg-white/5 dark:text-gray-400">
                            <tr>
                                <th class="px-3 py-2 text-start font-medium sm:px-4"></th>
                                <th class="px-3 py-2 text-end font-medium">Discount</th>
                                <th class="px-3 py-2 text-end font-medium">Waiver</th>
                                <th class="px-3 py-2 text-end font-medium">Default</th>
                                <th class="px-3 py-2 text-end font-medium sm:px-4">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @forelse ($group['rows'] as $row)
                                <tr class="text-gray-700 dark:text-gray-200">
                                    <td class="px-3 py-2 sm:px-4">{{ $row['label'] }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-end">{{ number_format($row['discount'], 2) }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-end">{{ number_format($row['waiver'], 2) }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-end">{{ number_format($row['default'], 2) }}</td>
                                    <td class="whitespace-nowrap px-3 py-2 text-end font-semibold sm:px-4">{{ number_format($row['total'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-3 py-3 text-center text-gray-500 dark:text-gray-400 sm:px-4">-</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach

        <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 lg:col-span-2">
            <p class="px-3 pt-3 text-xs font-bold text-gray-900 dark:text-white sm:px-4 sm:text-base">কে মওকুফ দিয়েছেন</p>
            <div class="overflow-x-auto">
                <table class="mt-2 w-full text-xs sm:text-sm">
                    <thead class="bg-gray-50 text-gray-500 dark:bg-white/5 dark:text-gray-400">
                        <tr>
                            <th class="px-3 py-2 text-start font-medium sm:px-4">Given By</th>
                            <th class="px-3 py-2 text-end font-medium">কতবার</th>
                            <th class="px-3 py-2 text-end font-medium sm:px-4">Waiver</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @forelse ($byGiver as $row)
                            <tr class="text-gray-700 dark:text-gray-200">
                                <td class="px-3 py-2 sm:px-4">{{ $row['label'] }}</td>
                                <td class="px-3 py-2 text-end">{{ $row['count'] }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-end font-semibold sm:px-4">{{ number_format($row['waiver'], 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="px-3 py-3 text-center text-gray-500 dark:text-gray-400 sm:px-4">-</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
