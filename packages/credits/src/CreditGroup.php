<?php

declare(strict_types=1);

namespace Phil\Credits;

use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Internal\Text;

/**
 * The credits under one heading, in the order they are given. A group that names one role in its heading, such as a list
 * of playtesters, may hide the role of each line.
 */
final readonly class CreditGroup
{
    public const int CREDITS = 5000;

    /**
     * @param list<Credit> $credits
     */
    private function __construct(
        public string $id,
        public StandardGroup|LocalizedText $heading,
        public array $credits,
        public bool $showRoles,
    ) {
        if (\count($credits) > self::CREDITS) {
            throw InvalidCredits::because(\sprintf('a group has over %d credits', self::CREDITS));
        }
    }

    /**
     * A group of the usual ones, whose id is its value.
     *
     * @param list<Credit> $credits
     *
     * @throws InvalidCredits
     */
    public static function standard(StandardGroup $group, array $credits = [], bool $showRoles = true): self
    {
        return new self($group->value, $group, $credits, $showRoles);
    }

    /**
     * @param list<Credit> $credits
     *
     * @throws InvalidCredits
     */
    public static function of(string $id, StandardGroup|LocalizedText $heading, array $credits = [], bool $showRoles = true): self
    {
        return new self(Text::id($id, 'group id'), $heading, $credits, $showRoles);
    }

    /**
     * @throws InvalidCredits
     */
    public function with(Credit ...$credits): self
    {
        return new self($this->id, $this->heading, [...$this->credits, ...array_values($credits)], $this->showRoles);
    }

    /**
     * This group without the credits of a contributor.
     */
    public function without(Contributor $contributor): self
    {
        return new self($this->id, $this->heading, array_values(array_filter($this->credits, static fn (Credit $credit): bool => !$credit->contributor->isSameAs($contributor))), $this->showRoles);
    }

    public function title(Terms $terms): string
    {
        return $this->heading instanceof StandardGroup ? $terms->group($this->heading) : $this->heading->in($terms->language);
    }
}
