<?php

declare(strict_types=1);

namespace Phil\PageProtection;

use Phil\ContentAccess\Condition\AccessConditions;
use Phil\PageProtection\Exception\InvalidLevels;
use Phil\Rules\Condition\Condition;
use Phil\Rules\Exception\InvalidRule;
use Phil\Rules\Exception\LimitExceeded;
use Phil\Rules\Limits;
use Phil\Rules\Rule;
use Phil\Rules\Type\ConditionTypes;

/**
 * A level of protection: a name and the rule a person passes to act on a page protected at that level. The rule reads
 * the facts of `phil/content-access` — `access.member`, `access.role`, `access.feature`, `access.institution` — so that a
 * semi-protection asks for a trust level held as a feature (`trust:2`), a full protection for a role, and a page kept
 * for supporters for a membership or a subscription.
 */
final readonly class Level
{
    public const string NAME_PATTERN = '/^[a-z0-9][a-z0-9_.:-]{0,63}$/D';

    /**
     * @throws InvalidLevels when the name is not a lowercase identifier of at most 64 characters
     */
    public function __construct(
        public string $name,
        public Rule $rule,
    ) {
        if (1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw InvalidLevels::because(\sprintf('the level name "%s" is not a lowercase identifier of at most 64 characters', addcslashes($name, "\0..\37\177")));
        }
    }

    /**
     * A level whose rule is built on the condition types of access, added to the given registry or to the built-in
     * comparisons of `phil/rules`.
     *
     * @throws InvalidLevels when the name is not an identifier
     * @throws InvalidRule   when the condition is malformed or names an unknown type
     * @throws LimitExceeded when the condition is deeper or larger than the limits
     */
    public static function of(string $name, Condition $condition, ?ConditionTypes $types = null, Limits $limits = new Limits()): self
    {
        return new self($name, new Rule($condition, AccessConditions::types($types), $limits));
    }
}
