<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\RulesBundle\Domain\Exception\InvalidNamedRule;

/**
 * A rule kept under a stable name — `members-only`, `course:intro/prerequisites` — in one scope, the set of condition
 * types its conditions may name. The definition is the canonical JSON form of phil/rules, checked by the caller against
 * the scope before it reaches the model, and its fingerprint the SHA-256 of that text.
 *
 * The revision counts the stored versions: Doctrine raises it on each change and refuses a change made on an older one.
 * Names and scopes are ASCII without spaces, so that every collation compares them as bytes.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_rules_named_rule_scope', columns: ['scope', 'name'])]
final class NamedRule
{
    public const string TABLE = 'phil_rules_named_rule';

    public const int NAME_LENGTH = 128;

    public const int SCOPE_LENGTH = 64;

    public const int LABEL_LENGTH = 255;

    /** A lowercase letter or digit, then lowercase letters, digits, `.`, `_`, `:`, `/` or `-`. */
    public const string NAME_PATTERN = '/^[a-z0-9][a-z0-9._:\/-]{0,127}$/D';

    /** Lowercase words of letters and digits joined by `.`, `_` or `-`, as the names of condition types. */
    public const string SCOPE_PATTERN = '/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+)*$/D';

    /** The largest first revision: the column leaves room for the next ones above it. */
    public const int FIRST = 1_000_000_000;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'name', length: self::NAME_LENGTH)]
        public readonly string $name,
        #[ORM\Column(name: 'scope', length: self::SCOPE_LENGTH)]
        public readonly string $scope,
        #[ORM\Column(name: 'label', length: self::LABEL_LENGTH, nullable: true)]
        private ?string $label,
        #[ORM\Column(name: 'definition', type: 'text')]
        private string $definition,
        #[ORM\Column(name: 'fingerprint', length: 64, options: ['fixed' => true])]
        private string $fingerprint,
        #[ORM\Column(name: 'updated_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $updatedAt,
        #[ORM\Version]
        #[ORM\Column(name: 'revision', type: 'integer')]
        private int $revision,
    ) {
    }

    /**
     * The first revision is drawn at random: a rule removed then defined again under its name does not come back to a
     * revision an older form still holds.
     *
     * @param string $definition  the canonical JSON form of the rule, checked against the scope
     * @param string $fingerprint the SHA-256 of the definition
     *
     * @throws InvalidNamedRule when the name, the scope or the label breaks its form
     */
    public static function define(string $name, string $scope, ?string $label, string $definition, string $fingerprint, DateTimeImmutable $now): self
    {
        self::assertName($name);
        self::assertScope($scope);
        self::assertLabel($label);

        return new self($name, $scope, $label, $definition, $fingerprint, $now, random_int(1, self::FIRST));
    }

    /**
     * @throws InvalidNamedRule when the name breaks its form
     */
    public static function assertName(string $name): void
    {
        if (1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw InvalidNamedRule::name($name);
        }
    }

    /**
     * @throws InvalidNamedRule when the scope breaks its form
     */
    public static function assertScope(string $scope): void
    {
        if (\strlen($scope) > self::SCOPE_LENGTH || 1 !== preg_match(self::SCOPE_PATTERN, $scope)) {
            throw InvalidNamedRule::scope($scope);
        }
    }

    /**
     * Gives the rule a new definition or label. Nothing changes, and false is returned, when both are those stored.
     *
     * @throws InvalidNamedRule when the label breaks its form
     */
    public function revise(?string $label, string $definition, string $fingerprint, DateTimeImmutable $now): bool
    {
        self::assertLabel($label);

        if ($fingerprint === $this->fingerprint && $label === $this->label) {
            return false;
        }

        $this->label = $label;
        $this->definition = $definition;
        $this->fingerprint = $fingerprint;
        $this->updatedAt = $now;

        return true;
    }

    public function label(): ?string
    {
        return $this->label;
    }

    public function definition(): string
    {
        return $this->definition;
    }

    public function fingerprint(): string
    {
        return $this->fingerprint;
    }

    public function revision(): int
    {
        return $this->revision;
    }

    public function updatedAt(): DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private static function assertLabel(?string $label): void
    {
        if (null === $label) {
            return;
        }

        if (\strlen($label) > self::LABEL_LENGTH || !mb_check_encoding($label, 'UTF-8') || 1 === preg_match('/[\x00-\x1F\x7F]/', $label)) {
            throw InvalidNamedRule::label();
        }
    }
}
