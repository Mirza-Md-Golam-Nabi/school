<x-filament-panels::page>
    @php
        $categories = $this->categories;
        $groupedFaqs = $this->groupedFaqs;
    @endphp

    <div class="space-y-4">
        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                <x-filament::input
                    type="search"
                    wire:model.live.debounce.400ms="search"
                    placeholder="প্রশ্ন খুঁজুন... যেমন: মার্কস, উপস্থিতি, পাসওয়ার্ড"
                />
            </x-filament::input.wrapper>

            @if (count($categories) > 1)
                <div class="mt-3 flex flex-wrap gap-2">
                    <x-filament::badge
                        tag="button"
                        type="button"
                        wire:click="$set('category', '')"
                        :color="$category === '' ? 'primary' : 'gray'"
                    >
                        সব
                    </x-filament::badge>

                    @foreach ($categories as $categoryName)
                        <x-filament::badge
                            tag="button"
                            type="button"
                            wire:key="faq-category-{{ md5($categoryName) }}"
                            wire:click="filterCategory(@js($categoryName))"
                            :color="$category === $categoryName ? 'primary' : 'gray'"
                        >
                            {{ $categoryName }}
                        </x-filament::badge>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($groupedFaqs->isEmpty())
            <div class="rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <x-filament::empty-state icon="heroicon-o-question-mark-circle">
                    <x-slot name="heading">
                        {{ $search !== '' || $category !== '' ? 'কোনো প্রশ্ন মেলেনি।' : 'এখনো কোনো প্রশ্ন-উত্তর যোগ হয়নি।' }}
                    </x-slot>

                    @if ($search !== '' || $category !== '')
                        <x-slot name="footer">
                            <x-filament::button color="gray" wire:click="clearFilters">
                                সব প্রশ্ন দেখুন
                            </x-filament::button>
                        </x-slot>
                    @endif
                </x-filament::empty-state>
            </div>
        @else
            @foreach ($groupedFaqs as $categoryName => $faqs)
                <section wire:key="faq-group-{{ md5($categoryName) }}" class="rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <h2 class="border-b border-gray-100 px-4 py-3 text-sm font-semibold text-gray-950 dark:border-gray-800 dark:text-white">
                        {{ $categoryName }}
                        <span class="ms-1 text-xs font-normal text-gray-400">({{ $faqs->count() }})</span>
                    </h2>

                    <div class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($faqs as $faq)
                            <details wire:key="faq-{{ $faq->id }}" class="group px-4 py-3" @if ($search !== '') open @endif>
                                <summary class="flex cursor-pointer list-none items-start justify-between gap-3 text-sm font-medium text-gray-900 dark:text-gray-100 [&::-webkit-details-marker]:hidden">
                                    <span>{{ $faq->question }}</span>
                                    <x-filament::icon
                                        icon="heroicon-m-chevron-down"
                                        class="mt-0.5 h-4 w-4 shrink-0 text-gray-400 transition group-open:rotate-180"
                                    />
                                </summary>

                                <div class="mt-2 text-sm leading-relaxed text-gray-600 dark:text-gray-300 [&_a]:text-primary-600 [&_a]:underline [&_code]:rounded [&_code]:bg-gray-100 [&_code]:px-1 dark:[&_code]:bg-gray-800 [&_li]:mt-1 [&_ol]:list-decimal [&_ol]:ps-5 [&_p]:mb-2 [&_strong]:font-semibold [&_strong]:text-gray-900 dark:[&_strong]:text-white [&_ul]:list-disc [&_ul]:ps-5">
                                    {{ $faq->answerHtml() }}
                                </div>

                                @if ($this->showsAudienceBadge())
                                    <div class="mt-2">
                                        <x-filament::badge size="sm" :color="$faq->audience === \App\Enums\FaqAudience::Teacher ? 'info' : 'gray'">
                                            {{ $faq->audience->getLabel() }}
                                        </x-filament::badge>
                                    </div>
                                @endif
                            </details>
                        @endforeach
                    </div>
                </section>
            @endforeach
        @endif
    </div>
</x-filament-panels::page>
