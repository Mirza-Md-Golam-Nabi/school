<x-filament-panels::page>
    @include('filament.pages.partials.student-id-card-design-picker')

    @if (! $hasSubmittedDesign)
        <x-filament::empty-state
            icon="heroicon-o-swatch"
            heading="আগে কার্ডের ডিজাইন সাবমিট করুন"
            description="ওপর থেকে ডিজাইন বেছে প্রিভিউ দেখে Submit Design চাপুন - তারপর প্রতিটা ক্লাসের ID card তৈরি করা যাবে।"
        />
    @elseif ($classes->isEmpty())
        <x-filament::empty-state
            icon="heroicon-o-identification"
            heading="No active classes found"
            description="Add active classes first to generate student ID cards."
        />
    @else
        @php
            $bundleCountChanged = $allClassesBundle?->isReady() && $allClassesBundle->card_count !== $allClassesCardCount;
        @endphp

        @if ($allClassesBundle)
            {{-- Status of the all-classes PDF; polls while the queue job is still building it. --}}
            <div
                @if ($allClassesBundle->isGenerating()) wire:poll.5s @endif
                @class([
                    'flex items-start gap-3 rounded-xl p-3 text-xs ring-1 sm:text-sm',
                    'bg-info-50 text-info-700 ring-info-600/20 dark:bg-info-400/10 dark:text-info-400 dark:ring-info-400/30' => $allClassesBundle->isGenerating(),
                    'bg-danger-50 text-danger-700 ring-danger-600/20 dark:bg-danger-400/10 dark:text-danger-400 dark:ring-danger-400/30' => ! $allClassesBundle->isGenerating() && $allClassesBundle->failed_at !== null,
                    'bg-warning-50 text-warning-700 ring-warning-600/20 dark:bg-warning-400/10 dark:text-warning-400 dark:ring-warning-400/30' => $bundleCountChanged,
                    'bg-success-50 text-success-700 ring-success-600/20 dark:bg-success-400/10 dark:text-success-400 dark:ring-success-400/30' => $allClassesBundle->isReady() && ! $bundleCountChanged,
                    'bg-gray-50 text-gray-700 ring-gray-950/10 dark:bg-white/5 dark:text-gray-300 dark:ring-white/10' => ! $allClassesBundle->isGenerating() && $allClassesBundle->failed_at === null && ! $allClassesBundle->isReady(),
                ])
            >
                @if ($allClassesBundle->isGenerating())
                    <x-filament::loading-indicator class="h-5 w-5 shrink-0" />
                    <p>সব ক্লাসের ID card-এর PDF তৈরি হচ্ছে… শেষ হলে notification পাবেন, আর এখানে <strong>Download All</strong> বাটন আসবে।</p>
                @elseif ($allClassesBundle->failed_at !== null)
                    <x-heroicon-o-exclamation-triangle class="h-5 w-5 shrink-0" />
                    <p>সব ক্লাসের PDF তৈরি করা যায়নি ({{ $allClassesBundle->failed_at->format('d M Y, h:i A') }})। <strong>Generate All (PDF)</strong> চেপে আবার চেষ্টা করুন।</p>
                @elseif ($allClassesBundle->isReady())
                    <x-heroicon-o-document-check class="h-5 w-5 shrink-0" />
                    <p>
                        সব ক্লাসের PDF তৈরি আছে - {{ $allClassesBundle->card_count }}টি কার্ড, তৈরি: {{ $allClassesBundle->file_generated_at->format('d M Y, h:i A') }}।
                        @if ($bundleCountChanged)
                            এরপর active student-এর সংখ্যা বদলেছে (এখন {{ $allClassesCardCount }} জন) - নতুন করে তৈরি করতে <strong>Regenerate All (PDF)</strong> চাপুন।
                        @else
                            এরপর শিক্ষার্থীর তথ্য, ছবি বা কার্ডের ডিজাইন বদলালে <strong>Regenerate All (PDF)</strong> চাপুন।
                        @endif
                    </p>
                @else
                    <x-heroicon-o-information-circle class="h-5 w-5 shrink-0" />
                    <p>শেষবার তৈরির সময় কোনো active ক্লাসে active student ছিল না, তাই PDF তৈরি হয়নি।</p>
                @endif
            </div>
        @endif

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
            @foreach ($classes as $class)
                @php
                    $accent = \App\Support\ClassAccentColor::for($class->id);
                    $studentCount = $class->active_students_count;
                    $hasStudents = $studentCount > 0;
                @endphp

                <div
                    @class([
                        'flex flex-col overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10',
                        'transition-shadow duration-200 hover:shadow-lg' => $hasStudents,
                        'opacity-60' => ! $hasStudents,
                    ])
                >
                    {{-- Accent bar --}}
                    <div class="h-1.5" style="background-color:{{ $accent }}"></div>

                    {{-- Header --}}
                    <div class="flex items-center gap-2 px-3 pt-3 pb-2">
                        <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg"
                             style="background-color:{{ $accent }}22">
                            <x-heroicon-o-identification class="h-4 w-4" style="color:{{ $accent }}" />
                        </div>

                        <div class="min-w-0 flex-1">
                            <p class="truncate text-sm font-bold text-gray-900 dark:text-white">
                                {{ $class->name }}
                            </p>
                            <x-filament::badge
                                size="sm"
                                :color="$studentCount > 0 ? 'success' : 'gray'"
                            >
                                {{ $studentCount }} {{ Str::plural('student', $studentCount) }}
                            </x-filament::badge>
                        </div>
                    </div>

                    {{-- Footer --}}
                    <div class="mt-auto border-t border-gray-100 px-3 py-2 dark:border-gray-800">
                        @if ($hasStudents)
                            <div class="grid grid-cols-2 gap-2">
                                <x-filament::button
                                    tag="a"
                                    :href="route('student-id-cards.class.view', ['class' => $class->id])"
                                    target="_blank"
                                    icon="heroicon-o-eye"
                                    size="xs"
                                    color="gray"
                                >
                                    View
                                </x-filament::button>

                                <x-filament::button
                                    tag="a"
                                    :href="route('student-id-cards.class.download', ['class' => $class->id])"
                                    icon="heroicon-o-arrow-down-tray"
                                    size="xs"
                                >
                                    Download
                                </x-filament::button>
                            </div>

                            <x-filament::button
                                wire:click="mountAction('selectStudents', { class: {{ $class->id }} })"
                                icon="heroicon-o-check-circle"
                                size="xs"
                                :color="isset($selectedCountsByClass[$class->id]) ? 'success' : 'gray'"
                                class="mt-2 w-full"
                            >
                                Select Students{{ isset($selectedCountsByClass[$class->id]) ? " ({$selectedCountsByClass[$class->id]})" : '' }}
                            </x-filament::button>
                        @else
                            <p class="text-[11px] text-gray-500 dark:text-gray-400">No students yet</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        @include('filament.pages.partials.id-card-selection-bar')
    @endif
</x-filament-panels::page>
