<?php

declare(strict_types=1);

namespace Phil\PageProtection;

use DateTimeImmutable;
use Phil\ContentAccess\AccessFacts;
use Phil\ContentAccess\Entitlement\Entitlements;
use Phil\ContentAccess\Viewer;
use Phil\Rules\Evaluation\Result;
use Phil\Rules\Fact\FactSource;

/**
 * The levels a person passes, for one decision: each level evaluated once, on the facts of `phil/content-access`, whose
 * grants are read only when a rule asks for them. A level outside the catalogue is passed by nobody.
 *
 * @internal
 */
final class LevelJudge
{
    /** @var array<string, Result> */
    private array $results = [];

    private readonly FactSource $facts;

    /**
     * @param array<string, mixed> $facts the application's own facts for the rules
     */
    public function __construct(
        private readonly Levels $levels,
        Entitlements $entitlements,
        Viewer $viewer,
        DateTimeImmutable $now,
        array $facts,
    ) {
        $this->facts = AccessFacts::for($viewer, $entitlements, $now, $facts);
    }

    /**
     * The result of the level's rule, or null for a level outside the catalogue.
     */
    public function result(string $level): ?Result
    {
        if (isset($this->results[$level])) {
            return $this->results[$level];
        }

        $known = $this->levels->get($level);

        if (!$known instanceof Level) {
            return null;
        }

        return $this->results[$level] = $known->rule->evaluate($this->facts);
    }

    public function passes(string $level): bool
    {
        return true === $this->result($level)?->passed;
    }
}
