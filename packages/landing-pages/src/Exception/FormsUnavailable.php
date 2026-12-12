<?php

declare(strict_types=1);

namespace Phil\LandingPages\Exception;

use LogicException;

/**
 * A page holds a form section, and the renderer was given no FormEmbedder to show it: a missing form is a broken
 * campaign, so the page is not shown without it.
 */
final class FormsUnavailable extends LogicException implements LandingPagesException
{
    public static function for(string $form): self
    {
        return new self(\sprintf('The page shows the form "%s": give the renderer a FormEmbedder.', $form));
    }
}
