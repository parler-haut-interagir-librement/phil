<?php

declare(strict_types=1);

namespace Phil\Credits;

use Phil\CreationDisclosure\CreationDisclosure;
use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Exception\UnknownEntry;

/**
 * The credits of a work: its groups of contributors in order, the works of others it uses, its own rights, and how it
 * was made. Immutable: each change returns new credits.
 *
 * ```php
 * $credits = Credits::of(Rights::reserved('Ann Writer', 2027))
 *     ->withGroup(CreditGroup::standard(StandardGroup::Writing, [
 *         Credit::of(Contributor::person('Ann Writer', 'Writer, Ann'), [Relator::Author]),
 *     ]));
 * ```
 */
final readonly class Credits
{
    public const int GROUPS = 100;

    public const int CREDITS = 10_000;

    public const int ATTRIBUTIONS = 5000;

    /** The roles that make a creator of the work rather than a contributor, unless an export is given others. */
    public const array CREATORS = [Relator::Author, Relator::Creator];

    /**
     * @param list<CreditGroup> $groups
     * @param list<Attribution> $attributions
     */
    private function __construct(
        public Rights $rights,
        public array $groups,
        public array $attributions,
        public ?CreationDisclosure $disclosure,
    ) {
        $this->check(array_map(static fn (CreditGroup $group): string => $group->id, $groups), self::GROUPS, 'group');
        $this->check(array_map(static fn (Attribution $attribution): string => $attribution->id, $attributions), self::ATTRIBUTIONS, 'attribution');

        if (array_sum(array_map(static fn (CreditGroup $group): int => \count($group->credits), $groups)) > self::CREDITS) {
            throw InvalidCredits::because(\sprintf('there are over %d credits', self::CREDITS));
        }
    }

    /**
     * @param Rights|null       $rights       the rights of the work itself; to confirm when null
     * @param list<CreditGroup> $groups
     * @param list<Attribution> $attributions
     *
     * @throws InvalidCredits when an id comes twice, or there are over 100 groups, 10,000 credits or 5,000 attributions
     */
    public static function of(?Rights $rights = null, array $groups = [], array $attributions = [], ?CreationDisclosure $disclosure = null): self
    {
        return new self($rights ?? Rights::toConfirm(), $groups, $attributions, $disclosure);
    }

    public function withRights(Rights $rights): self
    {
        return new self($rights, $this->groups, $this->attributions, $this->disclosure);
    }

    /**
     * How the work was made, part by part; `null` says nothing of it on the page.
     */
    public function withDisclosure(?CreationDisclosure $disclosure): self
    {
        return new self($this->rights, $this->groups, $this->attributions, $disclosure);
    }

    /**
     * The group in the place of the one with its id, or after the others.
     *
     * @throws InvalidCredits
     */
    public function withGroup(CreditGroup $group): self
    {
        $groups = $this->groups;
        $groups[array_find_key($groups, static fn (CreditGroup $known): bool => $known->id === $group->id) ?? \count($groups)] = $group;

        return new self($this->rights, array_values($groups), $this->attributions, $this->disclosure);
    }

    /**
     * @throws UnknownEntry
     */
    public function withoutGroup(string $id): self
    {
        $this->group($id);

        return new self($this->rights, array_values(array_filter($this->groups, static fn (CreditGroup $group): bool => $group->id !== $id)), $this->attributions, $this->disclosure);
    }

    /**
     * The groups in another order.
     *
     * @param list<string> $ids the id of every group, once
     *
     * @throws InvalidCredits when a group is left out or comes twice
     * @throws UnknownEntry
     */
    public function withGroupOrder(array $ids): self
    {
        $groups = array_map($this->group(...), $ids);

        if (\count($groups) !== \count($this->groups)) {
            throw InvalidCredits::because('the order does not name every group once');
        }

        return new self($this->rights, $groups, $this->attributions, $this->disclosure);
    }

    /**
     * @throws UnknownEntry
     */
    public function group(string $id): CreditGroup
    {
        return array_find($this->groups, static fn (CreditGroup $group): bool => $group->id === $id) ?? throw new UnknownEntry('group', $id);
    }

    /**
     * The attribution in the place of the one with its id, or after the others.
     *
     * @throws InvalidCredits
     */
    public function withAttribution(Attribution $attribution): self
    {
        $attributions = $this->attributions;
        $attributions[array_find_key($attributions, static fn (Attribution $known): bool => $known->id === $attribution->id) ?? \count($attributions)] = $attribution;

        return new self($this->rights, $this->groups, array_values($attributions), $this->disclosure);
    }

    /**
     * @throws UnknownEntry
     */
    public function withoutAttribution(string $id): self
    {
        $this->attribution($id);

        return new self($this->rights, $this->groups, array_values(array_filter($this->attributions, static fn (Attribution $attribution): bool => $attribution->id !== $id)), $this->disclosure);
    }

    /**
     * @throws UnknownEntry
     */
    public function attribution(string $id): Attribution
    {
        return array_find($this->attributions, static fn (Attribution $attribution): bool => $attribution->id === $id) ?? throw new UnknownEntry('attribution', $id);
    }

    /**
     * The works used whose terms nobody has checked, for the editors.
     *
     * @return list<Attribution>
     */
    public function attributionsToConfirm(): array
    {
        return array_values(array_filter($this->attributions, static fn (Attribution $attribution): bool => $attribution->rights->isToConfirm()));
    }

    /**
     * Each contributor once, with the roles of all their credits; those without any role, thanked only, are left out.
     *
     * @return list<CreditedContributor>
     */
    public function contributors(): array
    {
        /** @var array<int, CreditedContributor> $found */
        $found = [];
        /** @var array<string, array<array-key, int>> $first the place of the first contributor of a kind and a name */
        $first = [];
        /** @var array<string, array<array-key, array<string, int>>> $byPage the places of a kind and a name, by page */
        $byPage = [];

        foreach ($this->groups as $group) {
            foreach ($group->credits as $credit) {
                if ([] === $credit->roles) {
                    continue;
                }

                $contributor = $credit->contributor;
                $kind = $contributor->kind->value;
                $name = $contributor->name;
                $place = $first[$kind][$name] ?? null;

                // Without a page, the first of the name; with one, whoever has it, or the first when their page is unknown.
                if (null !== $contributor->url && null !== $place && null !== $found[$place]->contributor->url) {
                    $place = $byPage[$kind][$name][$contributor->url] ?? null;
                }

                if (null === $place) {
                    $place = \count($found);
                    $found[] = new CreditedContributor($contributor, $credit->roles);
                    $first[$kind][$name] ??= $place;
                } else {
                    $known = $found[$place];
                    $new = array_filter($credit->roles, static fn (Role $role): bool => !array_any($known->roles, $role->equals(...)));
                    $found[$place] = new CreditedContributor($known->contributor->completedBy($contributor), [...$known->roles, ...$new]);
                }

                if (null !== $contributor->url) {
                    $byPage[$kind][$name][$contributor->url] = $place;
                }
            }
        }

        return array_values($found);
    }

    /**
     * These credits without any line of a contributor, when they ask to be removed: a name without a page removes every
     * contributor of that name. A credit line, a note or a rights holder that names them stays.
     */
    public function withoutContributor(Contributor $contributor): self
    {
        return new self($this->rights, array_map(static fn (CreditGroup $group): CreditGroup => $group->without($contributor), $this->groups), $this->attributions, $this->disclosure);
    }

    /**
     * @param list<string> $ids
     */
    private function check(array $ids, int $max, string $kind): void
    {
        if (\count($ids) > $max) {
            throw InvalidCredits::because(\sprintf('there are over %d %ss', $max, $kind));
        }

        if (array_unique($ids) !== $ids) {
            throw InvalidCredits::because(\sprintf('two %ss have the same id', $kind));
        }
    }
}
