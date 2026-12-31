<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application;

use Phil\Ddd\Exception\InvalidValue;
use SensitiveParameter;

/**
 * The secrets the current one replaced, `previous_secrets` of the configuration: they open what was made under them and
 * sign nothing. They are checked when a service is made, once the environment gives their values.
 *
 * @internal
 */
final class FormerSecrets
{
    /** How many former secrets are accepted at most. */
    public const int MAX = 7;

    public const int MIN_LENGTH = 32;

    private function __construct()
    {
    }

    /**
     * @param list<string> $secrets
     *
     * @return list<string>
     *
     * @throws InvalidValue when one is shorter than 32 bytes
     */
    public static function checked(#[SensitiveParameter] array $secrets): array
    {
        foreach ($secrets as $secret) {
            if (\strlen($secret) < self::MIN_LENGTH) {
                throw InvalidValue::because(\sprintf('A former secret of the identity provider holds at least %d bytes.', self::MIN_LENGTH));
            }
        }

        return $secrets;
    }
}
