<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

use Phil\ContentTransfer\Contract\IdentityMapInterface;
use Phil\ContentTransfer\Contract\TargetSiteInterface;

/**
 * Previews an import on the target site, writing nothing: from the roots, always copied, it follows the references
 * of every item written, each item once, and decides by the rules what becomes of each.
 *
 * - An item the identity map knows, and the target site still has, is updated — or kept, if the rules say so —, never
 *   copied twice.
 * - An item to attach is the one the identity map knows, or the one the target site finds; else it is copied, or
 *   missing, by its strategy.
 * - A reference the package does not hold points to the item the target site received before, or is unresolved.
 * - Then the fields of every item written are read for the addresses of the source site that no arriving item has.
 */
final readonly class Planner
{
    public function __construct(
        private TargetSiteInterface $target,
        private IdentityMapInterface $identities,
    ) {
    }

    public function plan(TransferPackage $package, ?Rules $rules = null): TransferPlan
    {
        $rules ??= Rules::defaults();
        $queue = $package->roots;
        $seen = [];

        foreach ($queue as $root) {
            $seen[$root->key()] = $root;
        }

        $steps = [];

        for ($i = 0; $i < \count($queue); ++$i) {
            $ref = $queue[$i];
            $item = $package->item($ref);
            $step = $this->decide($package, $rules, $ref, $item);
            $steps[] = $step;

            if ($item instanceof Item && $step->action->writes()) {
                foreach ($item->references as $next) {
                    if (!isset($seen[$next->key()])) {
                        $seen[$next->key()] = $next;
                        $queue[] = $next;
                    }
                }
            }
        }

        return new TransferPlan($package, $steps, $this->remainingLinks($package, $steps));
    }

    private function decide(TransferPackage $package, Rules $rules, ItemRef $ref, ?Item $item): Step
    {
        $known = $this->known($package->origin->id, $ref);

        if (!$item instanceof Item) {
            return null === $known ? new Step($ref, Action::Unresolved) : new Step($ref, Action::Link, $known);
        }

        return match ($package->isRoot($ref) ? Strategy::Copy : $rules->strategyFor($ref)) {
            Strategy::Copy => null === $known ? new Step($ref, Action::Create) : new Step($ref, $rules->keepExisting ? Action::Keep : Action::Update, $known),
            Strategy::Attach => $this->attach($item, $known, Action::Missing),
            Strategy::AttachOrCopy => $this->attach($item, $known, Action::Create),
            Strategy::Skip => new Step($ref, Action::Skip),
        };
    }

    private function known(string $origin, ItemRef $ref): ?string
    {
        $targetId = $this->identities->targetOf($origin, $ref);

        return null !== $targetId && $this->target->exists($ref->kind, $targetId) ? $targetId : null;
    }

    private function attach(Item $item, ?string $known, Action $otherwise): Step
    {
        $found = $known ?? $this->target->find($item);

        return null === $found ? new Step($item->ref, $otherwise) : new Step($item->ref, Action::Link, Identifier::id($found));
    }

    /**
     * @param list<Step> $steps
     *
     * @return list<RemainingLink>
     */
    private function remainingLinks(TransferPackage $package, array $steps): array
    {
        $arriving = [];

        foreach ($steps as $step) {
            $key = $package->addressKeyOf($step->ref);

            if (null !== $key && $step->action->arrives()) {
                $arriving[$key] = $key;
            }
        }

        $rewriter = new LinkRewriter($package->origin);
        $remaining = [];

        foreach ($steps as $step) {
            $item = $package->item($step->ref);

            if ($item instanceof Item && $step->action->writes()) {
                foreach ($rewriter->rewriteFields($item->fields, $arriving)[1] as $address) {
                    $remaining[] = new RemainingLink($step->ref, $address);
                }
            }
        }

        return $remaining;
    }
}
