<?php

declare(strict_types=1);

namespace Phil\Tests;

use Ergebnis\PHPUnit\SlowTestDetector\Attribute\MaximumDuration;
use FilesystemIterator;
use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Twig\Environment;
use Twig\Error\SyntaxError;
use Twig\Loader\FilesystemLoader;
use UnexpectedValueException;

/**
 * TwigStan stops at the first template its Twig environment cannot read, and it runs outside the gates: this test sees
 * the break in their place.
 */
#[CoversNothing]
final class TwigLoaderTest extends TestCase
{
    private const string VARIABLE = 'PHIL_DEV_TWIG_PATHS';

    #[Override]
    protected function tearDown(): void
    {
        putenv(self::VARIABLE); // @phpstan-ignore phil.processState (the loader reads its directories from the environment)
    }

    #[MaximumDuration(15000)]
    public function testEveryTemplateOfThePackagesCompiles(): void
    {
        $directories = glob(\dirname(__DIR__).'/packages/*/templates', \GLOB_ONLYDIR);
        self::assertNotFalse($directories);
        $twig = $this->environment($directories);
        $loader = $twig->getLoader();
        self::assertInstanceOf(FilesystemLoader::class, $loader);
        $broken = [];
        $compiled = 0;

        foreach ($loader->getNamespaces() as $namespace) {
            if (!str_starts_with($namespace, 'Phil')) {
                continue;
            }

            self::assertCount(1, $loader->getPaths($namespace), $namespace.' is the namespace of two packages.');

            foreach ($this->templates($loader->getPaths($namespace)[0]) as $template) {
                $name = '@'.$namespace.'/'.$template;

                try {
                    $twig->compileSource($loader->getSourceContext($name));
                    ++$compiled;
                } catch (SyntaxError $error) {
                    $broken[] = $name.': '.$error->getMessage();
                }
            }
        }

        self::assertSame([], $broken);
        self::assertGreaterThan(\count($directories), $compiled);
    }

    public function testAPackageWithoutABundleTakesTheNamespaceOfItsName(): void
    {
        $directory = \dirname(__DIR__).'/packages/theme-builder/templates';

        self::assertTrue($this->environment([$directory])->getLoader()->exists('@PhilThemeBuilder/_preview.html.twig'));
    }

    public function testAVariableThatIsNotAListIsRefused(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->environment('templates');
    }

    /**
     * @param list<string>|string $directories
     */
    private function environment(array|string $directories): Environment
    {
        putenv(self::VARIABLE.'='.json_encode($directories, \JSON_THROW_ON_ERROR)); // @phpstan-ignore phil.processState (the loader reads its directories from the environment)
        $twig = require __DIR__.'/twig-loader.php';
        self::assertInstanceOf(Environment::class, $twig);

        return $twig;
    }

    /**
     * @return list<string>
     */
    private function templates(string $directory): array
    {
        $templates = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && 'twig' === $file->getExtension()) {
                $templates[] = substr($file->getPathname(), \strlen($directory) + 1);
            }
        }

        return $templates;
    }
}
