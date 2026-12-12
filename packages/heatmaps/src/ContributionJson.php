<?php

declare(strict_types=1);

namespace Phil\Heatmaps;

use JsonException;
use Phil\Heatmaps\Exception\InvalidContribution;
use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use stdClass;

/**
 * Reads the beacon a page sends: `{"path": "/shop", "clicks": [[0.5, 0.25]], "scroll": 0.8}`, `clicks` and `scroll`
 * optional. Any other field is refused, so that a script cannot slip an identifier or a typed text into it.
 */
final readonly class ContributionJson
{
    public const int DEFAULT_MAX_BYTES = 16_384;

    public const int DEFAULT_MAX_CLICKS = 100;

    public const int MAX_PATH_BYTES = 2_048;

    private const array FIELDS = ['path', 'clicks', 'scroll'];

    public function __construct(
        private int $maxBytes = self::DEFAULT_MAX_BYTES,
        private int $maxClicks = self::DEFAULT_MAX_CLICKS,
    ) {
        if ($maxBytes < 1 || $maxClicks < 1) {
            throw InvalidHeatmapValue::because('A contribution is allowed at least one byte and one click.');
        }
    }

    public function decode(string $json): Contribution
    {
        if (\strlen($json) > $this->maxBytes) {
            throw InvalidContribution::because(\sprintf('A contribution is at most %d bytes; this one is %d.', $this->maxBytes, \strlen($json)));
        }

        try {
            $document = json_decode($json, false, 4, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidContribution::because('A contribution is a JSON object nested no deeper than its clicks: '.$jsonException->getMessage());
        }

        if (!$document instanceof stdClass) {
            throw InvalidContribution::because('A contribution is a JSON object.');
        }

        $fields = get_object_vars($document);
        $unknown = array_diff(array_keys($fields), self::FIELDS);

        if ([] !== $unknown) {
            throw InvalidContribution::because(\sprintf('A contribution has no field "%s".', implode('", "', $unknown)));
        }

        return new Contribution(
            $this->path($fields['path'] ?? null),
            $this->clicks($fields['clicks'] ?? []),
            $this->scroll($fields['scroll'] ?? null),
        );
    }

    private function path(mixed $path): string
    {
        if (!\is_string($path) || !str_starts_with($path, '/')) {
            throw InvalidContribution::because('The path of a contribution is a string that starts with "/".');
        }

        if (\strlen($path) > self::MAX_PATH_BYTES) {
            throw InvalidContribution::because(\sprintf('The path of a contribution is at most %d bytes.', self::MAX_PATH_BYTES));
        }

        return $path;
    }

    /**
     * @return list<Point>
     */
    private function clicks(mixed $clicks): array
    {
        if (!\is_array($clicks)) {
            throw InvalidContribution::because('The clicks of a contribution are a list.');
        }

        if (\count($clicks) > $this->maxClicks) {
            throw InvalidContribution::because(\sprintf('A contribution has at most %d clicks.', $this->maxClicks));
        }

        $points = [];

        foreach ($clicks as $click) {
            $x = \is_array($click) && 2 === \count($click) ? $this->fraction($click[0]) : null;
            $y = \is_array($click) && 2 === \count($click) ? $this->fraction($click[1]) : null;

            if (null === $x || null === $y) {
                throw InvalidContribution::because('A click is a pair of fractions from 0 to 1, [x, y].');
            }

            $points[] = Point::of($x, $y);
        }

        return $points;
    }

    private function scroll(mixed $scroll): ?ScrollBand
    {
        if (null === $scroll) {
            return null;
        }

        $depth = $this->fraction($scroll);

        if (null === $depth) {
            throw InvalidContribution::because('The scroll depth of a contribution is a fraction from 0 to 1.');
        }

        return ScrollBand::ofDepth($depth);
    }

    private function fraction(mixed $value): ?float
    {
        if (\is_int($value)) {
            $value = (float) $value;
        }

        return \is_float($value) && Point::isFraction($value) ? $value : null;
    }
}
