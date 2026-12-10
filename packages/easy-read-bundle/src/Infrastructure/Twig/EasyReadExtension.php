<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Infrastructure\Twig;

use Phil\EasyRead\ContentRef;
use Phil\EasyRead\EasyRead;
use Phil\EasyRead\Level;
use Phil\EasyRead\Version;
use Twig\Attribute\AsTwigFunction;

/**
 * What the templates use of the versions, declared by attributes and run as a Twig runtime:
 *
 * - `phil_easy_read_current()`, the validated version of a content item at a level in a locale, null when there is
 *   none or when it was written from an older state of the source; the template `@PhilEasyRead/version.html.twig`
 *   shows it beside the source;
 * - `phil_easy_read_logo()`, the address of the easy-to-read logo the application holds the right to show, or null.
 */
final readonly class EasyReadExtension
{
    public function __construct(
        private EasyRead $easyRead,
        private ?string $logo = null,
    ) {
    }

    /**
     * @param string|null $sourceFingerprint the state of the source as the page shows it, so that a version written
     *                                       from an older one is not shown
     */
    #[AsTwigFunction(name: 'phil_easy_read_current')]
    public function current(string $contentType, string $contentId, Level|string $level, string $locale, ?string $sourceFingerprint = null): ?Version
    {
        return $this->easyRead->current(new ContentRef($contentType, $contentId), \is_string($level) ? Level::from($level) : $level, $locale, $sourceFingerprint);
    }

    #[AsTwigFunction(name: 'phil_easy_read_logo')]
    public function logo(): ?string
    {
        return $this->logo;
    }
}
