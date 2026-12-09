<?php

declare(strict_types=1);

namespace Phil\EasyRead;

use Override;
use Phil\EasyRead\Contract\EasyReadStoreInterface;

/**
 * The store of tests and scripts: the versions in an array, gone with the process.
 */
final class InMemoryEasyReadStore implements EasyReadStoreInterface
{
    /** @var array<string, Version> by identifier, in the order they were first saved */
    private array $versions = [];

    #[Override]
    public function find(string $version): ?Version
    {
        return $this->versions[$version] ?? null;
    }

    #[Override]
    public function save(Version $version): void
    {
        $this->versions[$version->id] = $version;
    }

    #[Override]
    public function versionsOf(ContentRef $content, int $limit, int $offset): array
    {
        return \array_slice(array_values(array_filter($this->versions, static fn (Version $version): bool => $version->content->equals($content))), $offset, $limit);
    }

    #[Override]
    public function findValidated(ContentRef $content, Level $level, string $locale): ?Version
    {
        return array_find(
            $this->versions,
            static fn (Version $version): bool => Status::Validated === $version->status && $level === $version->level && $locale === $version->locale && $version->content->equals($content),
        );
    }

    #[Override]
    public function versionsInvolving(string $member): array
    {
        return array_values(array_filter($this->versions, static fn (Version $version): bool => $version->involves($member)));
    }

    #[Override]
    public function forgetContent(ContentRef $content): void
    {
        $this->versions = array_filter($this->versions, static fn (Version $version): bool => !$version->content->equals($content));
    }

    #[Override]
    public function forgetMember(string $member): void
    {
        $this->versions = array_map(static fn (Version $version): Version => $version->withoutMember($member), $this->versions);
    }
}
