<?php

declare(strict_types=1);

namespace Phil\FormsBundle\Application;

use InvalidArgumentException;
use Override;
use Phil\FormsBundle\Domain\Subject\EmailDigester;
use Phil\FormsBundle\Domain\Subject\PreviousEmailDigests;
use SensitiveParameter;

/**
 * HMAC-SHA256 of the address trimmed and lower-cased, in hexadecimal: the same address however written gives the
 * same digest, and without the key no address can be tried against the digests kept. The key is derived from the
 * secret given by HKDF-SHA256 under `USAGE`, so that the digests of the forms never match the pseudonyms another
 * usage of the same secret keeps for the same address.
 *
 * No algorithm prefix, unlike the sealed formats (DM-1): a digest is a lookup pseudonym compared for equality, and a
 * new algorithm means recomputing every digest under it, not reading the old ones beside it. A replaced secret is read:
 * the digests under it name entries whose addresses are no longer known in clear to recompute them.
 */
final readonly class HmacEmailDigester implements EmailDigester, PreviousEmailDigests
{
    public const string USAGE = 'phil_forms.email_digest';

    /** How many replaced secrets are read. */
    public const int MAX_PREVIOUS = 7;

    private string $key;

    /** @var list<string> */
    private array $previousKeys;

    /**
     * @param list<string> $previousSecrets the secrets `$secret` replaced, newest first
     */
    public function __construct(
        #[SensitiveParameter]
        string $secret,
        #[SensitiveParameter]
        array $previousSecrets = [],
    ) {
        if (\in_array('', [$secret, ...$previousSecrets], true)) {
            throw new InvalidArgumentException('The key of the email digests cannot be empty.');
        }

        $this->key = $this->derive($secret);
        $this->previousKeys = array_map($this->derive(...), $previousSecrets);
    }

    #[Override]
    public function digest(string $email): string
    {
        return self::under($this->key, $email);
    }

    #[Override]
    public function previous(string $email): array
    {
        return array_map(static fn (string $key): string => self::under($key, $email), $this->previousKeys);
    }

    private function derive(#[SensitiveParameter] string $secret): string
    {
        return hash_hkdf('sha256', $secret, 32, self::USAGE);
    }

    private static function under(#[SensitiveParameter] string $key, string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), $key);
    }
}
