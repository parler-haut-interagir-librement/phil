<?php

declare(strict_types=1);

namespace Phil\ContentTransfer;

use Phil\ContentTransfer\Contract\IdentityMapInterface;
use Phil\ContentTransfer\Contract\TargetSiteInterface;
use Phil\ContentTransfer\Exception\InvalidTransfer;

/**
 * Carries out a plan on the target site, in two passes.
 *
 * 1. The items to create are created, the last steps first — the media and the items pointed to before the pages that
 *    point to them —, each with its links rewritten to what the target site has so far. Each is recorded in the
 *    identity map as soon as it is created: an import that stops halfway, done again, updates what it created.
 * 2. In the order of the plan, the items to update are updated, and an item created in the first pass is updated once
 *    more if links or references created after it change what it received.
 *
 * Items attached are recorded in the identity map too. What the target site throws is not caught: the identity map
 * already holds what was created, and a new plan carries on from there.
 */
final readonly class Importer
{
    public function __construct(
        private TargetSiteInterface $target,
        private IdentityMapInterface $identities,
    ) {
    }

    public function apply(TransferPlan $plan): TransferReport
    {
        $package = $plan->package;
        $origin = $package->origin;
        $rewriter = new LinkRewriter($origin);
        $ids = [];
        $addresses = [];

        foreach ($plan->steps as $step) {
            if (null !== $step->targetId && $step->action->arrives()) {
                $ids[$step->ref->key()] = $step->targetId;
                $this->addressOf($package, $step->ref, $step->targetId, $addresses);

                if (Action::Link === $step->action) {
                    $this->identities->remember($origin->id, $step->ref, $step->targetId);
                }
            }
        }

        $sent = [];

        foreach (array_reverse($plan->steps) as $step) {
            if (Action::Create === $step->action) {
                $incoming = $this->incoming($rewriter, $package, $step->ref, $ids, $addresses)[0];
                $targetId = Identifier::id($this->target->create($incoming));
                $this->identities->remember($origin->id, $step->ref, $targetId);
                $ids[$step->ref->key()] = $targetId;
                $this->addressOf($package, $step->ref, $targetId, $addresses);
                $sent[$step->ref->key()] = $incoming;
            }
        }

        $steps = [];
        $remaining = [];

        foreach ($plan->steps as $step) {
            $key = $step->ref->key();

            if ($step->action->writes()) {
                [$incoming, $left] = $this->incoming($rewriter, $package, $step->ref, $ids, $addresses);
                $before = $sent[$key] ?? null;

                if (null === $before || $before->fields !== $incoming->fields || $before->references !== $incoming->references) {
                    $this->target->update($ids[$key], $incoming);
                }

                foreach ($left as $address) {
                    $remaining[] = new RemainingLink($step->ref, $address);
                }

                $step = $step->withTarget($ids[$key]);
            }

            $steps[] = $step;
        }

        return new TransferReport($steps, $remaining);
    }

    /**
     * @param array<string, string> $ids
     * @param array<string, string> $addresses
     *
     * @return array{Incoming, list<string>}
     */
    private function incoming(LinkRewriter $rewriter, TransferPackage $package, ItemRef $ref, array $ids, array $addresses): array
    {
        $item = $package->item($ref) ?? throw InvalidTransfer::because(\sprintf('The plan writes the item "%s", which its package does not hold.', $ref->key()));
        [$fields, $left] = $rewriter->rewriteFields($item->fields, $addresses);
        $references = [];

        foreach ($item->references as $reference) {
            $references[$reference->key()] = $ids[$reference->key()] ?? null;
        }

        /** @var array<string, mixed> $fields the names are the item's */
        return [new Incoming($item, $fields, $references, $package->bytesOf($item)), $left];
    }

    /**
     * @param array<string, string> $addresses
     */
    private function addressOf(TransferPackage $package, ItemRef $ref, string $targetId, array &$addresses): void
    {
        $key = $package->addressKeyOf($ref);

        if (null === $key) {
            return;
        }

        $new = $this->target->addressOf($ref->kind, $targetId);

        if (null !== $new) {
            $addresses[$key] = $new;
        }
    }
}
