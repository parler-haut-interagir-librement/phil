<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentArchive\Contract\CurrentContentsInterface;
use Phil\ContentArchive\Contract\MatchPolicyInterface;
use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentArchive\Internal\MatchedIdentities;
use Phil\ContentArchive\Internal\RememberingSite;
use Phil\ContentTransfer\Action;
use Phil\ContentTransfer\Contract\IdentityMapInterface;
use Phil\ContentTransfer\Contract\TargetSiteInterface;
use Phil\ContentTransfer\Importer;
use Phil\ContentTransfer\Item;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\LinkRewriter;
use Phil\ContentTransfer\MediaFile;
use Phil\ContentTransfer\Planner;
use Phil\ContentTransfer\RemainingLink;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransfer\Step;
use Phil\ContentTransfer\Strategy;
use Phil\ContentTransfer\TransferPackage;
use Phil\ContentTransfer\TransferPlan;
use Phil\ContentTransfer\TransferReport;

/**
 * Previews an archive on the target site, then imports it, with the planner and the importer of phil/content-transfer:
 * the items are known by their identifier on the source site, so that a second import updates them, and their links are
 * rewritten to the addresses of the target site.
 *
 * An item in error stays out, and so do the items under it, at any depth: they would have no parent. What points to them
 * is told, as for an item the archive does not hold.
 */
final readonly class ArchiveImporter
{
    private EditorialChanges $changes;

    public function __construct(
        private TargetSiteInterface $target,
        private IdentityMapInterface $identities,
        private ContentModels $models = new ContentModels(),
        private ?CurrentContentsInterface $contents = null,
        ?EditorialChanges $changes = null,
        private ?MatchPolicyInterface $matchPolicy = null,
    ) {
        $this->changes = $changes ?? new EditorialChanges($models);
    }

    /**
     * Writes nothing.
     *
     * @throws InvalidConfiguration when a match names a record the target site does not have, or that the policy refuses
     */
    public function preview(ReadArchive $archive, ?Rules $rules = null, ?Matches $matches = null): ArchivePreview
    {
        $rules ??= Rules::defaults();
        $matches ??= Matches::none();
        $this->authorize($matches);

        foreach ($matches->refs() as $ref) {
            if (!$this->target->exists($ref->kind, (string) $matches->targetOf($ref))) {
                throw InvalidConfiguration::because(\sprintf('The target site has no record "%s" to match with "%s".', $matches->targetOf($ref), $ref->key()));
            }

            $rules = $rules->withItem($ref, Strategy::Attach);
        }

        $held = $this->held($archive);
        $package = $this->valid($archive, $held);

        if (!$package instanceof TransferPackage) {
            return new ArchivePreview($this->lines($archive, $held, [], []), [], null, $matches);
        }

        $plan = new Planner($this->target, new MatchedIdentities($this->identities, $matches))->plan($package, $rules);
        [$plan, $changes] = $this->unchanged($plan);

        return new ArchivePreview($this->lines($archive, $held, $plan->steps, $changes), $plan->remainingLinks, $plan, $matches);
    }

    /**
     * Carries out a preview. What the target site throws is not caught: what was created is remembered, and a new
     * preview carries on from there.
     *
     * @throws InvalidConfiguration when the policy refuses a match, before anything is written
     */
    public function import(ArchivePreview $preview): TransferReport
    {
        $plan = $preview->plan;

        if (!$plan instanceof TransferPlan) {
            return new TransferReport([], []);
        }

        $this->authorize($preview->matches);
        $origin = $plan->package->origin->id;
        $site = new RememberingSite($this->target, $this->identities, $preview->matches, $origin);
        $report = new Importer($site, new MatchedIdentities($this->identities, $preview->matches))->apply($plan);

        // A root matched with a record that is already the same is not updated: forgotten, it would be created next time.
        foreach ($plan->steps as $step) {
            if (Action::Keep === $step->action && null !== $step->targetId && $preview->matches->targetOf($step->ref) === $step->targetId) {
                $this->identities->remember($origin, $step->ref, $step->targetId);
            }
        }

        return $report;
    }

    private function authorize(Matches $matches): void
    {
        foreach ($matches->refs() as $ref) {
            if (false === $this->matchPolicy?->canMatch($ref->kind, (string) $matches->targetOf($ref))) {
                throw InvalidConfiguration::because(\sprintf('The match of "%s" with a record of the target site is refused.', $ref->key()));
            }
        }
    }

    /**
     * The nearest item in error above each item under one, by the key of the item below.
     *
     * @return array<string, ItemRef>
     */
    private function held(ReadArchive $archive): array
    {
        $blocked = $archive->blocked();
        $tree = ContentTree::of($archive->package, $this->models);
        $held = [];
        $parents = $tree->roots;

        // The list grows as it is read: the items under an item come after it.
        for ($i = 0; isset($parents[$i]); ++$i) {
            $parent = $parents[$i];
            $culprit = isset($blocked[$parent->key()]) ? $parent : $held[$parent->key()] ?? null;

            foreach ($tree->childrenOf($parent) as $child) {
                $parents[] = $child;

                if ($culprit instanceof ItemRef) {
                    $held[$child->key()] = $culprit;
                }
            }
        }

        return $held;
    }

    /**
     * The package without its items in error nor those under them, or null when no root is left.
     *
     * @param array<string, ItemRef> $held
     */
    private function valid(ReadArchive $archive, array $held): ?TransferPackage
    {
        $package = $archive->package;
        $blocked = $archive->blocked() + $held;

        $kept = static fn (Item|ItemRef $item): bool => !isset($blocked[($item instanceof Item ? $item->ref : $item)->key()]);
        $roots = array_values(array_filter($package->roots, $kept));

        if ([] === $roots) {
            return null;
        }

        $items = [];
        $files = [];

        foreach (array_filter($package->items(), $kept) as $item) {
            $items[] = $item;

            if ($item->file instanceof MediaFile) {
                $files[$item->file->sha256] = $item->file;
            }
        }

        return new TransferPackage($package->origin, $package->exportedAt, $roots, $items, array_intersect_key($package->media(), $files));
    }

    /**
     * The plan whose updates that change nothing for a reader are kept instead, and the changes of the others by key.
     * A media item is always updated: its bytes are not compared. So is an item that points to one the import creates:
     * its links and references change once that one is there.
     *
     * @return array{TransferPlan, array<string, list<FieldChange>|null>} null for an item left alone
     */
    private function unchanged(TransferPlan $plan): array
    {
        if (!$this->contents instanceof CurrentContentsInterface) {
            return [$plan, []];
        }

        $rewriter = new LinkRewriter($plan->package->origin);
        [$addresses, $targets] = $this->arriving($plan);
        $created = $this->created($plan);
        $steps = [];
        $changes = [];

        foreach ($plan->steps as $step) {
            $item = $plan->package->item($step->ref);
            $current = Action::Update === $step->action ? $this->contents->current($step->ref->kind, $step->targetId ?? '') : null;

            if ($item instanceof Item && $current instanceof CurrentContent) {
                /** @var array<string, mixed> $fields the names are the item's */
                [$fields, $left] = $rewriter->rewriteFields($item->fields, $addresses);
                $found = $this->changes->between($step->ref->kind, $current->fields, $fields);
                $same = [] === $found && !$item->file instanceof MediaFile && $this->sameReferences($item, $current, $targets)
                    && !array_any($item->references, static fn (ItemRef $reference): bool => isset($created[$reference->key()]))
                    && !array_any($left, static fn (string $address): bool => isset($created[$plan->package->origin->keyOf($address) ?? '']));
                $changes[$step->ref->key()] = $same ? null : $found;
                $step = $same ? new Step($step->ref, Action::Keep, $step->targetId) : $step;
            }

            $steps[] = $step;
        }

        $left = array_filter($plan->remainingLinks, static fn (RemainingLink $link): bool => !\array_key_exists($link->in->key(), $changes) || null !== $changes[$link->in->key()]);

        return [new TransferPlan($plan->package, $steps, array_values($left)), $changes];
    }

    /**
     * The new address of each item the target site already has, by the key of the old one, and its record by the key of
     * the item.
     *
     * @return array{array<string, string>, array<string, string>}
     */
    private function arriving(TransferPlan $plan): array
    {
        $addresses = [];
        $targets = [];

        foreach ($plan->steps as $step) {
            if (null === $step->targetId || !$step->action->arrives()) {
                continue;
            }

            $targets[$step->ref->key()] = $step->ref->kind.':'.$step->targetId;
            $key = $plan->package->addressKeyOf($step->ref);

            if (null !== $key) {
                $address = $this->target->addressOf($step->ref->kind, $step->targetId);

                if (null !== $address) {
                    $addresses[$key] = $address;
                }
            }
        }

        return [$addresses, $targets];
    }

    /**
     * The items the import creates, by their key and by that of their address.
     *
     * @return array<string, ItemRef>
     */
    private function created(TransferPlan $plan): array
    {
        $created = [];

        foreach ($plan->steps as $step) {
            if (Action::Create === $step->action) {
                $created[$step->ref->key()] = $step->ref;
                $address = $plan->package->addressKeyOf($step->ref);

                if (null !== $address) {
                    $created[$address] = $step->ref;
                }
            }
        }

        return $created;
    }

    /**
     * A reference the import does not resolve is no reason to write the item again.
     *
     * @param array<string, string> $targets
     */
    private function sameReferences(Item $item, CurrentContent $current, array $targets): bool
    {
        if (null === $current->references) {
            return false;
        }

        $references = [];

        foreach ($item->references as $reference) {
            $references[] = $targets[$reference->key()] ?? null;
        }

        $references = array_unique(array_filter($references, \is_string(...)));
        $before = array_unique($current->references);
        sort($references, \SORT_STRING);
        sort($before, \SORT_STRING);

        return $references === $before;
    }

    /**
     * @param array<string, ItemRef>                $held
     * @param list<Step>                            $steps
     * @param array<string, list<FieldChange>|null> $changes
     *
     * @return list<PreviewLine>
     */
    private function lines(ReadArchive $archive, array $held, array $steps, array $changes): array
    {
        $issues = [];

        foreach ($archive->issues as $issue) {
            $issues[$issue->ref->key()][] = $issue;
        }

        $blocked = $archive->blocked();
        $pointing = $this->pointing($archive->package, $steps);
        $lines = [];

        foreach ($steps as $step) {
            $key = $step->ref->key();
            $outcome = match (true) {
                isset($blocked[$key]) => Outcome::Invalid,
                isset($held[$key]) => Outcome::Held,
                \array_key_exists($key, $changes) && null === $changes[$key] => Outcome::Unchanged,
                default => Outcome::of($step->action),
            };
            $lines[$key] = new PreviewLine($step->ref, $this->title($archive->package, $step->ref), $outcome, $step->targetId, $changes[$key] ?? [], $issues[$key] ?? [], $step->action->arrives() ? [] : $pointing[$key] ?? [], Outcome::Held === $outcome ? $held[$key] : null);
        }

        foreach ($archive->package->items() as $item) {
            $key = $item->ref->key();

            $outcome = match (true) {
                isset($blocked[$key]) => Outcome::Invalid,
                isset($held[$key]) => Outcome::Held,
                default => Outcome::Unreached,
            };
            $lines[$key] ??= new PreviewLine($item->ref, $this->title($archive->package, $item->ref), $outcome, null, [], $issues[$key] ?? [], [], Outcome::Held === $outcome ? $held[$key] : null);
        }

        return array_values($lines);
    }

    /**
     * The items written that point to each item, by its key.
     *
     * @param list<Step> $steps
     *
     * @return array<string, list<ItemRef>>
     */
    private function pointing(TransferPackage $package, array $steps): array
    {
        $pointing = [];

        foreach ($steps as $step) {
            foreach ($step->action->writes() ? $package->item($step->ref)->references ?? [] : [] as $reference) {
                $pointing[$reference->key()][] = $step->ref;
            }
        }

        return $pointing;
    }

    private function title(TransferPackage $package, ItemRef $ref): string
    {
        $item = $package->item($ref);

        return $item instanceof Item ? $this->models->for($ref->kind)->titleOf($item->fields) : '';
    }
}
