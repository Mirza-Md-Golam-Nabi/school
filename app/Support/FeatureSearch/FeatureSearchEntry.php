<?php

namespace App\Support\FeatureSearch;

use App\Enums\FeatureSearchEntryKind;

/**
 * One place in the admin panel the feature search can send the admin to: a
 * menu page, or a section, tab or button inside a page (its `target`, the
 * label the page highlights), a user-guide section with its steps, or a
 * student - with the words it answers to.
 */
final readonly class FeatureSearchEntry
{
    /**
     * @param  list<string>  $keywords  Other names it is known by, Bangla, English or Banglish.
     * @param  list<string>  $steps  A how-to's steps, as plain text.
     */
    public function __construct(
        public string $id,
        public FeatureSearchEntryKind $kind,
        public string $title,
        public string $breadcrumb,
        public string $url,
        public array $keywords = [],
        public ?string $description = null,
        public ?string $target = null,
        public array $steps = [],
        public ?string $menuPath = null,
        public ?string $guideUrl = null,
    ) {}

    /**
     * @return array{id: string, kind: string, group: string, title: string, breadcrumb: string, url: string, description: ?string, target: ?string, steps: list<string>, menuPath: ?string, guideUrl: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'group' => $this->kind->groupLabel(),
            'title' => $this->title,
            'breadcrumb' => $this->breadcrumb,
            'url' => $this->url,
            'description' => $this->description,
            'target' => $this->target,
            'steps' => $this->steps,
            'menuPath' => $this->menuPath,
            'guideUrl' => $this->guideUrl,
        ];
    }
}
