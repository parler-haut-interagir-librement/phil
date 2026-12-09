<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp;

use InvalidArgumentException;

/**
 * An action that needs a passkey confirmation first: its name, the parameters that make it this action and not
 * another — the site to delete, the new address —, and how fresh the confirmation must be.
 *
 * The challenge carries a SHA-256 digest of the name and the parameters, so a confirmation answers this action only:
 * it cannot be spent on another action, nor on the same action with other parameters. `maxAge` is the seconds a
 * confirmation stays good for the action; `0` asks for a confirmation for each use, which `StepUp::spend()` uses up
 * and which lapses after `ONCE_WINDOW` seconds if never spent.
 */
final readonly class SensitiveAction
{
    /** The seconds a confirmation for each use waits for the action to happen. */
    public const int ONCE_WINDOW = 120;

    public const int MAX_AGE = 86_400;

    /** @var array<string, bool|float|int|string|null> */
    public array $parameters;

    /**
     * @param string       $name       a name in lower case, dots, dashes and underscores, such as `site.delete`
     * @param array<mixed> $parameters what makes this action and not another, in any order: names, which PHP must
     *                                 not have turned into integer keys, mapped to scalar values or null
     * @param int          $maxAge     the seconds a confirmation stays good, `0` for one confirmation for each use
     */
    public function __construct(
        public string $name,
        array $parameters = [],
        public int $maxAge = 0,
    ) {
        if (1 !== preg_match('/^[a-z0-9][a-z0-9._-]{0,127}$/D', $name)) {
            throw new InvalidArgumentException('An action name is 1 to 128 characters of lower-case letters, digits, dots, dashes and underscores.');
        }

        $checked = [];

        foreach ($parameters as $key => $value) {
            if (!\is_string($key) || (null !== $value && !\is_scalar($value)) || (\is_float($value) && !is_finite($value))) {
                throw new InvalidArgumentException('The parameters of an action map names to scalar values or null, finite numbers only.');
            }

            $checked[$key] = $value;
        }

        $this->parameters = $checked;

        if ($maxAge < 0 || $maxAge > self::MAX_AGE) {
            throw new InvalidArgumentException(\sprintf('The freshness of a confirmation is 0 to %d seconds.', self::MAX_AGE));
        }
    }

    /**
     * The SHA-256 digest of the name and the parameters, sorted by name: the same action gives the same digest
     * whatever the order its parameters were written in.
     */
    public function digest(): string
    {
        $parameters = $this->parameters;
        ksort($parameters, \SORT_STRING);

        return hash('sha256', "phil/webauthn-step-up\x00".$this->name."\x00".json_encode($parameters, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE), true);
    }

    /**
     * Whether a confirmation made at the first time is still good at the second, both Unix timestamps.
     */
    public function isFresh(int $confirmedAt, int $now): bool
    {
        $age = $now - $confirmedAt;

        return $age >= 0 && $age <= (0 === $this->maxAge ? self::ONCE_WINDOW : $this->maxAge);
    }
}
