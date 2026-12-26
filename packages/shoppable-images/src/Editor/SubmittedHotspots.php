<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Editor;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\Hotspot;
use Phil\ShoppableImages\Position;
use Phil\ShoppableImages\ShoppableImage;

/**
 * The hotspots a user sent with the editor, read from the request: valid, or kept as typed with their problems so the
 * editor shows them again.
 *
 * A row left blank or marked for removal is dropped. The order of the rows is the reading order of the hotspots. The
 * application checks the user's right and the CSRF token before it reads them, and says what no hotspot at all means:
 * a `ShoppableImage` has at least one.
 */
final readonly class SubmittedHotspots
{
    private const int MAX_ROWS = 4 * ShoppableImage::MAX_HOTSPOTS;

    private const int MAX_TYPED_LENGTH = 255;

    /**
     * @param list<HotspotDraft>  $drafts
     * @param list<Hotspot>       $valid
     * @param HotspotProblem|null $problem what is wrong with the whole, rather than with one hotspot
     */
    private function __construct(
        public array $drafts,
        private array $valid,
        public ?HotspotProblem $problem,
    ) {
    }

    /**
     * @param mixed $submitted the value of the editor's field, `$request->request->all()['hotspots'] ?? null` by default
     */
    public static function read(mixed $submitted): self
    {
        // The editor always sends a row: without one, an empty answer would erase every hotspot of the image.
        if (!\is_array($submitted) || [] === $submitted) {
            return new self([], [], HotspotProblem::Malformed);
        }

        $problem = \count($submitted) > self::MAX_ROWS ? HotspotProblem::TooMany : null;
        $drafts = [];
        $valid = [];

        foreach (\array_slice($submitted, 0, self::MAX_ROWS) as $row) {
            if (!\is_array($row)) {
                $problem = HotspotProblem::Malformed;

                continue;
            }
            if (isset($row['remove'])) {
                continue;
            }
            $sku = self::typed($row, 'sku');
            $left = self::typed($row, 'left');
            $top = self::typed($row, 'top');
            if (\in_array(null, [$sku, $left, $top], true)) {
                $problem = HotspotProblem::Malformed;

                continue;
            }
            if (['', '', ''] === [$sku, $left, $top]) {
                continue;
            }

            $x = self::hundredths($left);
            $y = self::hundredths($top);
            $problems = [];
            if (!Hotspot::isSku($sku)) {
                $problems[] = HotspotProblem::Sku;
            }
            if (null === $x) {
                $problems[] = HotspotProblem::Left;
            }
            if (null === $y) {
                $problems[] = HotspotProblem::Top;
            }
            // A number field shows only a point; a value typed with a comma would come back blank.
            $drafts[] = new HotspotDraft($sku, str_replace(',', '.', $left), str_replace(',', '.', $top), $problems);
            if ([] === $problems) {
                $valid[] = new Hotspot(new Position($x, $y), $sku);
            }
        }

        if (null === $problem && \count($drafts) > ShoppableImage::MAX_HOTSPOTS) {
            $problem = HotspotProblem::TooMany;
        }

        return new self($drafts, $valid, $problem);
    }

    public function isValid(): bool
    {
        return !$this->problem instanceof HotspotProblem && \count($this->valid) === \count($this->drafts);
    }

    /**
     * @return list<Hotspot> in reading order, empty when the user removed them all
     *
     * @throws InvalidShoppableImage when they are not valid
     */
    public function hotspots(): array
    {
        if (!$this->isValid()) {
            throw InvalidShoppableImage::because('The submitted hotspots are not valid: show them again in the editor.');
        }

        return $this->valid;
    }

    /**
     * @param array<array-key, mixed> $row
     */
    private static function typed(array $row, string $field): ?string
    {
        $value = $row[$field] ?? null;

        // One byte more than the limit is kept, so a value cut here is still refused as too long.
        return \is_string($value) ? substr(trim($value), 0, self::MAX_TYPED_LENGTH + 1) : null;
    }

    /**
     * Read digit by digit, without a float: a position typed is the position kept. A number field also sends `.5`.
     */
    private static function hundredths(string $percents): ?int
    {
        if (1 !== preg_match('/^(?=.)(?<whole>\d{0,3})(?:[.,](?<fraction>\d{1,2}))?$/', $percents, $match)) {
            return null;
        }
        $hundredths = (int) ($match['whole'].str_pad($match['fraction'] ?? '', 2, '0'));

        return $hundredths <= 10_000 ? $hundredths : null;
    }
}
