<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application;

/**
 * The HTML document of a preview. Its scripts are never run.
 */
final readonly class PreviewPage
{
    /**
     * @param string  $html     a whole document, in UTF-8
     * @param ?string $language the BCP 47 tag of a document whose `html` element has no `lang`
     */
    public function __construct(
        public string $html,
        public ?string $language = null,
    ) {
    }
}
