<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes;

use DateTimeZone;
use Phil\ReleaseNotes\Contract\ReadMarkers;
use Phil\ReleaseNotes\Contract\ReleaseNotesStore;
use Phil\ReleaseNotes\Exception\InvalidReleaseNote;
use Psr\Clock\ClockInterface;

/**
 * What a « What's new » panel asks: the latest notes in the reader's locale and for their audience, how many they have
 * not read yet, for the badge, and marking them all read once the panel is opened.
 *
 * What a member read is one moment kept in their settings, never a list of the notes they opened: nothing tracks
 * them note by note.
 */
final readonly class WhatsNew
{
    public const int DEFAULT_LIMIT = 20;

    public const int MAX_LIMIT = 100;

    public const int MAX_MEMBER_LENGTH = 255;

    public function __construct(
        private ReleaseNotesStore $store,
        private ReadMarkers $markers,
        private ClockInterface $clock,
    ) {
    }

    /**
     * The latest notes of a locale that a reader of this audience reads, newest first.
     *
     * @return list<ReleaseNote>
     *
     * @throws InvalidReleaseNote when the locale is malformed or the limit is not 1 to 100
     */
    public function latest(string $locale, Audience $reader, int $limit = self::DEFAULT_LIMIT): array
    {
        if ($limit < 1 || $limit > self::MAX_LIMIT) {
            throw InvalidReleaseNote::because(\sprintf('A page holds 1 to %d notes; %d is out of bounds.', self::MAX_LIMIT, $limit));
        }

        return $this->store->latest(Locale::check($locale), $reader->reads(), $limit);
    }

    /**
     * How many notes of a locale for their audience the member has not read: those announced since they last read,
     * all of them if they never did.
     *
     * @throws InvalidReleaseNote when the member or the locale is malformed
     */
    public function unread(string $member, string $locale, Audience $reader): int
    {
        return $this->store->countSince(Locale::check($locale), $reader->reads(), $this->markers->lastRead($this->member($member))?->setTimezone(new DateTimeZone('UTC')));
    }

    /**
     * Marks every note announced until now as read by the member.
     *
     * @throws InvalidReleaseNote when the member is malformed
     */
    public function markAllRead(string $member): void
    {
        $this->markers->markRead($this->member($member), $this->clock->now()->setTimezone(new DateTimeZone('UTC')));
    }

    private function member(string $member): string
    {
        if ('' === $member || \strlen($member) > self::MAX_MEMBER_LENGTH || 1 === preg_match('/[\x00-\x1F\x7F]/', $member)) {
            throw InvalidReleaseNote::because(\sprintf('A member is named by 1 to %d bytes without a control character; "%s" is not.', self::MAX_MEMBER_LENGTH, mb_substr($member, 0, 40)));
        }

        return $member;
    }
}
