<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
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
        self::assertFileExists(\dirname(__DIR__, 2).'/public/monitoring.css');
        self::assertStringContainsString('<link rel="stylesheet" href="/bundles/philmonitoring/monitoring.css">', $this->twig()->render('layout.html.twig'));

        $twig = $this->twig();
        $twig->addFunction(new TwigFunction('asset', static fn (string $path): string => '/versioned/'.$path));
        self::assertStringContainsString('<link rel="stylesheet" href="/versioned/bundles/philmonitoring/monitoring.css">', $twig->render('layout.html.twig'));
    }

    #[TestWith(['fr', 'fr'])]
    #[TestWith(['fr_CA', 'fr-CA'])]
    public function testTheLayoutDeclaresTheLanguageOfTheRequest(string $locale, string $lang): void
    {
        self::assertStringContainsString('<html lang="en">', $this->twig()->render('layout.html.twig'));
        self::assertStringContainsString('<html lang="'.$lang.'">', $this->twig()->render('layout.html.twig', ['app' => ['request' => ['locale' => $locale, 'basePath' => '']]]));
    }

    public function testNoPageHasAnInlineStyleWhichAStrictPolicyRefuses(): void
    {
        $templates = glob(self::TEMPLATES.'/*.html.twig');
        self::assertIsArray($templates);
        self::assertNotSame([], $templates);
        foreach ($templates as $template) {
            // Served when the application is down: it stands alone, its style with it.
            if ('maintenance.html.twig' === basename($template)) {
                continue;
            }
            self::assertDoesNotMatchRegularExpression('/<style|\sstyle=/', (string) file_get_contents($template), basename($template));
        }
    }

    private function twig(): Environment
    {
        return new Environment(new FilesystemLoader(self::TEMPLATES), ['strict_variables' => true]);
    }
}
