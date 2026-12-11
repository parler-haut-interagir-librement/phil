<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Announcement;

use DateTimeImmutable;
use Phil\DigitalSignage\Exception\InvalidSignage;
use Phil\DigitalSignage\Screen\Screen;
use Phil\DigitalSignage\Text;

/**
 * A short message for screens, shown between its start and its end, on the screens it names or on all of them.
 */
final readonly class Announcement
{
    public const int MAX_LENGTH = 280;

    public string $text;

    /**
     * @param list<string> $screens the identifiers of the screens it is shown on; every screen when empty
     *
     * @throws InvalidSignage
     */
    public function __construct(
        public string $id,
        string $text,
        public Priority $priority = Priority::Normal,
        public ?DateTimeImmutable $startsAt = null,
        public ?DateTimeImmutable $endsAt = null,
        public array $screens = [],
    ) {
        $line = Text::line($text, self::MAX_LENGTH);

        if ('' === $id || null === $line || '' === $line) {
            throw InvalidSignage::because('An announcement has an identifier and a text of 280 characters at most.');
        }

        if ($startsAt instanceof DateTimeImmutable && $endsAt instanceof DateTimeImmutable && $endsAt <= $startsAt) {
            throw InvalidSignage::because('An announcement ends after it starts.');
        }

        foreach ($screens as $screen) {
            Screen::assertId($screen);
        }

        $this->text = $line;
    }

    public function isShownAt(string $screen, DateTimeImmutable $now): bool
    {
        return ([] === $this->screens || \in_array($screen, $this->screens, true))
            && (!$this->startsAt instanceof DateTimeImmutable || $this->startsAt <= $now)
            && (!$this->endsAt instanceof DateTimeImmutable || $now < $this->endsAt);
    }

    /**
     * @return array{id: string, text: string, priority: string}
     */
    public function toArray(): array
    {
        return ['id' => $this->id, 'text' => $this->text, 'priority' => $this->priority->value];
    }
}
