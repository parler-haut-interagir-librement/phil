<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Infrastructure\Check;

use Override;
use Phil\AccessibilityCheck\AccessibilityChecker;
use Phil\AccessibilityCheck\Exception\InvalidContent;
use Phil\AccessibilityCheck\Exception\LimitExceeded;
use Phil\LivePreviewBundle\Application\CheckLevel;
use Phil\LivePreviewBundle\Application\CheckResult;
use Phil\LivePreviewBundle\Application\Contract\PreviewCheck;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The rules of phil/accessibility-check on the page: headings, alternative texts, links, contrast and the others.
 */
final readonly class AccessibilityPreviewCheck implements PreviewCheck
{
    public function __construct(
        private AccessibilityChecker $checker,
        private TranslatorInterface $translator,
    ) {
    }

    #[Override]
    public function check(PreviewPage $page, PreviewRequest $request): iterable
    {
        try {
            $report = $this->checker->checkHtml($page->html, $page->language)->inLocale($request->locale);
        } catch (InvalidContent|LimitExceeded) {
            yield new CheckResult(CheckLevel::Warning, $this->translator->trans('phil_live_preview.check.accessibilityFailed', [], 'phil_live_preview', $request->locale));

            return;
        }

        foreach ($report->findings() as $finding) {
            yield new CheckResult(CheckLevel::from($finding->severity->value), $report->message($finding), $finding->location->snippet);
        }
    }
}
