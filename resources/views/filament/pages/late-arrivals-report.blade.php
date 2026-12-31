<x-filament-panels::page>
    <x-filament::tabs>
        @foreach ($this::lateViewPages() as $label => $page)
            <x-filament::tabs.item tag="a" :href="$page::getUrl()" :active="$this instanceof $page">
                {{ $label }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    {{ $this->table }}
</x-filament-panels::page>
