{{-- Inside the page header's <p>, so only inline elements here. --}}
<span class="flex flex-wrap items-center gap-2">
    <span class="text-sm font-medium">Routine In-charges:</span>

    @forelse ($names as $teacherId => $name)
        <x-filament::badge color="success" icon="heroicon-m-user" wire:key="routine-incharge-{{ $teacherId }}">
            {{ $name }}

            <x-slot
                name="deleteButton"
                label="Remove {{ $name }}"
                title="Remove"
                wire:click="mountAction('removeRoutineIncharge', { teacherId: {{ $teacherId }} })"
            ></x-slot>
        </x-filament::badge>
    @empty
        <x-filament::badge color="gray">None assigned yet</x-filament::badge>
    @endforelse
</span>
