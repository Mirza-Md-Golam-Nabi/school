<?php

namespace App\Filament\Concerns;

use App\Enums\FaqAudience;
use App\Models\Faq;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The read-only FAQ page shared by the admin and teacher panels: search,
 * a category filter, and the questions grouped by category. Each panel
 * decides which audience it shows.
 */
trait ListsFaqs
{
    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    /**
     * The audience whose FAQs this page shows, or null for every FAQ.
     */
    abstract protected function faqAudience(): ?FaqAudience;

    /**
     * @return Builder<Faq>
     */
    protected function faqQuery(): Builder
    {
        $audience = $this->faqAudience();

        return Faq::query()->when($audience, fn (Builder $query) => $query->forAudience($audience));
    }

    /**
     * Every category this page has questions in, for the filter.
     *
     * @return list<string>
     */
    #[Computed]
    public function categories(): array
    {
        return $this->faqQuery()
            ->select('category')
            ->selectRaw('MIN(sort_order) as first_sort_order')
            ->groupBy('category')
            ->orderBy('first_sort_order')
            ->orderBy('category')
            ->pluck('category')
            ->all();
    }

    /**
     * The matching questions, grouped by category in the order set centrally.
     *
     * @return Collection<string, Collection<int, Faq>>
     */
    #[Computed]
    public function groupedFaqs(): Collection
    {
        return $this->faqQuery()
            ->matching($this->search)
            ->when($this->category !== '', fn (Builder $query) => $query->where('category', $this->category))
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('category');
    }

    /**
     * A page that shows every audience labels each question with its audience.
     */
    public function showsAudienceBadge(): bool
    {
        return $this->faqAudience() === null;
    }

    public function filterCategory(string $category): void
    {
        $this->category = $this->category === $category ? '' : $category;
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->category = '';
    }
}
