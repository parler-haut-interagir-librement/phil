<?php

declare(strict_types=1);

namespace Phil\ContentAccessBundle\Application;

use InvalidArgumentException;
use Phil\ContentAccess\AccessDecider;
use Phil\ContentAccess\AccessPolicy;
use Phil\ContentAccess\Decision;
use Phil\ContentAccess\Exception\ReservedFact;
use Phil\ContentAccess\PreviewCut;
use Phil\ContentAccess\StructuredData;
use Phil\ContentAccess\Viewer;
use Phil\ContentAccessBundle\Application\Contract\ContentFacts;
use Phil\ContentAccessBundle\Application\Contract\ProtectedContent;
use Phil\ContentAccessBundle\Application\Contract\ViewerProvider;
use Phil\ContentAccessBundle\Application\Exception\ConflictingFact;
use Phil\Rules\Exception\LimitExceeded;
use Psr\Clock\ClockInterface;

/**
 * Content access for the current request: the decision for the viewer of the request — or another viewer —, with the
 * facts the application's providers know of the content, the blocks of a UJO (Universal JSON Output) document the
 * decision lets through, and the schema.org properties of the policy. A content everyone reads asks neither for the
 * viewer nor for the facts: the session of the request stays unread, and the response cacheable.
 *
 * Keeps nothing from one call to the next: one instance serves every request of a worker.
 */
final readonly class ContentAccess
{
    /**
     * @param iterable<ContentFacts> $providers
     */
    public function __construct(
        private AccessDecider $decider,
        private ViewerProvider $viewers,
        private PreviewCut $cut,
        private ClockInterface $clock,
        private iterable $providers = [],
        private string $reservedSelector = '.reserved',
    ) {
    }

    /**
     * What the viewer — the viewer of the current request unless one is given — may see of the content.
     *
     * @param array<string, mixed> $facts the caller's own facts, beside those of the providers
     *
     * @throws ConflictingFact when two sources give the same fact
     * @throws ReservedFact    when a fact takes a name the library sets
     * @throws LimitExceeded   when the rule needs more evaluations than its limits allow
     */
    public function decide(AccessPolicy|ProtectedContent $content, array $facts = [], ?Viewer $viewer = null): Decision
    {
        $policy = $content instanceof ProtectedContent ? $content->accessPolicy() : $content;

        if ($policy->isPublicAt($this->clock->now())) {
            return $this->decider->decide($policy, Viewer::anonymous());
        }

        $viewer ??= $this->viewers->current();

        if ($content instanceof ProtectedContent) {
            $facts = $this->factsOf($content, $viewer, $facts);
        }

        return $this->decider->decide($policy, $viewer, $facts);
    }

    /**
     * The blocks of a document the decision lets the viewer read: all but the cuts, those before the first cut, or
     * none.
     *
     * @param list<array<array-key, mixed>> $blocks
     *
     * @return list<array<array-key, mixed>>
     */
    public function visibleBlocks(Decision $decision, array $blocks): array
    {
        return $this->cut->visibleBlocks($decision, $blocks);
    }

    /**
     * The schema.org properties of the policy at the clock's instant, the same for every viewer.
     *
     * @return array{isAccessibleForFree: bool, hasPart?: list<array{'@type': string, isAccessibleForFree: bool, cssSelector: string}>}
     *
     * @throws InvalidArgumentException when the configured selector is refused
     */
    public function structuredData(AccessPolicy|ProtectedContent $content): array
    {
        $policy = $content instanceof ProtectedContent ? $content->accessPolicy() : $content;

        return StructuredData::of($policy, $this->clock->now(), $this->reservedSelector);
    }

    /**
     * @param array<string, mixed> $facts
     *
     * @return array<string, mixed>
     */
    private function factsOf(ProtectedContent $content, Viewer $viewer, array $facts): array
    {
        foreach ($this->providers as $provider) {
            if (!$provider->supports($content)) {
                continue;
            }

            foreach ($provider->factsFor($content, $viewer) as $name => $value) {
                if (\array_key_exists($name, $facts)) {
                    throw ConflictingFact::named($name);
                }

                $facts[$name] = $value;
            }
        }

        return $facts;
    }
}
