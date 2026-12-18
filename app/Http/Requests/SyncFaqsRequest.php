<?php

namespace App\Http\Requests;

use App\Enums\FaqAudience;
use App\Support\CentralSignature;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncFaqsRequest extends FormRequest
{
    /**
     * FAQs are written only by the central app (NextFusion). The signature
     * covers the raw body (X-Signature = HMAC-SHA256 of "{X-Timestamp}.{body}"),
     * so the list can't be altered on the way.
     */
    public function authorize(): bool
    {
        return CentralSignature::verify(
            $this->header('X-Timestamp'),
            $this->getContent(),
            $this->header('X-Signature'),
        );
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'faqs' => ['present', 'array'],
            'faqs.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'faqs.*.category' => ['required', 'string', 'max:255'],
            'faqs.*.question' => ['required', 'string', 'max:255'],
            'faqs.*.answer' => ['required', 'string', 'max:65000'],
            'faqs.*.audience' => ['required', Rule::enum(FaqAudience::class)],
            'faqs.*.sort_order' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return list<array{id: int, category: string, question: string, answer: string, audience: string, sort_order: int}>
     */
    public function faqs(): array
    {
        return collect($this->validated('faqs'))
            ->map(fn (array $faq): array => [
                'id' => (int) $faq['id'],
                'category' => $faq['category'],
                'question' => $faq['question'],
                'answer' => $faq['answer'],
                'audience' => $faq['audience'],
                'sort_order' => (int) $faq['sort_order'],
            ])
            ->values()
            ->all();
    }
}
