<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use Dom\HTMLDocument;
use Phil\UxKitBundle\Application\ImageMigration;
use Phil\UxKitBundle\Infrastructure\Console\MigrateImagesCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;

/**
 * The proposals of the migration, rendered by the recipes: each writes the image the element wrote, under the
 * recipe's own attributes, and the command is there in an application that has the Console component.
 */
#[CoversClass(ImageMigration::class)]
#[CoversClass(MigrateImagesCommand::class)]
final class ImageMigrationTest extends KitTestCase
{
    public function testTheProposalsRenderTheImagesTheElementsWrote(): void
    {
        $template = <<<'TWIG'
            <header><img class="site-logo" src="/images/logo.svg" alt="" width="658" height="214"></header>
            <img src="{{ base ~ 'qr.svg' }}" alt="The code of the address" width="64" height="64" loading="lazy" decoding="async">
            <img width="42px" height="42px" alt="Logo" src='{{ base ~ "logo.svg" }}'>
            <picture>
                <source type="image/avif" srcset="{{ base ~ '1x/logo.avif' }}, {{ base ~ '2x/logo.avif' }} 2x">
                <source type="image/webp" srcset="{{ base ~ 'main.webp' }}">
                <img src="{{ base ~ 'main.png' }}" alt="The hall" width="2906" height="1317" decoding="async">
            </picture>
            TWIG;
        $migration = new ImageMigration();
        $migrated = $migration->apply($template, $migration->find($template));

        self::assertStringNotContainsString('<img', $migrated);
        self::assertSame(
            '<header><img class="site-logo" src="/images/logo.svg" alt="" width="658" height="214" loading="lazy" decoding="async"></header>'
            .'<img src="/images/qr.svg" alt="The code of the address" width="64" height="64" loading="lazy" decoding="async">'
            .'<img src="/images/logo.svg" alt="Logo" width="42" height="42" loading="lazy" decoding="async">'
            .'<picture><source type="image/avif" srcset="/images/1x/logo.avif, /images/2x/logo.avif 2x"><source type="image/webp" srcset="/images/main.webp">'
            .'<img src="/images/main.png" alt="The hall" width="2906" height="1317" loading="lazy" decoding="async"></picture>',
            $this->render($migrated, ['base' => '/images/']),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function escaped(): iterable
    {
        yield 'a text and addresses' => ['<img src="/i?a=1&amp;lang=fr" srcset="/i?a=1&amp;w=2 2x" alt="Québec &amp; Lévis &amp;amp;" width="1" height="1">'];
        yield 'an expression in a text' => ['<img src="/a.png" alt="{{ \'a & b\' }} &amp; c" width="1" height="1">'];
        yield 'quotes of the other kind in an expression' => ['<img src="/a.png" alt="&quot;{{ \'x\' }}&quot;" width="1" height="1" title="L&#39;été {{ \'y\' }}">'];
        yield 'backslashes' => ['<img src="/a.png" alt="C:\new\\ {{ \'x\' }} \" width="1" height="1" data-x="{&quot;a&quot;:&quot;\n&quot;}" title="L\&#39;été">'];
        yield 'a value of JSON' => ['<img src="/a.png" alt="" width="1" height="1" data-x="{&quot;a&quot;:1}">'];
        yield 'a source' => ['<picture><source srcset="/i?a=1&amp;w=2 2x"><img src="/a.png" alt="L&#39;été" width="1" height="1"></picture>'];
    }

    /**
     * What a browser reads of the element is what it reads of the recipe.
     */
    #[DataProvider('escaped')]
    public function testAValueAlreadyEscapedReadsTheSame(string $element): void
    {
        $migration = new ImageMigration();
        $migrated = $migration->apply($element, $migration->find($element));

        self::assertStringStartsWith('<twig:', $migrated);
        $before = $this->attributes($this->render($element));
        self::assertNotSame([], $before);

        foreach ($this->attributes($this->render($migrated)) as $index => $after) {
            self::assertSame($before[$index], array_intersect_key($after, $before[$index]));
        }
    }

    public function testTheCommandIsRegistered(): void
    {
        $loader = self::getContainer()->get('console.command_loader');
        self::assertInstanceOf(CommandLoaderInterface::class, $loader);

        $command = $loader->get('phil:ux-kit:migrate-images');

        self::assertInstanceOf(MigrateImagesCommand::class, $command instanceof LazyCommand ? $command->getCommand() : $command);
    }

    /**
     * @return list<array<string, string>>
     */
    private function attributes(string $html): array
    {
        $all = [];

        foreach (HTMLDocument::createFromString('<!DOCTYPE html>'.$html, 0, 'UTF-8')->querySelectorAll('img, source') as $element) {
            $attributes = [];

            foreach ($element->attributes as $attribute) {
                $attributes[$attribute->name] = $attribute->value;
            }

            ksort($attributes);
            $all[] = $attributes;
        }

        return $all;
    }
}
