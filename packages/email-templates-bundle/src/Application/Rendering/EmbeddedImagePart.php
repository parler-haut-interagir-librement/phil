<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Application\Rendering;

use Symfony\Component\Mime\Part\DataPart;

/**
 * The inline part of an image a template embeds: a type of its own tells it from the parts of the application, on an
 * `Email` that holds both.
 *
 * @internal
 */
final class EmbeddedImagePart extends DataPart
{
    public static function of(EmbeddedImage $image): self
    {
        $part = new self($image->body, $image->name, $image->contentType);
        $part->asInline();

        return $part;
    }
}
