<?php

declare(strict_types=1);

namespace Phil\LandingPages\Rendering;

/**
 * Shows a form of the site inside a page, such as one of phil/forms-bundle rendered by its Twig form theme.
 */
interface FormEmbedder
{
    /**
     * @param string $form the handle the administration chose for the section
     *
     * @return string the form's HTML, trusted as is: the embedder escapes what it writes
     */
    public function embed(string $form): string;
}
