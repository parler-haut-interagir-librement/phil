<?php

declare(strict_types=1);

namespace Phil\LivePreviewBundle\Infrastructure\Check;

use Dom\HTMLDocument;
use Override;
use Phil\LivePreviewBundle\Application\CheckLevel;
use Phil\LivePreviewBundle\Application\CheckResult;
use Phil\LivePreviewBundle\Application\Contract\PreviewCheck;
use Phil\LivePreviewBundle\Application\PreviewPage;
use Phil\LivePreviewBundle\Application\PreviewRequest;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The `title` of the page: present, and of a length results pages show whole.
 */
final readonly class TitlePreviewCheck implements PreviewCheck
{
    public const int MIN_LENGTH = 10;

    public const int MAX_LENGTH = 60;

    public function __construct(
        private TranslatorInterface $translator,
        private int $minLength = self::MIN_LENGTH,
        private int $maxLength = self::MAX_LENGTH,
    ) {
    }

    #[Override]
    public function check(PreviewPage $page, PreviewRequest $request): iterable
    {
        $title = '' === $page->html ? '' : HTMLDocument::createFromString($page->html, \LIBXML_NOERROR, 'UTF-8')->title;
        $length = mb_strlen($title, 'UTF-8');

        if (0 === $length) {
            yield $this->result(CheckLevel::Error, 'missing', [], $request);
        } elseif ($length < $this->minLength) {
            yield $this->result(CheckLevel::Warning, 'short', ['%length%' => $length, '%min%' => $this->minLength], $request);
        } elseif ($length > $this->maxLength) {
            yield $this->result(CheckLevel::Warning, 'long', ['%length%' => $length, '%max%' => $this->maxLength], $request);
        }
    }

    /**
     * @param array<string, int> $parameters
     */
    private function result(CheckLevel $level, string $key, array $parameters, PreviewRequest $request): CheckResult
    {
        return new CheckResult($level, $this->translator->trans('phil_live_preview.check.title.'.$key, $parameters, 'phil_live_preview', $request->locale));
    }
}
