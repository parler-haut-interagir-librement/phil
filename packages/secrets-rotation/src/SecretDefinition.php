<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

use DateInterval;
use DateTimeImmutable;
use Phil\SecretsRotation\Contract\KeyTesterInterface;
use Phil\SecretsRotation\Contract\RewrapProgressInterface;
use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Generator\GeneratorInterface;
use Phil\SecretsRotation\Generator\RandomBytes;

/**
 * One secret of the application, declared once: when its previous keys retire, how often it rotates, how long a staged
 * key takes to reach every instance, how its material is made, what a rotation breaks, and who checks a key before it
 * signs.
 */
final readonly class SecretDefinition
{
    /** A name that is also a file name: lower-case letters, digits, dots, dashes and underscores, 64 at most. */
    public const string NAME_PATTERN = '/^[a-z0-9][a-z0-9._-]{0,63}$/D';

    public const int MAX_IMPACT_LENGTH = 1000;

    public DateInterval $propagation;

    public GeneratorInterface $generator;

    /**
     * @param ?DateInterval            $maxAge      the age past which a rotation is due; null rotates on demand or on
     *                                              compromise only
     * @param ?DateInterval            $propagation how long a staged key takes to reach every instance before one
     *                                              signs with it; none by default
     * @param string                   $impact      what a rotation breaks, for the person who runs it
     * @param bool                     $placement   whether a created key waits for a person to place it — with a
     *                                              provider, in a vault — before it is staged
     * @param list<KeyTesterInterface> $testers
     */
    public function __construct(
        public string $name,
        public RetirementPolicy $retirement,
        public ?DateInterval $maxAge = null,
        ?DateInterval $propagation = null,
        ?GeneratorInterface $generator = null,
        public string $impact = '',
        public bool $placement = false,
        public array $testers = [],
        public ?RewrapProgressInterface $rewrap = null,
    ) {
        self::checkName($name);
        $this->propagation = $propagation ?? new DateInterval('PT0S');
        $this->generator = $generator ?? new RandomBytes();

        if ($maxAge instanceof DateInterval) {
            Interval::checkPositive($maxAge, \sprintf('the maximal age of secret "%s"', $name));
        }

        Interval::checkNotNegative($this->propagation, \sprintf('the propagation delay of secret "%s"', $name));

        if (1 !== preg_match('/^.{0,'.self::MAX_IMPACT_LENGTH.'}$/sDu', $impact)) {
            throw InvalidConfiguration::because(\sprintf('the impact of secret "%s" is UTF-8 text of %d characters at most', $name, self::MAX_IMPACT_LENGTH));
        }

        if (RetirementKind::AfterRewrap === $retirement->kind && !$rewrap instanceof RewrapProgressInterface) {
            throw InvalidConfiguration::because(\sprintf('secret "%s" retires after a rewrap: give it the RewrapProgressInterface that reads what remains', $name));
        }
    }

    /**
     * Whether rotations at the maximal age come faster than the retirement window lets previous keys go, so that the
     * ring fills and the rotations stop. A secret kept forever is not one: its ring fills by choice, however slowly.
     */
    public function outrunsRetirement(): bool
    {
        if (!$this->maxAge instanceof DateInterval || !$this->retirement->window instanceof DateInterval) {
            return false;
        }

        $start = new DateTimeImmutable('2000-01-01 00:00:00 UTC');
        $age = $start->add($this->maxAge)->getTimestamp() - $start->getTimestamp();
        $period = $start->add($this->maxAge)->add($this->propagation)->getTimestamp() - $start->getTimestamp();
        $window = $start->add($this->retirement->window)->getTimestamp() - $start->getTimestamp();
        $previous = ceil(($window - $age) / $period);

        return 1 + $previous >= KeyRing::MAX_KEYS_BEFORE_ROTATION;
    }

    public static function checkName(string $name): void
    {
        if (1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw InvalidConfiguration::because(\sprintf('a secret name is 1 to 64 lower-case letters, digits, dots, dashes and underscores, starting with a letter or a digit; got "%s"', $name));
        }
    }
}
