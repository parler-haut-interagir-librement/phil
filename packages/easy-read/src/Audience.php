<?php

declare(strict_types=1);

namespace Phil\EasyRead;

use Phil\EasyRead\Exception\InvalidVersion;

/**
 * The readers a version is written for, and what stands between them and the source: the first step of CAN-ASC-3.1:2025
 * and of ISO 24495-1, before a word is written. A version names its audience, such as "parents of a new pupil" or
 * "adults learning French", and at least one barrier, such as "long sentences", "legal terms" or "French is not their
 * first language".
 *
 * The description is one line of 1 to 500 characters; there are 1 to 20 barriers, each one line, each once.
 */
final readonly class Audience
{
    public const int MAX_BARRIERS = 20;

    public string $description;

    /** @var list<string> */
    public array $barriers;

    /**
     * @param list<string> $barriers
     */
    public function __construct(string $description, array $barriers)
    {
        $this->description = Text::line($description, 'The description of an audience');

        $kept = [];

        foreach ($barriers as $barrier) {
            $barrier = Text::line($barrier, 'A barrier');

            if (\in_array($barrier, $kept, true)) {
                throw InvalidVersion::because('Each barrier is named once.');
            }

            $kept[] = $barrier;
        }

        if ([] === $kept || \count($kept) > self::MAX_BARRIERS) {
            throw InvalidVersion::because(\sprintf('An audience names 1 to %d barriers between its readers and the source.', self::MAX_BARRIERS));
        }

        $this->barriers = $kept;
    }

    /**
     * @return array{description: string, barriers: list<string>}
     */
    public function toArray(): array
    {
        return ['description' => $this->description, 'barriers' => $this->barriers];
    }
}
