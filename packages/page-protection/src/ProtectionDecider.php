<?php

declare(strict_types=1);

namespace Phil\PageProtection;

use Phil\ContentAccess\Entitlement\Entitlements;
use Phil\ContentAccess\Exception\ReservedFact;
use Phil\ContentAccess\Viewer;
use Phil\PageProtection\Contract\InclusionsInterface;
use Phil\PageProtection\Contract\ProtectionStoreInterface;
use Phil\Rules\Exception\LimitExceeded;
use Psr\Clock\ClockInterface;

/**
 * Decides whether a person may make a gesture on a page, at the clock's instant.
 *
 * Every protection that holds is passed, the strictest first: a person who passes a strict level may still fail a
 * softer one whose rule asks for something else. For editing, the protections that cascade from the pages including
 * this one, followed up to 8 levels and 256 pages, each page once even in a loop, hold too; they are read with the
 * page's own in one call to the store. Each level is evaluated once per decision.
 *
 * Keeps nothing from one decision to the next: one instance serves every request of a worker.
 */
final readonly class ProtectionDecider
{
    public const int MAX_CASCADE_DEPTH = 8;

    public const int MAX_CASCADE_PAGES = 256;

    public function __construct(
        private ProtectionStoreInterface $store,
        private Levels $levels,
        private Entitlements $entitlements,
        private ClockInterface $clock,
        private ?InclusionsInterface $inclusions = null,
    ) {
    }

    /**
     * @param array<string, mixed> $facts the application's own facts for the rules, a value or a closure each
     *
     * @throws Exception\InvalidProtection when the subject is not an identifier
     * @throws ReservedFact                when a fact takes a name the library sets
     * @throws LimitExceeded               when a rule needs more evaluations than its limits allow
     */
    public function decide(string $subject, Gesture $gesture, Viewer $viewer, array $facts = []): ProtectionDecision
    {
        Subject::check($subject);
        $now = $this->clock->now();
        $subjects = $gesture->cascades() ? $this->withIncluders($subject) : [$subject];
        $holding = [];

        foreach ($this->store->ofSubjects($subjects) as $protection) {
            if ($protection->gesture === $gesture
                && $protection->holdsAt($now)
                && ($protection->subject === $subject || $protection->cascade)) {
                $holding[] = $protection;
            }
        }

        if ([] === $holding) {
            return new ProtectionDecision(true);
        }

        usort($holding, fn (Protection $a, Protection $b): int => [$this->levels->rank($b->level), $a->subject !== $subject]
            <=> [$this->levels->rank($a->level), $b->subject !== $subject]);
        $judge = new LevelJudge($this->levels, $this->entitlements, $viewer, $now, $facts);

        foreach ($holding as $protection) {
            $result = $judge->result($protection->level);

            if (true !== $result?->passed) {
                return new ProtectionDecision(false, $protection, $result?->explanation() ?? []);
            }
        }

        return new ProtectionDecision(true, $holding[0]);
    }

    /**
     * The page and the pages that include it, directly or not, up to the depth and the number of pages allowed.
     *
     * @return list<string>
     */
    private function withIncluders(string $subject): array
    {
        $seen = [$subject => $subject];

        if (!$this->inclusions instanceof InclusionsInterface) {
            return [$subject];
        }

        $frontier = [$subject];

        for ($depth = 0; $depth < self::MAX_CASCADE_DEPTH && [] !== $frontier; ++$depth) {
            $next = [];

            foreach ($this->inclusions->includersOf($frontier) as $includer) {
                if (isset($seen[$includer])) {
                    continue;
                }

                if (\count($seen) >= self::MAX_CASCADE_PAGES) {
                    return array_values($seen);
                }

                $seen[$includer] = $includer;
                $next[] = $includer;
            }

            $frontier = $next;
        }

        return array_values($seen);
    }
}
