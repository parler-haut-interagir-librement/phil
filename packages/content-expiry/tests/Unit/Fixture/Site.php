<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\ContentBundle\Application\Publication\Publication;
use Phil\ContentBundle\Domain\ValueObject\ContentReference;
use Phil\ContentExpiry\Contract\ContentFacts;
use Phil\ContentExpiry\Contract\ContentInspector;

/**
 * The contents of a site, by content and language.
 */
final class Site implements ContentInspector
{
    /** @var array<string, array<string, ContentFacts>> */
    private array $contents = [];

    /** What happens while a content is read: another request, at the worst moment. */
    public ?Closure $meanwhile = null;

    public function put(Publication $publication, ContentFacts $facts): void
    {
        $this->contents[$publication->reference->toString()][$publication->locale->value] = $facts;
    }

    public function delete(Publication $publication): void
    {
        unset($this->contents[$publication->reference->toString()]);
    }

    #[Override]
    public function inspect(Publication $publication): ?ContentFacts
    {
        $languages = $this->contents[$publication->reference->toString()] ?? null;

        if ($this->meanwhile instanceof Closure) {
            $meanwhile = $this->meanwhile;
            $this->meanwhile = null;
            $meanwhile();
        }

        return null === $languages ? null : $languages[$publication->locale->value] ?? new ContentFacts(null, null);
    }

    #[Override]
    public function languagesOf(ContentReference $reference): array
    {
        return array_map(static fn (string $locale): Publication => Publication::of($reference, $locale), array_keys($this->contents[$reference->toString()] ?? []));
    }

    #[Override]
    public function online(string $kind): iterable
    {
        foreach ($this->contents as $name => $languages) {
            foreach ($languages as $locale => $facts) {
                if ($facts->isOnline() && str_starts_with($name, $kind.':')) {
                    yield Publication::of(ContentReference::fromString($name), $locale);
                }
            }
        }
    }
}
