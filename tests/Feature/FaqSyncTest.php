<?php

use App\Enums\FaqAudience;
use App\Models\Faq;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['central.school_id' => 'school-42', 'central.secret' => 'test-secret']);
});

/**
 * Send the FAQ list exactly the way the central app does: the raw JSON body
 * signed together with the timestamp.
 *
 * @param  array<string, mixed>  $payload
 */
function postFaqs(array $payload, string $secret = 'test-secret', ?string $signedBody = null): TestResponse
{
    $body = json_encode($payload);
    $timestamp = (string) now()->timestamp;

    return test()->call('POST', route('api.central.faqs'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_TIMESTAMP' => $timestamp,
        'HTTP_X_SIGNATURE' => hash_hmac('sha256', $timestamp.'.'.($signedBody ?? $body), $secret),
    ], content: $body);
}

/**
 * @return array{id: int, category: string, question: string, answer: string, audience: string, sort_order: int}
 */
function centralFaq(int $id, array $overrides = []): array
{
    return [
        'id' => $id,
        'category' => 'মার্কস এন্ট্রি',
        'question' => "Question {$id}?",
        'answer' => "Answer {$id}",
        'audience' => 'teacher',
        'sort_order' => $id,
        ...$overrides,
    ];
}

it('makes the school FAQ an exact copy of the central list', function () {
    $kept = Faq::factory()->create(['central_id' => 1, 'question' => 'Old question?']);
    $removed = Faq::factory()->create(['central_id' => 99]);

    postFaqs(['faqs' => [
        centralFaq(1, ['question' => 'New question?']),
        centralFaq(2, ['audience' => 'admin', 'category' => 'ফি']),
    ]])->assertOk()->assertJson(['synced' => 2]);

    expect(Faq::count())->toBe(2)
        ->and($kept->fresh()->question)->toBe('New question?')
        ->and(Faq::whereKey($removed->id)->exists())->toBeFalse()
        ->and(Faq::where('central_id', 2)->sole()->audience)->toBe(FaqAudience::Admin);
});

it('empties the school FAQ when the central list is empty', function () {
    Faq::factory()->count(3)->create();

    postFaqs(['faqs' => []])->assertOk()->assertJson(['synced' => 0]);

    expect(Faq::count())->toBe(0);
});

it('rejects a list that is not signed with this school secret', function () {
    Faq::factory()->create();

    postFaqs(['faqs' => []], secret: 'wrong-secret')->assertForbidden();
    postFaqs(['faqs' => []], signedBody: json_encode(['faqs' => [centralFaq(1)]]))->assertForbidden();

    expect(Faq::count())->toBe(1);
});

it('rejects an unusable list without touching the existing FAQ', function (array $payload, string $error) {
    Faq::factory()->create();

    postFaqs($payload)->assertUnprocessable()->assertJsonValidationErrors($error);

    expect(Faq::count())->toBe(1);
})->with([
    'no list' => [[], 'faqs'],
    'unknown audience' => [['faqs' => [centralFaq(1, ['audience' => 'student'])]], 'faqs.0.audience'],
    'no question' => [['faqs' => [centralFaq(1, ['question' => ''])]], 'faqs.0.question'],
    'same id twice' => [['faqs' => [centralFaq(1), centralFaq(1)]], 'faqs.0.id'],
]);
