<?php

declare(strict_types=1);

namespace Phil\ContentArchive;

use Phil\ContentArchive\Contract\CurrentContentsInterface;
use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentArchive\Internal\MatchedIdentities;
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
 * An item in error stays out; what points to it is told, as for an item the archive does not hold.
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
    ) {
        $this->changes = $changes ?? new EditorialChanges($models);
    }

    /**
     * Writes nothing.
     *
     * @throws InvalidConfiguration when a match names a record the target site does not have
     */
    public function preview(ReadArchive $archive, ?Rules $rules = null, ?Matches $matches = null): ArchivePreview
    {
        $rules ??= Rules::defaults();
        $matches ??= Matches::none();

        foreach ($matches->refs() as $ref) {
            if (!$this->target->exists($ref->kind, (string) $matches->targetOf($ref))) {
                throw InvalidConfiguration::because(\sprintf('The target site has no record "%s" to match with "%s".', $matches->targetOf($ref), $ref->key()));
            }

            $rules = $rules->withItem($ref, Strategy::Attach);
        }

        $package = self::valid($archive);

        if (!$package instanceof TransferPackage) {
            return new ArchivePreview($this->lines($archive, [], []), [], null, $matches);
        }

        $plan = new Planner($this->target, new MatchedIdentities($this->identities, $matches))->plan($package, $rules);
        [$plan, $changes] = $this->unchanged($plan);

        return new ArchivePreview($this->lines($archive, $plan->steps, $changes), $plan->remainingLinks, $plan, $matches);
    }

    /**
     * Carries out a preview. What the target site throws is not caught: what was created is remembered, and a new
     * preview carries on from there.
     */
    public function import(ArchivePreview $preview): TransferReport
    {
        $plan = $preview->plan;

        if (!$plan instanceof TransferPlan) {
            return new TransferReport([], []);
        }

        // The importer remembers what it creates and links, not the record a person matched with a root, which it updates.
        foreach ($plan->steps as $step) {
            if (null !== $step->targetId && $preview->matches->targetOf($step->ref) === $step->targetId) {
                $this->identities->remember($plan->package->origin->id, $step->ref, $step->targetId);
            }
        }

        return new Importer($this->target, new MatchedIdentities($this->identities, $preview->matches))->apply($plan);
    }

    /**
     * The package without its items in error, or null when no root is left.
     */
    private static function valid(ReadArchive $archive): ?TransferPackage
    {
        $package = $archive->package;
        $blocked = $archive->blocked();

        if ([] === $blocked) {
            return $package;
        }

        $kept = static fn (Item|ItemRef $item): bool => !isset($blocked[($item instanceof Item ? $item->ref : $item)->key()]);
        $roots = array_values(array_filter($package->roots, $kept));

        if ([] === $roots) {
            return null;
        }

        $items = array_values(array_filter($package->items(), $kept));
        $media = [];

        foreach ($items as $item) {
            if ($item->file instanceof MediaFile) {
                $media[$item->file->sha256] = (string) $package->bytesOf($item);
            }
        }

        return new TransferPackage($package->origin, $package->exportedAt, $roots, $items, $media);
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
        $created = self::created($plan);
        $steps = [];
        $changes = [];

        foreach ($plan->steps as $step) {
            $item = Action::Update === $step->action ? $plan->package->item($step->ref) : null;
            $current = $item instanceof Item && null !== $step->targetId ? $this->contents->current($step->ref->kind, $step->targetId) : null;

            if ($item instanceof Item && $current instanceof CurrentContent) {
                /** @var array<string, mixed> $fields the names are the item's */
                [$fields, $left] = $rewriter->rewriteFields($item->fields, $addresses);
                $found = $this->changes->between($step->ref->kind, $current->fields, $fields);
                $same = [] === $found && null === $item->file && self::sameReferences($item, $current, $targets)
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
            $address = null === $key ? null : $this->target->addressOf($step->ref->kind, $step->targetId);

            if (null !== $key && null !== $address) {
                $addresses[$key] = $address;
            }
        }

        return [$addresses, $targets];
    }

    /**
     * The items the import creates, by their key and by that of their address.
     *
     * @return array<string, true>
     */
    private static function created(TransferPlan $plan): array
    {
        $created = [];

        foreach ($plan->steps as $step) {
            if (Action::Create === $step->action) {
                $created[$step->ref->key()] = true;
                $address = $plan->package->addressKeyOf($step->ref);

                if (null !== $address) {
                    $created[$address] = true;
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
    private static function sameReferences(Item $item, CurrentContent $current, array $targets): bool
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
     * @param list<Step>                            $steps
     * @param array<string, list<FieldChange>|null> $changes
     *
     * @return list<PreviewLine>
     */
    private function lines(ReadArchive $archive, array $steps, array $changes): array
    {
        $issues = [];

        foreach ($archive->issues as $issue) {
            $issues[$issue->ref->key()][] = $issue;
        }

        $blocked = $archive->blocked();
        $pointing = $this->pointing($archive->package, $steps);
        $seen = [];
        $lines = [];

        foreach ($steps as $step) {
            $key = $step->ref->key();
            $seen[$key] = true;
            $outcome = match (true) {
                isset($blocked[$key]) => Outcome::Invalid,
                \array_key_exists($key, $changes) && null === $changes[$key] => Outcome::Unchanged,
                default => Outcome::of($step->action),
            };
            $lines[] = new PreviewLine($step->ref, $this->title($archive->package, $step->ref), $outcome, $step->targetId, $changes[$key] ?? [], $issues[$key] ?? [], $step->action->arrives() ? [] : $pointing[$key] ?? []);
        }

        foreach ($archive->package->items() as $item) {
            $key = $item->ref->key();

            if (!isset($seen[$key])) {
                $lines[] = new PreviewLine($item->ref, $this->title($archive->package, $item->ref), isset($blocked[$key]) ? Outcome::Invalid : Outcome::Unreached, null, [], $issues[$key] ?? []);
            }
        }

        return $lines;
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
