<?php

declare(strict_types=1);

namespace Phil\Credits;

use Phil\Credits\Exception\InvalidCredits;
use Phil\Credits\Internal\Text;

/**
 * Who is credited: the name as they ask to be credited, which may be a pen name, the form of it used to sort, and their
 * page. It names someone in one work; it is not a profile shared between works.
 */
final readonly class Contributor
{
    public const int NAME = 200;

    private function __construct(
        public ContributorKind $kind,
        public string $name,
        public ?string $sortName,
        public ?string $url,
    ) {
    }

    /**
     * @param string|null $sortName such as "Writer, Ann"
     * @param string|null $url      an http or https address
     *
     * @throws InvalidCredits
     */
    public static function person(string $name, ?string $sortName = null, ?string $url = null): self
    {
        return self::of(ContributorKind::Person, $name, $sortName, $url);
    }

    /**
     * @throws InvalidCredits
     */
    public static function organization(string $name, ?string $sortName = null, ?string $url = null): self
    {
        return self::of(ContributorKind::Organization, $name, $sortName, $url);
    }

    /**
     * @throws InvalidCredits
     */
    public static function of(ContributorKind $kind, string $name, ?string $sortName = null, ?string $url = null): self
    {
        return new self(
            $kind,
            Text::line($name, 'name', self::NAME),
            null === $sortName ? null : Text::line($sortName, 'sort name', self::NAME),
            null === $url ? null : Text::url($url, 'address of the contributor'),
        );
    }

    /**
     * Whether both name the same contributor: one kind, one name, and no two different pages.
     */
    public function isSameAs(self $other): bool
    {
        return $this->kind === $other->kind && $this->name === $other->name
            && (null === $this->url || null === $other->url || $this->url === $other->url);
    }

    /**
     * This contributor, with the sort name and the page of the other where it has none.
     */
    public function completedBy(self $other): self
    {
        return new self($this->kind, $this->name, $this->sortName ?? $other->sortName, $this->url ?? $other->url);
    }
}
