<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\TranslationBundle\Domain\Model\SegmentRecord;
use Phil\TranslationBundle\Domain\Repository\SegmentRepository;
use Phil\TranslationBundle\Infrastructure\Memory\InMemorySegmentRepository;
use Phil\TranslationMemory\LanguageTag;

/**
 * The records in memory, and how many were saved.
 */
final class Segments implements SegmentRepository
{
    public int $saved = 0;

    /** @var Closure(int): void|null what someone else does after a save, given how many records are saved so far */
    public ?Closure $meanwhile = null;

    private readonly InMemorySegmentRepository $records;

    public function __construct()
    {
        $this->records = new InMemorySegmentRepository();
    }

    #[Override]
    public function forDocument(string $document, LanguageTag $targetLanguage): array
    {
        return $this->records->forDocument($document, $targetLanguage);
    }

    #[Override]
    public function save(SegmentRecord ...$records): void
    {
        $this->saved += \count($records);
        $this->records->save(...$records);
        $this->meanwhile?->__invoke($this->saved);
    }

    #[Override]
    public function remove(SegmentRecord ...$records): void
    {
        $this->records->remove(...$records);
    }
}
