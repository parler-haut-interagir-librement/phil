<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Apple;

use LogicException;
use Phil\WalletPasses\Exception\InvalidIdentity;
use SensitiveParameter;

/**
 * The token each pass proves itself with to `UpdateService`, derived from a secret, the pass type and the serial number.
 *
 * Every version of a pass must hold the same token, so a hash of it would not be enough: the application keeps the name
 * of the secret beside the pass, and the token is made again. The first secret signs the new passes; the others keep the
 * passes already given working. A secret that leaked is removed: its passes stop updating, and are to be given again.
 */
final readonly class AuthenticationTokens
{
    private const string PURPOSE = 'phil/wallet-passes apple update v1';

    /** @var non-empty-array<string, string> */
    private array $secrets;

    /**
     * @param array<array-key, string> $secrets each secret of 32 bytes or more by its name, the current one first
     *
     * @throws InvalidIdentity when there is no secret, or one is too short or badly named
     */
    public function __construct(#[SensitiveParameter] array $secrets)
    {
        if ([] === $secrets) {
            throw InvalidIdentity::because('The tokens of the passes need a secret.');
        }

        $checked = [];

        foreach ($secrets as $name => $secret) {
            // PHP turns a name of digits into an integer: a letter comes first.
            if (!\is_string($name) || 1 !== preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,63}$/D', $name)) {
                throw InvalidIdentity::because('The name of a secret has 1 to 64 letters, digits, dots, hyphens or underscores, a letter first.');
            }

            if (\strlen($secret) < 32) {
                throw InvalidIdentity::because('A secret for the tokens of the passes has 32 bytes or more.');
            }

            $checked[$name] = $secret;
        }

        $this->secrets = $checked;
    }

    /**
     * The name to keep beside a new pass.
     */
    public function currentKey(): string
    {
        return array_key_first($this->secrets);
    }

    /**
     * @throws InvalidIdentity when the secret of this name was removed
     */
    public function tokenFor(string $passType, string $serial, string $key): string
    {
        if (!isset($this->secrets[$key])) {
            throw InvalidIdentity::because('The secret this pass was made with is no longer there: give a new pass.');
        }

        // No pass type nor serial number holds a line feed: two passes never give the same text.
        return hash_hmac('sha256', self::PURPOSE."\n".$passType."\n".$serial, $this->secrets[$key]);
    }

    public function matches(#[SensitiveParameter] string $presented, string $passType, string $serial, string $key): bool
    {
        return isset($this->secrets[$key]) && hash_equals($this->tokenFor($passType, $serial, $key), $presented);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['secrets' => array_fill_keys(array_keys($this->secrets), '(hidden)')];
    }

    /**
     * @return never
     */
    public function __serialize(): array
    {
        throw new LogicException('The secrets of the tokens are not serialized: keep them where the application keeps secrets.');
    }
}
