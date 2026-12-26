<?php

namespace App\Http\Requests;

use Filament\Facades\Filament;
use Illuminate\Foundation\Http\FormRequest;

class PrintIdCardsRequest extends FormRequest
{
    /**
     * The PDF is built while the browser waits, so one request is capped.
     */
    public const MAX_CARDS = 200;

    /**
     * Cards carry phone numbers and addresses, so only people who run the
     * school from the admin panel may print other people's cards. Which kind
     * of profile they may see is checked by the route's permission.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->canAccessPanel(Filament::getPanel('admin'));
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'ids' => ['sometimes', 'required', 'array', 'min:1', 'max:'.self::MAX_CARDS],
            'ids.*' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * The profiles picked on the page, or null when no selection was sent.
     *
     * @return array<int, int>|null
     */
    public function selectedIds(): ?array
    {
        $ids = $this->validated('ids');

        return $ids === null ? null : array_map(intval(...), array_values($ids));
    }
}
