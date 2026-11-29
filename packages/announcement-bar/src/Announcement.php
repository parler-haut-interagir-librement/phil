<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar;

use DateTimeImmutable;
use Phil\AnnouncementBar\Exception\InvalidAnnouncement;

/**
 * One message of the announcement bar: a line of plain text with an optional link, a level, the period it is shown
 * in and its audience. Its text is plain: the application escapes it like any other text when it renders the bar.
 *
 * A visitor who closes a dismissible announcement does not see it again until its text, link or level changes: the
 * dismissal is kept under `dismissalKey()`, the identifier and a fingerprint of what the visitor read.
 */
final readonly class Announcement
{
    /** The longest message, in characters: a bar holds one line on a wide screen and two or three on a phone. */
    public const int MAX_MESSAGE_LENGTH = 280;

    /** The pattern of an identifier: lowercase ASCII letters, digits and inner hyphens, 64 at most. */
    public const string ID_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{0,62}[a-z0-9])?$/D';

    public string $message;

    private string $fingerprint;

    /**
     * @param string                 $id          chosen by the application, stable while the announcement is edited
     * @param DateTimeImmutable|null $startsAt    shown from this instant; at once when null
     * @param DateTimeImmutable|null $endsAt      shown until this instant, excluded; with no end when null
     * @param bool                   $dismissible whether the visitor may close it; an announcement that must stay in
     *                                            view, such as an outage notice, sets false
     *
     * @throws InvalidAnnouncement when the identifier or the message is outside its bounds, or the end is not after
     *                             the start
     */
    public function __construct(
        public string $id,
        string $message,
        public Level $level = Level::Info,
        public ?AnnouncementLink $link = null,
        public ?DateTimeImmutable $startsAt = null,
        public ?DateTimeImmutable $endsAt = null,
        public Audience $audience = new Audience(),
        public bool $dismissible = true,
    ) {
        if (1 !== preg_match(self::ID_PATTERN, $id)) {
            throw InvalidAnnouncement::because(\sprintf('The identifier "%s" is 1 to 64 lowercase letters, digits and inner hyphens.', mb_substr($id, 0, 70)));
        }

        if ($startsAt instanceof DateTimeImmutable && $endsAt instanceof DateTimeImmutable && $endsAt <= $startsAt) {
            throw InvalidAnnouncement::because(\sprintf('The announcement "%s" ends after it starts.', $id));
        }

        $this->message = Text::line($message, self::MAX_MESSAGE_LENGTH, 'message');
        $this->fingerprint = substr(hash('sha256', implode("\0", [
            $level->value,
            $this->message,
            $link->target ?? '',
            $link->label ?? '',
        ])), 0, 16);
    }

    /**
     * Whether the announcement is in its period at `$now`: from its start, included, to its end, excluded.
     */
    public function isLiveAt(DateTimeImmutable $now): bool
    {
        return (!$this->startsAt instanceof DateTimeImmutable || $this->startsAt <= $now) && (!$this->endsAt instanceof DateTimeImmutable || $now < $this->endsAt);
    }

    /**
     * Whether `$visitor` sees the announcement at `$now`: it is live, the visitor is in its audience, and they have
     * not closed this version of it.
     */
    public function isShownTo(Visitor $visitor, DateTimeImmutable $now): bool
    {
        return $this->isLiveAt($now)
            && $this->audience->matches($visitor)
            && (!$this->dismissible || !$visitor->dismissals->has($this));
    }

    /**
     * Sixteen hexadecimal digits that change when the text, the link or the level changes, and only then.
     */
    public function fingerprint(): string
    {
        return $this->fingerprint;
    }

    /**
     * The key a dismissal is kept under: `<id>.<fingerprint>`.
     */
    public function dismissalKey(): string
    {
        return $this->id.'.'.$this->fingerprint;
    }
}
