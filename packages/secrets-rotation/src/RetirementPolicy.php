<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

use DateInterval;
use DateTimeImmutable;

/**
 * When a previous key leaves its ring: at once, after a window — at least the life of the longest token it signed —,
 * once what it encrypted is encrypted again, or never, for a keyed lookup list.
 */
final readonly class RetirementPolicy
{
    /**
     * @param ?DateInterval $window from the demotion of a previous key to its retirement; null when it is kept forever
     */
    private function __construct(
        public RetirementKind $kind,
        public ?DateInterval $window,
    ) {
    }

    /**
     * Retired as soon as it is replaced: nothing it signed outlives the rotation.
     */
    public static function immediately(): self
    {
        return new self(RetirementKind::Immediately, new DateInterval('PT0S'));
    }

    /**
     * Retired once the window has passed since it was replaced: 90 days for a remember-me cookie that is not renewed on
     * use, the life of a signed link, of a password reset token.
     */
    public static function after(DateInterval $window): self
    {
        Interval::checkNotNegative($window, 'the retirement window');

        return new self(RetirementKind::After, $window);
    }

    /**
     * Retired once the window has passed and the application has encrypted again everything it encrypted, such as
     * TOTP seeds: the secret's RewrapProgressInterface reads what remains.
     */
    public static function afterRewrap(?DateInterval $window = null): self
    {
        $window ??= new DateInterval('PT0S');
        Interval::checkNotNegative($window, 'the retirement window');

        return new self(RetirementKind::AfterRewrap, $window);
    }

    /**
     * Never retired: a keyed lookup list — deleted addresses, burned pseudonyms — is searched under every key it ever
     * held.
     */
    public static function forever(): self
    {
        return new self(RetirementKind::Forever, null);
    }

    /**
     * When the window of this previous key ends, counted from its demotion; null when it is kept forever.
     */
    public function windowEndsAt(Key $previous): ?DateTimeImmutable
    {
        return $this->window instanceof DateInterval ? $previous->since()->add($this->window) : null;
    }
}
