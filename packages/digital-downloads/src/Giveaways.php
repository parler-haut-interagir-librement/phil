<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads;

use DateInterval;
use DateTimeImmutable;
use Phil\DigitalDownloads\Contract\Catalog;
use Phil\DigitalDownloads\Contract\ClaimStore;
use Phil\DigitalDownloads\Exception\InvalidDownload;
use Psr\Clock\ClockInterface;
use SensitiveParameter;

/**
 * Gives a free product against an address, by double opt-in: the request sends a secret link to the address, and
 * only opening it grants the product, so that nobody receives files, or the emails that follow, for an address that is
 * not theirs.
 *
 * The right a giveaway grants is an `Entitlement` like a sale's, under an order of its own to the address
 * (`orderOf()`): asking again for the same product grants it once, and `Downloads::revokeOrder()` of that order takes
 * back every free product of the address.
 */
final readonly class Giveaways
{
    public const int MIN_LIFETIME = 600;

    public const int MAX_LIFETIME = 604_800;

    /** How long a request waits before the same address may ask again for the same product, in seconds. */
    public const int RESEND_AFTER = 60;

    /**
     * @param int $lifetime how long a confirmation link works, in seconds, from 600 to 604 800
     */
    public function __construct(
        private Downloads $downloads,
        private Catalog $catalog,
        private ClaimStore $claims,
        private ClockInterface $clock,
        private int $lifetime = 86_400,
    ) {
        if ($lifetime < self::MIN_LIFETIME || $lifetime > self::MAX_LIFETIME) {
            throw InvalidDownload::because(\sprintf('A confirmation link works for %d to %d seconds.', self::MIN_LIFETIME, self::MAX_LIFETIME));
        }
    }

    /**
     * The order under which an address holds its free products: `free:` and 32 hexadecimal characters of the SHA-256
     * of the address, which the PDF stamp shows rather than the address twice.
     */
    public static function orderOf(string $email): string
    {
        return 'free:'.substr(hash('sha256', Email::normalize($email)), 0, 32);
    }

    /**
     * The free product, if the catalogue gives it.
     */
    public function product(string $id): ?Product
    {
        $product = $this->catalog->product($id);

        return $product instanceof Product && $product->free ? $product : null;
    }

    /**
     * Records the address's request for the free product, and returns the secret the application puts in the address
     * of the confirmation link it sends there; `null` when the same address asked for the same product less than a
     * minute ago, so that a form sent again does not flood a mailbox. A new request ends the previous one's link.
     *
     * @throws InvalidDownload when the catalogue gives no such free product, or the address is malformed
     */
    public function request(string $email, string $product): ?string
    {
        $email = Email::normalize($email);

        if (!$this->product(Identifier::check($product, 'a product')) instanceof Product) {
            throw InvalidDownload::because(\sprintf('The catalogue gives no free product %s.', $product));
        }

        $now = $this->clock->now();
        $pending = $this->claims->pending($email, $product);

        if ($pending instanceof Claim && $pending->requestedAt > $now->sub(new DateInterval('PT'.self::RESEND_AFTER.'S'))) {
            return null;
        }

        $secret = sodium_bin2base64(random_bytes(32), \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        $this->claims->save(new Claim($email, $product, hash('sha256', $secret), $now));

        return $secret;
    }

    /**
     * Forgets the request of this secret, whose confirmation link could not be sent: the address may ask again at once,
     * without waiting the minute `request()` keeps between two links.
     */
    public function withdraw(#[SensitiveParameter] string $secret): void
    {
        $this->claims->take(hash('sha256', $secret));
    }

    /**
     * The request of this secret while its link works, to show what it gives before it is confirmed; `null` for an
     * unknown, used or expired link.
     */
    public function claim(#[SensitiveParameter] string $secret): ?Claim
    {
        $claim = $this->claims->find(hash('sha256', $secret));

        return $claim instanceof Claim && $this->isLive($claim) ? $claim : null;
    }

    /**
     * Confirms the request of this secret and grants its product to the address; `null` for an unknown, used or
     * expired link, or a product no longer given. The link works once.
     *
     * @param string|null $name the name stamped on the product's PDF; the address when `null`
     */
    public function confirm(#[SensitiveParameter] string $secret, ?string $name = null): ?Entitlement
    {
        $claim = $this->claims->take(hash('sha256', $secret));

        if (!$claim instanceof Claim || !$this->isLive($claim) || !$this->product($claim->product) instanceof Product) {
            return null;
        }

        return $this->downloads->grant(self::orderOf($claim->email), $claim->email, $claim->product, $name);
    }

    /**
     * Removes the requests whose link has expired, never confirmed: run it every day, so that an address that never
     * confirmed is not kept.
     *
     * @return int how many were removed
     */
    public function purge(): int
    {
        return $this->claims->purge($this->expiry());
    }

    private function isLive(Claim $claim): bool
    {
        return $claim->requestedAt >= $this->expiry();
    }

    private function expiry(): DateTimeImmutable
    {
        return $this->clock->now()->sub(new DateInterval('PT'.$this->lifetime.'S'));
    }
}
