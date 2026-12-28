<?php

declare(strict_types=1);

namespace Phil\ContentExpiry;

use DateTimeInterface;
use Phil\ContentExpiry\Contract\ExpiryStore;
use Phil\ContentExpiry\Internal\Text;
use Phil\ContentExpiry\Record\ExpiryRecord;

/**
 * What the library keeps of a person, to hand over or to erase at their request. It checks no right: the application
 * calls it from its own process.
 */
final readonly class PersonalData
{
    public function __construct(private ExpiryStore $store)
    {
    }

    /**
     * @return list<array{content: string, locale: string, reviews: bool, verified_at: string|null}>
     */
    public function export(string $actor): array
    {
        $actor = Text::actor($actor);

        return array_map(static fn (ExpiryRecord $record): array => [
            'content' => $record->publication->reference->toString(),
            'locale' => $record->publication->locale->value,
            'reviews' => $actor === $record->reviewer,
            'verified_at' => $actor === $record->verifiedBy ? $record->verifiedAt?->format(DateTimeInterface::ATOM) : null,
        ], $this->store->ofPerson($actor));
    }

    /**
     * Takes their identifier out: the contents stay verified, without a name, and without a reviewer.
     */
    public function forget(string $actor): void
    {
        $this->store->forget(Text::actor($actor));
    }
}
