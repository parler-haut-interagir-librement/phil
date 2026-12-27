<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Application;

use Phil\LivePreviewBundle\Application\Contract\PreviewAccess;
use Phil\LivePreviewBundle\Application\Contract\PreviewCheck;
use Phil\LivePreviewBundle\Application\Exception\PreviewNotFound;
use Phil\LivePreviewBundle\Application\Exception\PreviewTooLarge;

/**
 * Renders a content with the input of its form, once the access to it is granted, and runs the checks on the page.
 */
final readonly class Previews
{
    /** The longest page shown, in bytes: 4 MiB. */
    public const int MAX_PAGE_BYTES = 4_194_304;

    /** The most results listed for one page. */
    public const int MAX_RESULTS = 200;

    /**
     * @param iterable<PreviewCheck> $checks
     */
    public function __construct(
        private PreviewTargets $targets,
        private PreviewAccess $access,
        private PreviewMarkers $markers,
        private iterable $checks = [],
    ) {
    }

    /**
     * @param array<array-key, mixed> $data the input of the form
     *
     * @throws PreviewNotFound when the target, the mode or the content does not exist, or the access is refused
     * @throws PreviewTooLarge when the page is longer than `MAX_PAGE_BYTES`
     */
    public function render(string $target, string $mode, ?string $id, array $data, string $locale): PreviewResult
    {
        $kind = $this->targets->get($target);
        $request = new PreviewRequest(
            array_find($kind->modes(), static fn (PreviewMode $candidate): bool => $candidate->name === $mode) ?? throw PreviewNotFound::create(),
            $id,
            $data,
            $locale,
        );
        $subject = $kind->subject($id);

        if (null === $subject || !$this->access->isGranted($target, $subject)) {
            throw PreviewNotFound::create();
        }

        $page = $this->markers->during(static fn (): PreviewPage => $kind->render($subject, $request));

        if (\strlen($page->html) > self::MAX_PAGE_BYTES) {
            throw PreviewTooLarge::page(self::MAX_PAGE_BYTES);
        }

        return new PreviewResult($page, $request->mode->checked ? $this->check($page, $request) : null);
    }

    /**
     * @return ?list<CheckResult> null when there is no check to run
     */
    private function check(PreviewPage $page, PreviewRequest $request): ?array
    {
        $results = null;

        foreach ($this->checks as $check) {
            $results ??= [];

            foreach ($check->check($page, $request) as $result) {
                $results[] = $result;

                if (\count($results) >= self::MAX_RESULTS) {
                    return $results;
                }
            }
        }

        return $results;
    }
}
