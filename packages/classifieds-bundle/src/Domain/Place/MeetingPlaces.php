<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Place;

use Phil\ClassifiedsBundle\Domain\Exception\AdProblem;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidAd;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidMeetingPlace;

/**
 * The public places the site proposes, in the order they are declared.
 *
 * An ad keeps the keys its author chose: a place that left the configuration is no longer shown.
 *
 * @phpstan-type PlaceConfig array{label: ?string, address: string, neutral_zone: bool, note: ?string, link: ?string}
 */
final readonly class MeetingPlaces
{
    public const int MAX = 100;

    /** How many of them one ad names. */
    public const int MAX_PER_AD = 5;

    /**
     * @param array<string, MeetingPlace> $byKey
     */
    private function __construct(
        private array $byKey,
    ) {
    }

    /**
     * @param array<array-key, PlaceConfig> $config
     *
     * @throws InvalidMeetingPlace
     */
    public static function create(array $config): self
    {
        if (\count($config) > self::MAX) {
            throw InvalidMeetingPlace::because(\sprintf('The site proposes at most %d meeting places.', self::MAX));
        }

        $places = [];

        foreach ($config as $key => $place) {
            $place = MeetingPlace::of((string) $key, $place['label'] ?? (string) $key, $place['address'], $place['neutral_zone'], $place['note'], $place['link']);
            $places[$place->key] = $place;
        }

        return new self($places);
    }

    /**
     * @return list<MeetingPlace>
     */
    public function all(): array
    {
        return array_values($this->byKey);
    }

    /**
     * Those of the keys the site still proposes, in its own order.
     *
     * @param list<string> $keys
     *
     * @return list<MeetingPlace>
     */
    public function among(array $keys): array
    {
        return array_values(array_filter($this->byKey, static fn (MeetingPlace $place): bool => \in_array($place->key, $keys, true)));
    }

    /**
     * The keys an author chose, each once and in the order of the site.
     *
     * @param list<string> $keys
     *
     * @return list<string>
     *
     * @throws InvalidAd when there are too many, or the site does not propose one
     */
    public function choose(array $keys): array
    {
        if (\count($keys) > self::MAX_PER_AD || !array_all($keys, fn (string $key): bool => isset($this->byKey[$key]))) {
            throw InvalidAd::because(AdProblem::InvalidMeetingPlace, \sprintf('An ad names at most %d of the meeting places of the site.', self::MAX_PER_AD));
        }

        return array_map(static fn (MeetingPlace $place): string => $place->key, $this->among($keys));
    }
}
