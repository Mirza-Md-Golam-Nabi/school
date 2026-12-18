<?php

namespace App\Models;

use App\Enums\FaqAudience;
use Database\Factories\FaqFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * A frequently asked question with its answer. Written only in the central
 * app (NextFusion) and copied to every school - no one edits it here.
 */
class Faq extends Model
{
    /** @use HasFactory<FaqFactory> */
    use HasFactory;

    protected $fillable = [
        'central_id',
        'category',
        'question',
        'answer',
        'audience',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'central_id' => 'integer',
            'audience' => FaqAudience::class,
            'sort_order' => 'integer',
        ];
    }

    /**
     * Only the FAQs written for this audience.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forAudience(Builder $query, FaqAudience $audience): void
    {
        $query->where('audience', $audience);
    }

    /**
     * Questions whose question, answer or category contains the search text.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function matching(Builder $query, ?string $search): void
    {
        $search = trim((string) $search);

        if ($search === '') {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->where('question', 'like', "%{$search}%")
            ->orWhere('answer', 'like', "%{$search}%")
            ->orWhere('category', 'like', "%{$search}%"));
    }

    /**
     * The answer (Markdown) as HTML. Raw HTML inside it is escaped and unsafe
     * links are dropped, so the central text can't inject markup.
     */
    public function answerHtml(): HtmlString
    {
        return new HtmlString(Str::markdown($this->answer, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]));
    }
}
