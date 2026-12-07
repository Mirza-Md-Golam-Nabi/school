<?php

namespace App\Support\Sms;

final readonly class SmsSendResult
{
    /**
     * @param  bool  $isAccountError  The provider refused for an account-level reason (wrong API key, IP not whitelisted, no balance...), so every SMS through this vendor will fail.
     */
    public function __construct(
        public bool $isSuccessful,
        public ?string $messageId = null,
        public ?string $error = null,
        public ?string $responseCode = null,
        public bool $isAccountError = false,
    ) {}

    public static function success(?string $messageId = null, ?string $responseCode = null): self
    {
        return new self(true, $messageId, responseCode: $responseCode);
    }

    public static function failure(string $error, ?string $responseCode = null, bool $isAccountError = false): self
    {
        return new self(false, error: $error, responseCode: $responseCode, isAccountError: $isAccountError);
    }
}
