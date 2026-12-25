<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Place;

use Phil\ClassifiedsBundle\Domain\Category\Field;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidMeetingPlace;
use Phil\ClassifiedsBundle\Domain\HttpsAddress;
use Phil\ClassifiedsBundle\Domain\PlainText;

/**
 * A public place the site proposes to hand things over: a library, a station, or a neutral meeting zone, which a city or
 * its police mark out for exchanges between people who do not know each other.
 */
final readonly class MeetingPlace
{
    public const int LABEL_LENGTH = 120;

    public const int ADDRESS_LENGTH = 200;

    public const int NOTE_LENGTH = 500;

    private function __construct(
        public string $key,
        public string $label,
        public string $address,
        public bool $neutralZone,
        public ?string $note,
        public ?string $link,
    ) {
    }

    /**
     * @param string      $label a message of the application's own catalogue, or plain text
     * @param string|null $note  its hours or its rules: a message of the application's own catalogue, or plain text
     * @param string|null $link  the `https` address of the page that presents it
     *
     * @throws InvalidMeetingPlace
     */
    public static function of(string $key, string $label, string $address, bool $neutralZone = false, ?string $note = null, ?string $link = null): self
    {
        if (\strlen($key) > Field::KEY_LENGTH || 1 !== preg_match(Field::KEY_PATTERN, $key)) {
            throw InvalidMeetingPlace::because(\sprintf('The key of a meeting place is 1 to %d lowercase ASCII letters and digits after a letter, in segments separated by "_" or "-"; "%s" is not.', Field::KEY_LENGTH, $key));
        }

        return new self(
            $key,
            self::text($key, 'label', $label, self::LABEL_LENGTH),
            self::text($key, 'address', $address, self::ADDRESS_LENGTH),
            $neutralZone,
            null === $note ? null : self::text($key, 'note', $note, self::NOTE_LENGTH),
            null === $link ? null : HttpsAddress::of($link)
                ?? throw InvalidMeetingPlace::because(\sprintf('The link of the meeting place "%s" is an "https" address; "%s" is not one.', $key, $link)),
        );
    }

    private static function text(string $key, string $option, string $text, int $max): string
    {
        return PlainText::line($text, 1, $max)
            ?? throw InvalidMeetingPlace::because(\sprintf('The %s of the meeting place "%s" is one line of 1 to %d characters.', $option, $key, $max));
    }
}
