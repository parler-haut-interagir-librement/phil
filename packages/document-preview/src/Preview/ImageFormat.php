<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

/**
 * The formats a page is drawn in: PNG keeps text sharp, JPEG weighs less for pages of photographs.
 */
enum ImageFormat: string
{
    case Png = 'png';
    case Jpeg = 'jpeg';

    public function mediaType(): string
    {
        return 'image/'.$this->value;
    }

    public function extension(): string
    {
        return self::Jpeg === $this ? 'jpg' : 'png';
    }
}
