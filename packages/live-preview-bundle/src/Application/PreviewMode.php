<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application;

use Phil\LivePreviewBundle\Application\Exception\InvalidPreview;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * One way to show a content: its page, its sharing card, its email.
 */
final readonly class PreviewMode
{
    /**
     * @param string                       $name    letters, digits, `_` and `-`, 64 at most
     * @param string|TranslatableInterface $label   what the panel calls it; a string is shown as it is
     * @param bool                         $checked whether the checks run on it; false for a mode that is not a page
     */
    public function __construct(
        public string $name,
        public string|TranslatableInterface $label,
        public bool $checked = true,
    ) {
        if (1 !== preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $name)) {
            throw InvalidPreview::because('The name of a mode is made of 1 to 64 letters, digits, "_" and "-".');
        }
    }
}
