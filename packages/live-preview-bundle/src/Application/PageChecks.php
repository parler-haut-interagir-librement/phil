<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application;

use Phil\LivePreviewBundle\Application\Contract\PreviewCheck;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * Runs the checks on a page. One that fails is logged and listed as a warning: the preview and the others stay.
 */
final readonly class PageChecks
{
    /** The most results listed for one page. */
    public const int MAX_RESULTS = 200;

    /**
     * @param iterable<PreviewCheck> $checks
     */
    public function __construct(
        private iterable $checks,
        private TranslatorInterface $translator,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @return ?list<CheckResult> null when there is no check to run
     */
    public function run(PreviewPage $page, PreviewRequest $request): ?array
    {
        $results = null;

        foreach ($this->checks as $check) {
            $results ??= [];

            foreach ($this->resultsOf($check, $page, $request) as $result) {
                $results[] = $result;

                if (\count($results) >= self::MAX_RESULTS) {
                    return $results;
                }
            }
        }

        return $results;
    }

    /**
     * @return iterable<CheckResult>
     */
    private function resultsOf(PreviewCheck $check, PreviewPage $page, PreviewRequest $request): iterable
    {
        try {
            foreach ($check->check($page, $request) as $result) {
                yield $result;
            }
        } catch (Throwable $throwable) {
            $this->logger?->error('The check {check} of a live preview failed.', ['check' => $check::class, 'exception' => $throwable]);

            yield new CheckResult(CheckLevel::Warning, $this->translator->trans('phil_live_preview.check.failed', [], 'phil_live_preview', $request->locale));
        }
    }
}
