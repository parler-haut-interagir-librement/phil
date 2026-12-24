<?php

declare(strict_types=1);

namespace Phil\TranslationMemory\Xliff;

use Phil\TranslationMemory\Exception\InvalidLanguage;
use Phil\TranslationMemory\Fingerprint;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationMemory\Segment;
use Phil\TranslationMemory\SegmentState;
use Phil\TranslationMemory\Text;

/**
 * Merges the targets of an imported XLIFF file into the segments of a document.
 *
 * A unit is applied to the segment of its key when the segment's source has the same words as the unit's — the file
 * was made from the current source —, and when it brings a target: as suggested, translated or reviewed, as the file
 * says. Tags the source does not hold are left out of the target, so a file cannot bring markup the document never
 * had. Every other unit is skipped, with its reason.
 *
 * A segment whose target changed since the export keeps it: a unit that brings another text is a {@see Conflict}. The
 * unit's fingerprint says whether it changed; without one — an older export, XLIFF 1.2, a tool that dropped it —, any
 * target the segment has counts as changed.
 */
final class XliffMerge
{
    private function __construct()
    {
    }

    /**
     * @param iterable<Segment> $segments
     * @param list<int>         $held     the positions in the file of the units nobody decided on: one that would be applied
     *                                    is a conflict, whatever its fingerprint
     *
     * @throws InvalidLanguage when a language is given and the file's is another
     */
    public static function merge(iterable $segments, XliffFile $file, ?LanguageTag $sourceLanguage = null, ?LanguageTag $targetLanguage = null, array $held = []): MergeResult
    {
        if ($sourceLanguage instanceof LanguageTag && !$file->sourceLanguage->equals($sourceLanguage)) {
            throw InvalidLanguage::mismatch('source', $sourceLanguage->value, $file->sourceLanguage->value);
        }

        if ($targetLanguage instanceof LanguageTag && !($file->targetLanguage?->equals($targetLanguage) ?? false)) {
            throw InvalidLanguage::mismatch('target', $targetLanguage->value, $file->targetLanguage->value ?? 'none');
        }

        $byKey = [];

        foreach ($segments as $segment) {
            $byKey[$segment->key] = $segment;
        }

        $applied = [];
        $skipped = [];
        $conflicts = [];

        foreach ($file->units as $position => $unit) {
            $segment = $byKey[$unit->key] ?? null;
            $target = null === $segment || null === $unit->target ? '' : InlineCodes::restrictTo($unit->target, $segment->source);
            $reason = match (true) {
                !$segment instanceof Segment => SkipReason::UnknownKey,
                Text::plain($segment->source) !== Text::plain($unit->source) => SkipReason::SourceChanged,
                !Text::hasWords($target) => SkipReason::NoTarget,
                self::isUnchanged($segment, $unit, $target) => SkipReason::Unchanged,
                default => null,
            };

            if (null !== $reason) {
                $skipped[] = new Skipped($unit->key, $reason);

                continue;
            }

            if (\in_array($position, $held, true) || self::isConflict($segment, $unit, $target)) {
                $conflicts[] = new Conflict($segment, $target, $unit->state);

                continue;
            }

            $byKey[$unit->key] = match ($unit->state) {
                SegmentState::Translated => $segment->translate($target),
                SegmentState::Reviewed => $segment->translate($target)->review(),
                default => $segment->suggest($target),
            };
            $applied[] = $unit->key;
        }

        return new MergeResult(array_values($byKey), $applied, $skipped, $conflicts);
    }

    /**
     * Whether the unit brings the target the segment has, in the same state or only proposed.
     */
    private static function isUnchanged(Segment $segment, XliffUnit $unit, string $target): bool
    {
        return Text::normalize(InlineCodes::canonical($target)) === Text::normalize(InlineCodes::canonical($segment->target ?? '')) && (SegmentState::Suggested === $unit->state || $unit->state === $segment->state);
    }

    /**
     * Whether the unit would replace a target it was not made from by another text.
     */
    private static function isConflict(Segment $segment, XliffUnit $unit, string $target): bool
    {
        $current = $segment->target ?? '';

        if (InlineCodes::canonical($target) === InlineCodes::canonical($current)) {
            return false;
        }

        return $unit->targetFingerprint instanceof Fingerprint ? !$unit->targetFingerprint->equals(Fingerprint::exact($current)) : null !== $segment->target;
    }
}
