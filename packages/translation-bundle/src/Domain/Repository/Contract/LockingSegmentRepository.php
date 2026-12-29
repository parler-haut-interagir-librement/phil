<?php

declare(strict_types=1);

namespace Phil\TranslationBundle\Domain\Repository\Contract;

use Closure;
use Phil\TranslationBundle\Domain\Model\SegmentRecord;
use Phil\TranslationBundle\Domain\Repository\SegmentRepository;
use Phil\TranslationMemory\LanguageTag;
use Throwable;

/**
 * A store several people write to at the same time. Without it, two decisions made at the same moment may both be
 * accepted, the last one written over the other.
 */
interface LockingSegmentRepository extends SegmentRepository
{
    /**
     * Holds one row while it is changed: read again as it is now, written by nobody else until the change is kept. An
     * exception of the change keeps nothing.
     *
     * @template T
     *
     * @param Closure(?SegmentRecord): T $change receives `null` when the store has no such segment
     *
     * @return T
     *
     * @throws Throwable whatever the change throws
     */
    public function locked(string $document, LanguageTag $targetLanguage, string $key, Closure $change): mixed;
}
