<x-filament::icon-button
    icon="heroicon-o-clipboard-document"
    color="gray"
    size="sm"
    class="ms-1 !inline-flex align-middle"
    :label="$label"
    :tooltip="$label"
    :x-on:click.prevent.stop="new \Illuminate\Support\HtmlString($script)"
/>
