<x-filament::section
    icon="heroicon-o-users"
    :heading="$listHeading"
    :description="$listDescription"
>
    @php
        $canEditPhotoPosition = $photoPage::canAccess();
    @endphp

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="flex-1">
            <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                <x-filament::input type="search" wire:model.live.debounce.300ms="employeeSearch" placeholder="নাম, পদবি বা ID দিয়ে খুঁজুন" />
            </x-filament::input.wrapper>
        </div>

        @if ($shownEmployees->isNotEmpty())
            <x-filament::button wire:click="selectShownEmployees" icon="heroicon-o-check-circle" size="sm" color="gray">
                Select All ({{ $shownEmployees->count() }})
            </x-filament::button>
        @endif
    </div>

    @if ($shownEmployees->isEmpty())
        <p class="text-sm text-gray-500 dark:text-gray-400">এই নামে কাউকে পাওয়া যায়নি।</p>
    @endif

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
        @foreach ($shownEmployees as $employee)
            @php
                $avatarUrl = $employee->user?->getFilamentAvatarUrl();
            @endphp

            <div
                wire:key="employee-id-card-{{ $employee->id }}"
                class="flex items-center gap-3 rounded-xl bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
            >
                <x-filament::input.checkbox
                    wire:model.live="selectedIds"
                    :value="$employee->id"
                    :aria-label="'Select '.$employee->user?->name"
                />

                @if ($avatarUrl)
                    <img src="{{ $avatarUrl }}" alt="" class="h-10 w-10 shrink-0 rounded-full object-cover">
                @else
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-gray-100 dark:bg-gray-800">
                        <x-heroicon-o-user class="h-5 w-5 text-gray-400" />
                    </div>
                @endif

                <div class="min-w-0 flex-1">
                    <p class="truncate text-xs font-bold text-gray-900 sm:text-sm dark:text-white">{{ $employee->user?->name }}</p>
                    <p class="truncate text-xs text-gray-500 dark:text-gray-400">
                        {{ $employee->designation ?: '-' }}
                        @unless ($avatarUrl)
                            · <span class="text-warning-600 dark:text-warning-400">No photo</span>
                        @endunless
                    </p>
                </div>

                <x-filament::dropdown placement="bottom-end">
                    <x-slot name="trigger">
                        <x-filament::icon-button
                            icon="heroicon-m-ellipsis-vertical"
                            size="sm"
                            color="gray"
                            label="আরও অপশন"
                        />
                    </x-slot>

                    <x-filament::dropdown.list>
                        <x-filament::dropdown.list.item
                            tag="a"
                            :href="route($cardRoute, [$employee])"
                            target="_blank"
                            icon="heroicon-o-eye"
                        >
                            View
                        </x-filament::dropdown.list.item>

                        @if ($canEditPhotoPosition && $avatarUrl)
                            <x-filament::dropdown.list.item
                                tag="a"
                                :href="$photoPage::getUrlForProfile($employee)"
                                icon="heroicon-o-viewfinder-circle"
                            >
                                ছবির পজিশন
                            </x-filament::dropdown.list.item>
                        @endif
                    </x-filament::dropdown.list>
                </x-filament::dropdown>
            </div>
        @endforeach
    </div>
</x-filament::section>
