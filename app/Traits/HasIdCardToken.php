<?php

namespace App\Traits;

use Filament\Facades\Filament;
use Illuminate\Support\Str;

/**
 * For profile models that get a printed ID card (student, teacher, staff):
 * each profile holds one secret token, and the card's QR code opens the
 * public verification page for it. The token outlives reprints, so a card
 * printed years ago still scans - until the school reissues it after a card
 * is lost, which voids every card printed before.
 *
 * The same QR also leads the card holder to their panel's login page with
 * their login ID already typed in, so the school never has to tell anyone the
 * website address - they only type the password.
 *
 * @property string|null $id_card_token
 */
trait HasIdCardToken
{
    public static function bootHasIdCardToken(): void
    {
        static::creating(function (self $profile): void {
            $profile->id_card_token ??= static::newIdCardToken();
        });
    }

    /**
     * A short, unguessable token - short so the QR stays sparse enough to
     * scan from a small printed card.
     */
    public static function newIdCardToken(): string
    {
        return Str::random(16);
    }

    /**
     * The public page the card's QR code opens, or null for a profile
     * without a token (e.g. an unsaved sample).
     */
    public function idCardVerificationUrl(): ?string
    {
        return filled($this->id_card_token)
            ? route('id-cards.verify', ['token' => $this->id_card_token])
            : null;
    }

    /**
     * The id of the Filament panel this card's holder logs in to, or null when
     * the card should not offer a login button.
     */
    abstract public function idCardLoginPanelId(): ?string;

    /**
     * What the holder types in the login page's first field (Student ID or email).
     */
    abstract public function idCardLoginIdentifier(): ?string;

    /**
     * The panel login page the verification page's "log in" button opens, or
     * null when the card is void, the account is switched off, or this kind
     * of card offers no login. The token - not the login ID - goes in the
     * link, so reissuing a lost card also kills its login link.
     */
    public function idCardLoginUrl(): ?string
    {
        $panelId = $this->idCardLoginPanelId();

        if ($panelId === null || blank($this->id_card_token) || $this->trashed() || ! $this->user?->isActive()) {
            return null;
        }

        return Filament::getPanel($panelId)->getLoginUrl(['card' => $this->id_card_token]);
    }

    /**
     * The login ID to pre-fill for a card token from a login link, or null for
     * an unknown, reissued or removed card, or a switched-off account.
     */
    public static function loginIdentifierForIdCardToken(mixed $token): ?string
    {
        if (! is_string($token) || ! preg_match('/^[A-Za-z0-9]{1,32}$/', $token)) {
            return null;
        }

        $profile = static::query()->where('id_card_token', $token)->first();

        if ($profile === null || $profile->idCardLoginPanelId() === null || ! $profile->user?->isActive()) {
            return null;
        }

        return $profile->idCardLoginIdentifier();
    }

    /**
     * Give the profile a new token: cards printed before stop verifying and
     * the next printed card carries the new QR.
     */
    public function reissueIdCardToken(): void
    {
        $this->forceFill(['id_card_token' => static::newIdCardToken()])->saveQuietly();
    }

    /**
     * The profile whose card carries this token, including profiles that were
     * deleted - so a removed person's card says "no longer here" rather than
     * looking forged.
     */
    public static function findByIdCardToken(string $token): ?static
    {
        return static::query()->withTrashed()->where('id_card_token', $token)->first();
    }
}
