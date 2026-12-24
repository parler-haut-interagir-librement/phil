<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain;

use DateTimeImmutable;
use Phil\PressKitBundle\Domain\Exception\InvalidPressKit;

/**
 * A press release: its key in the address, its title, the date it carries, an optional dateline and summary, its
 * text, and the instant before which it stays under embargo.
 *
 * A release under embargo is kept with the kit but never shown, listed nor put in the archive before its instant; the
 * application that wants journalists to read it earlier gives them a link of its own, such as one of
 * `phil/share-links`.
 */
final readonly class PressRelease
{
    public const int TITLE_LENGTH = 200;

    public const int DATELINE_LENGTH = 120;

    public const int SUMMARY_LENGTH = 500;

    public const int BODY_LENGTH = 50000;

    /** @var non-empty-string */
    public string $key;

    /** @var non-empty-string */
    public string $title;

    public DateTimeImmutable $date;

    public ?DateTimeImmutable $embargo;

    public ?string $dateline;

    public ?string $summary;

    /** @var non-empty-string */
    public string $body;

    /**
     * @param DateTimeImmutable      $date    the date the release carries, kept to the second with its offset: its day never changes
     * @param DateTimeImmutable|null $embargo the instant the release may be read from, kept in UTC to the second
     *
     * @throws InvalidPressKit
     */
    public function __construct(string $key, string $title, DateTimeImmutable $date, string $body, ?DateTimeImmutable $embargo = null, ?string $dateline = null, ?string $summary = null)
    {
        $this->key = Text::key($key, 'key of a press release');
        $this->title = Text::of($title, self::TITLE_LENGTH, 'title of a press release');
        $this->date = Values::dated($date->format(Values::DATED), 'date of a press release');
        $this->body = Text::lines($body, self::BODY_LENGTH, 'text of a press release');
        $this->embargo = $embargo instanceof DateTimeImmutable ? Values::utc($embargo) : null;
        $this->dateline = Text::optional($dateline, self::DATELINE_LENGTH, 'dateline of a press release');
        $this->summary = Text::optional($summary, self::SUMMARY_LENGTH, 'summary of a press release');
    }

    /**
     * Whether the release may be read at this instant: it has no embargo, or its embargo has passed.
     */
    public function isOut(DateTimeImmutable $now): bool
    {
        return !$this->embargo instanceof DateTimeImmutable || $now >= $this->embargo;
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @throws InvalidPressKit
     */
    public static function fromArray(array $values): self
    {
        $embargo = Values::optional($values, 'embargo');

        return new self(
            Values::string($values, 'key'),
            Values::string($values, 'title'),
            Values::dated(Values::string($values, 'date'), 'date of a press release'),
            Values::string($values, 'body'),
            null === $embargo ? null : Values::instant($embargo, 'embargo of a press release'),
            Values::optional($values, 'dateline'),
            Values::optional($values, 'summary'),
        );
    }

    /**
     * @return array{key: string, title: string, date: string, embargo: ?string, dateline: ?string, summary: ?string, body: string}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'title' => $this->title,
            'date' => $this->date->format(Values::DATED),
            'embargo' => $this->embargo?->format(Values::INSTANT),
            'dateline' => $this->dateline,
            'summary' => $this->summary,
            'body' => $this->body,
        ];
    }
}
