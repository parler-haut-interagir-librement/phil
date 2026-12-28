<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Tests\Functional;

use Override;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Finder\SplFileInfo;

/**
 * The messages, from the catalogue files to the pages and back.
 */
#[CoversNamespace('Phil\TranslationUi')]
final class CommandsTest extends ApplicationTestCase
{
    #[Override]
    protected function environment(): string
    {
        $kernel = new TestKernel('commands', true);
        $kernel->clearCache();
        $kernel->resetCatalogues();

        return 'commands';
    }

    #[DataProvider('formats')]
    public function testAMessageGoesFromTheFilesToThePagesAndBack(string $format, string $extension): void
    {
        $catalogues = $this->kernel->catalogues();
        self::assertStringContainsString('5 translations read from the files.', $this->ran('import'));
        self::assertStringContainsString('Nothing was written.', $this->ran('export', ['--format' => $format]), 'what was read is what is written');

        $page = $this->get(self::ADMIN.'/documents/messages:messages/fr?key=m'.hash('xxh128', 'example').'/text');
        $this->send($page->filter('form')->first(), 'save', ['target' => 'Par exemple, « Ada » & cie']);
        $this->send($this->get(self::ADMIN.'/documents/messages:messages/fr?key=m'.hash('xxh128', 'stars').'/text')->filter('form')->first(), 'save', ['target' => '{n, plural, one {# étoile} other {# étoiles}}']);
        self::assertStringContainsString('2 messages differ from the files.', $this->ran('export', ['--format' => $format]));
        self::assertFileExists($catalogues.'/messages.fr.'.$extension);
        self::assertFileExists($catalogues.'/messages+intl-icu.fr.'.$extension);

        foreach ($this->files($catalogues, 'yaml' === $extension ? 'none' : 'fr.yaml') as $old) {
            unlink($old);
        }

        // As after a deployment.
        $this->kernel->shutdown();
        $this->kernel->clearCache();
        $this->start('commands');
        $site = $this->get('/fr/page', null);
        self::assertSame('Par exemple, « Ada » & cie', $site->filter('input')->attr('placeholder'));
        self::assertStringContainsString('3 étoiles', $site->text());
        self::assertSame('Bonjour', $site->filter('h1')->text());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function formats(): iterable
    {
        yield 'XLIFF' => ['xlf', 'xlf'];
        yield 'YAML' => ['yaml', 'yaml'];
        yield 'PHP' => ['php', 'php'];
    }

    public function testTheLanguagesOfTheSiteAlone(): void
    {
        self::assertStringContainsString('The site is not translated into this language', $this->ran('import', ['language' => 'de'], 2));
        self::assertStringContainsString('add the domain to "phil_translation_ui.domains"', $this->ran('export', ['domain' => 'dates'], 2));
        self::assertSame([], $this->translations()->records('messages:dates', LanguageTag::of('fr')));
    }

    /**
     * @param array<string, string> $input
     */
    private function ran(string $name, array $input = [], int $status = 0): string
    {
        $application = new Application($this->kernel);
        $application->setAutoExit(false);

        $tester = new ApplicationTester($application);

        self::assertSame($status, $tester->run([...['command' => 'phil:translation-ui:'.$name.'-messages', 'domain' => 'messages', 'language' => 'fr'], ...$input]), $tester->getDisplay());

        return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
    }

    /**
     * @return list<string>
     */
    private function files(string $directory, string $end): array
    {
        return array_map(static fn (SplFileInfo $file): string => $file->getPathname(), iterator_to_array(Finder::create()->files()->in($directory)->name('*'.$end), false));
    }
}
