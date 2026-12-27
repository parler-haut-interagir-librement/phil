<?php

declare(strict_types=1);

namespace Phil\OpenBadgesBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

#[CoversNothing]
final class LayoutTest extends TestCase
{
    private const string TEMPLATES = __DIR__.'/../../templates';

    public function testTheLayoutLoadsTheStylesheetOfTheBundleWithOrWithoutTheAssetFunction(): void
    {
        self::assertFileExists(\dirname(__DIR__, 2).'/public/open-badges.css');
        self::assertStringContainsString('<link rel="stylesheet" href="/bundles/philopenbadges/open-badges.css">', $this->twig()->render('layout.html.twig'));

        $twig = $this->twig();
        $twig->addFunction(new TwigFunction('asset', static fn (string $path): string => '/versioned/'.$path));
        self::assertStringContainsString('<link rel="stylesheet" href="/versioned/bundles/philopenbadges/open-badges.css">', $twig->render('layout.html.twig'));
    }

    public function testNoPageHasAnInlineStyleWhichAStrictPolicyRefuses(): void
    {
        $templates = glob(self::TEMPLATES.'/*.html.twig');
        self::assertIsArray($templates);
        self::assertNotSame([], $templates);
        foreach ($templates as $template) {
            self::assertDoesNotMatchRegularExpression('/<style|\sstyle=/', (string) file_get_contents($template), basename($template));
        }
    }

    private function twig(): Environment
    {
        return new Environment(new FilesystemLoader(self::TEMPLATES), ['strict_variables' => true]);
    }
}
