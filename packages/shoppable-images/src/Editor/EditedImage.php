<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Editor;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\Html;
use Phil\ShoppableImages\ShoppableImage;

/**
 * An image in the editor: unlike a `ShoppableImage`, it may have no hotspot yet, or hotspots still to correct.
 */
final readonly class EditedImage
{
    /**
     * @param list<HotspotDraft>  $drafts
     * @param HotspotProblem|null $problem what is wrong with the hotspots as a whole
     *
     * @throws InvalidShoppableImage without a source, a text alternative or a size
     */
    public function __construct(
        public string $source,
        public string $alternative,
        public int $width,
        public int $height,
        public array $drafts = [],
        public ?HotspotProblem $problem = null,
    ) {
        Html::checkImage($source, $alternative, $width, $height);
    }

    public static function of(ShoppableImage $image): self
    {
        return new self(
            $image->source,
            $image->alternative,
            $image->width,
            $image->height,
            array_map(HotspotDraft::of(...), $image->hotspots),
        );
    }

    /**
     * The same image with the hotspots the user sent, to show them again with their problems. A submission that could
     * not be read keeps the hotspots the image had.
     */
    public function with(SubmittedHotspots $submitted): self
    {
        $drafts = HotspotProblem::Malformed === $submitted->problem ? $this->drafts : $submitted->drafts;

        return clone ($this, ['drafts' => $drafts, 'problem' => $submitted->problem]);
    }
}
