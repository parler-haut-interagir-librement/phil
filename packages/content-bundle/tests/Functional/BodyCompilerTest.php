<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional;

use DateTimeImmutable;
use Phil\ContentBundle\Application\Publication\BodyConverter;
use Phil\ContentBundle\Domain\ValueObject\Body;
use Phil\ContentBundle\Infrastructure\Markup\MarkupDefaultsPass;
use Phil\ContentBundle\Infrastructure\Markup\MarkupServices;
use Phil\ContentBundle\Tests\Functional\App\MarkupKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * A body is published by the compiler of the application, with the formats and the renderer its bundles give.
 */
#[CoversClass(MarkupDefaultsPass::class)]
#[CoversClass(MarkupServices::class)]
final class BodyCompilerTest extends TestCase
{
    #[DataProvider('applications')]
    public function testABodyIsPublishedByTheCompilerOfTheApplication(string $environment, string $source, string $format, string $html): void
    {
        $kernel = new MarkupKernel($environment, false);
        new Filesystem()->remove($kernel->getCacheDir());
        $kernel->boot();

        try {
            $converter = $kernel->getContainer()->get('test.body_converter');
            self::assertInstanceOf(BodyConverter::class, $converter);

            self::assertStringContainsString($html, $converter->toUjo(Body::of($source, $format, ''), new DateTimeImmutable('2026-12-28T10:00:00+00:00'))->html);
        } finally {
            $kernel->shutdown();
        }
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function applications(): iterable
    {
        $code = "```php\n\$a = 1;\n```";

        yield 'alone' => ['alone', 'Le site **ouvre**.', 'markdown', '<p>Le site <strong>ouvre</strong>.</p>'];
        yield 'alone, code' => ['alone', $code, 'markdown', '<pre><code class="language-php">$a &#61; 1;</code></pre>'];
        yield 'a bundle of the application named as phil/markup-bundle' => ['site_bundle', 'Le site **ouvre**.', 'markdown', '<p>Le site <strong>ouvre</strong>.</p>'];
        yield 'a format added, phil/markup-bundle first' => ['markup_first', 'Bonjour', 'plain', '<p>Bonjour</p>'];
        yield 'a format added, phil/markup-bundle last' => ['markup_last', 'Bonjour', 'plain', '<p>Bonjour</p>'];
        yield 'code coloured, without phil/markup-bundle' => ['ujo_code', $code, 'markdown', '<span class="'];
        yield 'code coloured, with phil/markup-bundle' => ['markup_code', $code, 'markdown', '<span class="'];
    }
}
