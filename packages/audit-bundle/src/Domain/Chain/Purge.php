<?php

declare(strict_types=1);

namespace Phil\AuditBundle\Domain\Chain;

use DateInterval;
use DateMalformedIntervalStringException;
use DateTimeImmutable;
use DateTimeZone;
use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * The removal of a segment's rows, from its first row to its anchored head, as the purge row of the service segment
 * records it. Verification reads it back to retire the anchors of the rows removed and to take up the chain after them.
 *
 * Its payload is the bundle's own, not the application's: verification reads it without a `PayloadReader`, so its
 * encoding is fixed here under {@see self::VERSION}, a one-way door like the application's serialization.
 */
final readonly class Purge
{
    /** The serialization version of a purge row's payload. */
    public const string VERSION = 'phil-audit-purge-1';

    /** The action of a purge row's facts; its subject is the segment purged, under {@see self::SUBJECT_TYPE}. */
    public const string ACTION = 'audit.purge';

    public const string SUBJECT_TYPE = 'audit.segment';

    private const array KEYS = ['segment', 'first_sequence', 'first_hash', 'head_sequence', 'head_hash', 'head_recorded_at'];

    public function __construct(
        public string $segment,
        public int $firstSequence,
        public string $firstHash,
        public int $headSequence,
        public string $headHash,
        public DateTimeImmutable $headRecordedAt,
        public DateTimeImmutable $purgedAt,
    ) {
    }

    /**
     * A retention: an ISO 8601 duration above zero. A purge with none would remove every anchored segment.
     *
     * @throws InvalidValue when the duration does not read or is not above zero
     */
    public static function retention(string $duration): DateInterval
    {
        try {
            $interval = new DateInterval($duration);
        } catch (DateMalformedIntervalStringException) {
            $interval = null;
        }

        $epoch = new DateTimeImmutable('@0');

        if (!$interval instanceof DateInterval || $epoch->add($interval) <= $epoch) {
            throw InvalidValue::because(\sprintf('A retention is an ISO 8601 duration above zero, such as P7Y; "%s" is not.', $duration));
        }

        return $interval;
    }

    /**
     * The purge of a segment from its first row to its head, at an instant.
     */
    public static function of(AuditRow $first, AuditRow $head, DateTimeImmutable $at): self
    {
        return new self($head->segment, $first->sequence, $first->hash, $head->sequence, $head->hash, $head->recordedAt, $at);
    }

    /**
     * The purge a row records, `null` for a row that is not a purge row or whose payload does not read: such a row
     * retires no anchor, so the rows it claims to have removed stay missing, an alarm.
     */
    public static function fromRow(AuditRow $row): ?self
    {
        if (RowKind::Purge !== $row->kind || self::VERSION !== $row->version) {
            return null;
        }

        $fields = [];

        foreach (explode("\n", $row->payload) as $line) {
            [$key, $value] = explode('=', $line, 2) + [1 => ''];
            $fields[$key] = $value;
        }

        // No value holds a line feed, the payload being split on them: `$` ends each one.
        if (self::KEYS !== array_keys($fields)
            || 1 !== preg_match('/^[a-z0-9][a-z0-9._-]{0,63}$/', $fields['segment'])
            || 1 !== preg_match('/^[1-9]\d{0,17}$/', $fields['first_sequence'])
            || 1 !== preg_match('/^[1-9]\d{0,17}$/', $fields['head_sequence'])
            || 1 !== preg_match('/^[0-9a-f]{64}$/', $fields['first_hash'])
            || 1 !== preg_match('/^[0-9a-f]{64}$/', $fields['head_hash'])
            // The shape first: `createFromFormat()` throws on a NUL byte rather than refuse it.
            || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/', $fields['head_recorded_at'])) {
            return null;
        }

        $firstSequence = (int) $fields['first_sequence'];
        $headSequence = (int) $fields['head_sequence'];
        $headRecordedAt = DateTimeImmutable::createFromFormat(AuditRow::INSTANT, $fields['head_recorded_at'], new DateTimeZone('UTC'));

        // An instant that does not read back as written, such as 30 February, is refused rather than moved.
        if ($firstSequence > $headSequence || !$headRecordedAt instanceof DateTimeImmutable || $headRecordedAt->format(AuditRow::INSTANT) !== $fields['head_recorded_at']) {
            return null;
        }

        return new self($fields['segment'], $firstSequence, $fields['first_hash'], $headSequence, $fields['head_hash'], $headRecordedAt, $row->recordedAt);
    }

    /**
     * The payload of the purge row: one `key=value` line per field, in a fixed order, none of which holds a line break.
     */
    public function payload(): string
    {
        return implode("\n", [
            'segment='.$this->segment,
            'first_sequence='.$this->firstSequence,
            'first_hash='.$this->firstHash,
            'head_sequence='.$this->headSequence,
            'head_hash='.$this->headHash,
            'head_recorded_at='.$this->headRecordedAt->setTimezone(new DateTimeZone('UTC'))->format(AuditRow::INSTANT),
        ]);
    }

    /**
     * Whether the anchor was written for the rows this purge removed: it starts at their first row, and was written no
     * later than the purge.
     */
    public function retires(Anchor $anchor): bool
    {
        return hash_equals($this->firstHash, $anchor->firstHash) && $anchor->periodEnd <= $this->purgedAt;
    }
}
