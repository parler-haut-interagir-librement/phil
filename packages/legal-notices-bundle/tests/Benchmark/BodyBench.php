<?php

declare(strict_types=1);

namespace Phil\LegalNoticesBundle\Tests\Benchmark;

use Generator;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\LegalNotices\Contract\BodyRenderer;
use Phil\LegalNoticesBundle\Infrastructure\Body\CachedBody;
use Phil\LegalNoticesBundle\Infrastructure\Body\MarkupBody;
use Phil\Markup\Adapter\DefaultCompiler;
use Phil\Markup\Adapter\SanitizerPurifier;
use Phil\Markup\Markup;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

/**
 * A Markdown body converted and purified, then read from the cache: what each page shown would pay, and what it pays.
 */
final readonly class BodyBench
{
    private MarkupBody $markup;

    private CachedBody $cached;

    public function __construct()
    {
        $this->markup = new MarkupBody(new Markup(new DefaultCompiler(), SanitizerPurifier::defaultPolicies()));
        $this->cached = new CachedBody($this->markup, new ArrayAdapter());
    }

    /**
     * @param array{body: string} $params
     */
    #[ParamProviders('bodies')]
    #[Revs(5)]
    public function benchMarkup(array $params): void
    {
        $this->render($this->markup, $params['body']);
    }

    /**
     * @param array{body: string} $params
     */
    #[ParamProviders('bodies')]
    public function benchCached(array $params): void
    {
        $this->render($this->cached, $params['body']);
    }

    /**
     * @return Generator<string, array{body: string}>
     */
    public function bodies(): Generator
    {
        $section = "## What we keep\n\nWe keep **your account** for \${retention.R-001}, see [the rules](https://example.com/rules).\n\n- Your name, for the invoices;\n- your orders, for the *warranty*.\n\n| What | Period |\n|---|---|\n| Orders | 6 years |\n\n";

        foreach ([4, 50] as $size) {
            yield $size.' KiB' => ['body' => str_repeat($section, intdiv($size * 1024, \strlen($section)))];
        }
    }

    private function render(BodyRenderer $renderer, string $body): void
    {
        $renderer->toHtml('markdown', $body);
    }
}
