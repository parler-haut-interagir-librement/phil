<?php

declare(strict_types=1);

namespace Phil\PageProtection;

use DateTimeImmutable;
use Phil\PageProtection\Exception\InvalidProtection;

/**
 * One protection of a page for one gesture: the level a person passes to act, the reason, who protected and when, and
 * an end when it has one. It holds from its start, included, to its end, excluded. A protection of editing may cascade
 * to the pages the protected page includes.
 */
final readonly class Protection
{
    public const int MAX_REASON = 500;

    public const int MAX_ACTOR_BYTES = 255;

    public string $reason;

    /**
     * @throws InvalidProtection when the subject or the actor is not an identifier, the reason is empty or longer than
     *                           500 characters, the end does not follow the start, or a gesture other than editing
     *                           cascades
     */
    public function __construct(
        public string $subject,
        public Gesture $gesture,
        public string $level,
        string $reason,
        public string $protectedBy,
        public DateTimeImmutable $since,
        public ?DateTimeImmutable $until = null,
        public bool $cascade = false,
    ) {
        Subject::check($subject);
        self::actor($protectedBy);
        $this->reason = self::reason($reason);

        if ($until instanceof DateTimeImmutable && $until <= $since) {
            throw InvalidProtection::because('the end of a protection must follow its start');
        }

        if ($cascade && !$gesture->cascades()) {
            throw InvalidProtection::because('only a protection of editing cascades to the included pages');
        }
    }

    /**
     * Whether the protection holds at that instant: from its start, included, to its end, excluded.
     */
    public function holdsAt(DateTimeImmutable $at): bool
    {
        return $this->since <= $at && (!$this->until instanceof DateTimeImmutable || $at < $this->until);
    }

    /**
     * Whether the protection reached its end at that instant.
     */
    public function hasExpiredAt(DateTimeImmutable $at): bool
    {
        return $this->until instanceof DateTimeImmutable && $this->until <= $at;
    }

    /**
     * The same protection, kept for another member: the erasure of a person keeps the protections they set.
     */
    public function withProtector(string $member): self
    {
        return new self($this->subject, $this->gesture, $this->level, $this->reason, $member, $this->since, $this->until, $this->cascade);
    }

    /**
     * The reason, trimmed: between 1 and 500 characters.
     *
     * @throws InvalidProtection when it is empty once trimmed, longer than 500 characters or not UTF-8
     */
    public static function reason(string $reason): string
    {
        $trimmed = trim($reason);

        if ('' === $trimmed || !mb_check_encoding($trimmed, 'UTF-8') || mb_strlen($trimmed, 'UTF-8') > self::MAX_REASON) {
            throw InvalidProtection::because('the reason must hold between 1 and 500 characters of UTF-8');
        }

        return $trimmed;
    }

    /**
     * A member's stable identifier, never an email address: between 1 and 255 bytes, without a control character.
     *
     * @throws InvalidProtection when it is not
     */
    public static function actor(string $member): string
    {
        if ('' === $member || \strlen($member) > self::MAX_ACTOR_BYTES || 1 === preg_match('/[\x00-\x1F\x7F]/', $member)) {
            throw InvalidProtection::because('a member identifier is empty, longer than 255 bytes or holds a control character');
        }

        return $member;
    }
}
