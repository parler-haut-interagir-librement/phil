<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\TranslationBundle\Domain\Model\SegmentRecord;
use Phil\TranslationBundle\Domain\Repository\Contract\LockingSegmentRepository;
use Phil\TranslationBundle\Infrastructure\Memory\InMemorySegmentRepository;
use Phil\TranslationMemory\LanguageTag;

/**
 * The records in memory, and how many were saved.
 */
final class Segments implements LockingSegmentRepository
{
    public int $saved = 0;

    /** @var Closure(int): void|null what someone else does after a save, given how many records are saved so far */
    public ?Closure $meanwhile = null;

    /** @var Closure(): void|null what someone else does just before a row is held, once */
    public ?Closure $beforeChange = null;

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

    #[Override]
    public function locked(string $document, LanguageTag $targetLanguage, string $key, Closure $change): mixed
    {
        [$before, $this->beforeChange] = [$this->beforeChange, null];
        $before?->__invoke();
        $record = array_find($this->forDocument($document, $targetLanguage), static fn (SegmentRecord $record): bool => $record->key() === $key);
        $result = $change($record);

        if ($record instanceof SegmentRecord) {
            $this->save($record);
        }

        return $result;
    }
}
