<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application;

use DateTimeImmutable;
use Phil\IdentityProviderBundle\Domain\Contract\LinkTokenRepository;
use Phil\IdentityProviderBundle\Domain\Encoding\Base64Url;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Model\Link\LinkToken;
use Psr\Clock\ClockInterface;
use SensitiveParameter;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\Security\Core\Signature\Exception\ExpiredSignatureException;
use Symfony\Component\Security\Core\Signature\Exception\InvalidSignatureException;
use Symfony\Component\Security\Core\Signature\SignatureHasher;

/**
 * The signatures of the links sent by email, through the `SignatureHasher` of Symfony Security, the one its login
 * links use: an HMAC over the account, the expiry and properties of the account, under a secret of its own for each
 * purpose. A link that verifies an address is signed over the address and when it was verified; a link that confirms a
 * change of address over the address, the one that waits and when the password was last changed — not its hash, which a
 * sign-in may compute again —, so that a new password ends it; a link that resets a password over the address it was
 * sent to, the hash and when it was last changed — so that a link still out at a former address stops working once the
 * address changes. Each one stops working once used.
 *
 * In the signed mode, the default, nothing is stored: a link works until it expires or the properties it was signed
 * over change. In the stored mode — with a `LinkTokenRepository` — the link carries a random token instead, and the
 * store keeps its keyed hash with the account, the purpose, the expiry and the signature of the properties as a
 * fingerprint: the link also stops working once consumed or revoked, and a copy of the store tells nothing that opens
 * an account.
 *
 * The links made under a former secret work until they expire; no link is made under one.
 */
final readonly class SignedLinks
{
    public const string VERIFY = 'verify';

    public const string RESET = 'reset';

    public const string CHANGE = 'change';

    public const int TOKEN_BYTES = 32;

    private const array PROPERTIES = [self::VERIFY => ['email', 'emailVerifiedAt'], self::RESET => ['email', 'password', 'passwordChangedAt'], self::CHANGE => ['email', 'pendingEmail', 'passwordChangedAt']];

    /** @var non-empty-list<string> the current secret first */
    private array $secrets;

    /**
     * @param list<string> $previousSecrets the secrets the current one replaced
     */
    public function __construct(
        #[SensitiveParameter]
        string $secret,
        private ClockInterface $clock,
        private int $verifyLifetime = 86_400,
        private int $resetLifetime = 3_600,
        private ?LinkTokenRepository $tokens = null,
        #[SensitiveParameter]
        array $previousSecrets = [],
    ) {
        $this->secrets = [$secret, ...FormerSecrets::checked($previousSecrets)];
    }

    /**
     * Whether the links carry a stored token rather than a signature.
     */
    public function isStored(): bool
    {
        return $this->tokens instanceof LinkTokenRepository;
    }

    /**
     * The expiry and the signature of a link of the purpose; in the stored mode, the signature is the token.
     *
     * @return array{expires: int, signature: string}
     */
    public function sign(string $purpose, Account $account): array
    {
        $now = $this->clock->now();
        $expires = $now->getTimestamp() + (self::RESET === $purpose ? $this->resetLifetime : $this->verifyLifetime);
        $signature = $this->hasher($purpose, $this->secrets[0])->computeSignatureHash(new AccountUser($account), $expires);

        if (!$this->tokens instanceof LinkTokenRepository) {
            return ['expires' => $expires, 'signature' => $signature];
        }

        $token = Base64Url::encode(random_bytes(self::TOKEN_BYTES));
        $this->tokens->save(LinkToken::issue($this->tokenId($token, $this->secrets[0]), $account->id(), $purpose, $signature, new DateTimeImmutable('@'.$expires), $now));

        return ['expires' => $expires, 'signature' => $token];
    }

    /**
     * Whether a link of the purpose is still valid for the account.
     */
    public function verify(string $purpose, Account $account, int $expires, string $signature): bool
    {
        if ($expires < $this->clock->now()->getTimestamp()) {
            return false;
        }

        return array_any($this->secrets, fn (string $secret): bool => $this->verifyUnder($secret, $purpose, $account, $expires, $signature));
    }

    /**
     * Uses a link up: in the stored mode, its token is removed, once; in the signed mode, the change the link leads to
     * is what ends it.
     *
     * @return bool false when another use of the link came first
     */
    public function consume(string $signature): bool
    {
        $tokens = $this->tokens;

        return !$tokens instanceof LinkTokenRepository || array_any($this->secrets, fn (string $secret): bool => $tokens->consume($this->tokenId($signature, $secret)));
    }

    /**
     * Revokes the links of an account still out, of one purpose or all of them; nothing in the signed mode.
     *
     * @return int how many were revoked
     */
    public function revoke(Account $account, ?string $purpose = null): int
    {
        return $this->tokens?->revoke($account->id(), $purpose) ?? 0;
    }

    private function verifyUnder(#[SensitiveParameter] string $secret, string $purpose, Account $account, int $expires, string $signature): bool
    {
        if ($this->tokens instanceof LinkTokenRepository) {
            $token = $this->tokens->get($this->tokenId($signature, $secret));

            if (!$token instanceof LinkToken || $token->accountId() !== $account->id() || $token->purpose() !== $purpose || $token->expiresAt()->getTimestamp() !== $expires) {
                return false;
            }

            $signature = $token->fingerprint();
        }

        try {
            $this->hasher($purpose, $secret)->verifySignatureHash(new AccountUser($account), $expires, $signature);
        } catch (InvalidSignatureException|ExpiredSignatureException) {
            return false;
        }

        return true;
    }

    /**
     * The keyed hash a token is stored under.
     */
    private function tokenId(string $token, #[SensitiveParameter] string $secret): string
    {
        // The inner HMAC derives the key of this use from the secret under a label of its own.
        return hash_hmac('sha256', $token, hash_hmac('sha256', 'phil_identity_provider.link_token', $secret)); // @phpstan-ignore phil.hmacSecretKey (labelled derivation; the stored tokens are kept under it)
    }

    private function hasher(string $purpose, #[SensitiveParameter] string $secret): SignatureHasher
    {
        // The key of each purpose is derived from the secret under a label of its own.
        return new SignatureHasher(PropertyAccess::createPropertyAccessor(), self::PROPERTIES[$purpose] ?? self::PROPERTIES[self::VERIFY], hash_hmac('sha256', 'phil_identity_provider.'.$purpose, $secret)); // @phpstan-ignore phil.hmacSecretKey (labelled derivation, one key per purpose)
    }
}
