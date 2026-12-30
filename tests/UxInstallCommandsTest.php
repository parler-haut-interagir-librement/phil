<?php

declare(strict_types=1);

namespace Phil\Tests;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The guides and the Flex recipes give `ux:install` one recipe and a kit it knows. Symfony UX refuses several recipes
 * and an unknown kit; without `--kit`, it installs the recipe of one of its own kits.
 */
#[CoversNothing]
final class UxInstallCommandsTest extends TestCase
{
    private const string PACKAGES = __DIR__.'/../packages';

    /** A command as far as the end of the code, of the Flex markup, of the shell command or of the line. */
    private const string COMMAND = '~\bbin/console ux:install\b(?<arguments>.*?)(?=`|</|;|&&|\s#|$)~m';

    /** One recipe, then the address of a kit on GitHub or the name of a kit of the Toolkit. */
    private const string ACCEPTED = '~^[^\s-]\S*\s+--kit[= ](?:(?:https://)?github\.com/[\w-]+/[\w-]+(?::[\w.-]+)?|bootstrap|common|daisyui-5|flowbite-[45]|shadcn)$~D';

    public function testEveryCommandOfTheGuidesIsOneTheToolkitTakes(): void
    {
        $commands = 0;
        $refused = [];

        foreach ($this->guides() as $file) {
            preg_match_all(self::COMMAND, (string) file_get_contents($file), $found);
            $commands += \count($found['arguments']);

            foreach ($found['arguments'] as $arguments) {
                if (!$this->accepts($arguments)) {
                    $refused[] = substr($file, \strlen(self::PACKAGES) + 1).': ux:install'.$arguments;
                }
            }
        }

        self::assertGreaterThan(0, $commands);
        self::assertSame([], $refused, 'One recipe for each command, with --kit=github.com/parler-haut-interagir-librement/ux-kit-bundle.');
    }

    #[TestWith(['php bin/console ux:install card badge --kit=github.com/acme/kit', false])]
    #[TestWith(['php bin/console ux:install card --kit=phil', false])]
    #[TestWith(['php bin/console ux:install card --kit phil/ux-kit-bundle', false])]
    #[TestWith(['bin/console ux:install card', false])]
    #[TestWith(['php bin/console ux:install --kit=github.com/acme/kit', false])]
    #[TestWith(['php bin/console ux:install card --kit=github.com/acme/kit   # and badge', true])]
    #[TestWith(['php bin/console ux:install logo --kit=github.com/acme/kit:v0.1.0', true])]
    #[TestWith(['for recipe in card badge; do php bin/console ux:install $recipe --kit=github.com/acme/kit; done', true])]
    #[TestWith(['<comment>php bin/console ux:install <recipe> --kit=github.com/acme/kit</>:', true])]
    #[TestWith(['(`php bin/console ux:install password-strength --kit=common`)', true])]
    public function testACommandIsReadAsTheToolkitReadsIt(string $line, bool $accepted): void
    {
        self::assertSame(1, preg_match(self::COMMAND, $line, $command));
        self::assertSame($accepted, $this->accepts($command['arguments']));
    }

    private function accepts(string $arguments): bool
    {
        return 1 === preg_match(self::ACCEPTED, trim($arguments));
    }

    /**
     * The changelogs are left out: they may quote a command that was wrong.
     *
     * @return iterable<string>
     */
    private function guides(): iterable
    {
        $pages = glob(self::PACKAGES.'/*/*.md');
        self::assertIsArray($pages);

        foreach ($pages as $page) {
            if (!str_starts_with(basename($page), 'CHANGELOG')) {
                yield $page;
            }
        }

        $directories = glob(self::PACKAGES.'/*/{doc,recipe}', \GLOB_ONLYDIR | \GLOB_BRACE);
        self::assertIsArray($directories);

        foreach ($directories as $directory) {
            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
                yield $file->getPathname();
            }
        }
    }
}
