<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use Override;
use Phil\UxKitBundle\Tests\Functional\App\UxImageKernel;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * `ux_image_props()` in an application with Symfony UX Image: its engine gives the props of the image recipes, which
 * keep their markup made of classes and write no `style` attribute.
 */
#[CoversNothing]
final class UxImageTest extends KitTestCase
{
    #[Override]
    protected static function getKernelClass(): string
    {
        return UxImageKernel::class;
    }

    public function testThePictureHasASourceOfEachTypeAndItsSize(): void
    {
        [$html, $links] = $this->renderInRequest('<twig:Picture {{ ...ux_image_props(\'hall.jpg\', {width: 480, height: 320}) }} alt="The main hall" />');

        self::assertSame(
            '<picture>'
            .'<source type="image/avif" srcset="'.$this->set('avif').'" sizes="auto, (min-width: 480px) 480px, 100vw">'
            .'<source type="image/webp" srcset="'.$this->set('webp').'" sizes="auto, (min-width: 480px) 480px, 100vw">'
            .'<source type="image/jpeg" srcset="'.$this->set('jpeg').'" sizes="auto, (min-width: 480px) 480px, 100vw">'
            .'<img class="isImage hasFitCover" src="/img/hall.jpg?w=480&amp;h=320&amp;fit=cover&amp;fm=jpeg&amp;q=70" srcset="'.$this->set('jpeg').'" sizes="auto, (min-width: 480px) 480px, 100vw" alt="The main hall" width="480" height="320" loading="lazy" decoding="async">'
            .'</picture>',
            $html,
        );
        self::assertStringNotContainsString('style=', $html);
        self::assertSame([], $links);
    }

    public function testAnImageOfOneTypeAndTheMainHeroOfThePage(): void
    {
        [$image] = $this->renderInRequest('<twig:Image {{ ...ux_image_props(\'hall.jpg\', {width: 480, height: 320, format: \'webp\', fit: \'contain\'}) }} alt="The main hall" />');

        self::assertSame('<img class="isImage hasFitContain" src="/img/hall.jpg?w=480&amp;h=320&amp;fit=contain&amp;fm=webp&amp;q=70" srcset="/img/hall.jpg?w=480&amp;h=320&amp;fit=contain&amp;fm=webp&amp;q=70 480w, /img/hall.jpg?w=640&amp;h=427&amp;fit=contain&amp;fm=webp&amp;q=70 640w, /img/hall.jpg?w=960&amp;h=640&amp;fit=contain&amp;fm=webp&amp;q=70 960w" sizes="auto, (min-width: 480px) 480px, 100vw" alt="The main hall" width="480" height="320" loading="lazy" decoding="async">', $image);

        [$hero, $links] = $this->renderInRequest('<twig:Hero {{ ...ux_image_props(\'stage.jpg\', {preset: \'banner\', layout: \'full-width\', format: \'avif\'}) }} alt=""><h1>Welcome</h1></twig:Hero>');

        self::assertStringContainsString('<img class="isImage hasLayoutFullWidth hasFitCover" src="/img/stage.jpg?w=1280&amp;h=400&amp;fit=cover&amp;fm=avif&amp;q=70" srcset="/img/stage.jpg?w=640&amp;h=200&amp;fit=cover&amp;fm=avif&amp;q=70 640w, /img/stage.jpg?w=1280&amp;h=400&amp;fit=cover&amp;fm=avif&amp;q=70 1280w" sizes="100vw" alt="" width="1280" height="400" loading="eager" fetchpriority="high">', $hero);
        self::assertSame([[['preload'], '/img/stage.jpg?w=1280&h=400&fit=cover&fm=avif&q=70', ['as' => 'image', 'imagesrcset' => '/img/stage.jpg?w=640&h=200&fit=cover&fm=avif&q=70 640w, /img/stage.jpg?w=1280&h=400&fit=cover&fm=avif&q=70 1280w', 'imagesizes' => '100vw', 'fetchpriority' => 'high']]], $links);
    }

    public function testTheMainPictureIsPreloaded(): void
    {
        [$html, $links] = $this->renderInRequest('<twig:Picture {{ ...ux_image_props(\'hall.jpg\', {width: 480, height: 320, priority: true}) }} alt="The main hall" />');

        self::assertStringContainsString(' loading="eager" fetchpriority="high">', $html);
        self::assertSame([['preload'], '/img/hall.jpg?w=480&h=320&fit=cover&fm=jpeg&q=70', ['as' => 'image', 'imagesrcset' => str_replace('&amp;', '&', $this->set('avif')), 'imagesizes' => '(min-width: 480px) 480px, 100vw', 'type' => 'image/avif', 'fetchpriority' => 'high']], $links[0] ?? null);
    }

    private function set(string $format): string
    {
        return implode(', ', array_map(static fn (array $size): string => \sprintf('/img/hall.jpg?w=%d&amp;h=%d&amp;fit=cover&amp;fm=%s&amp;q=70 %dw', $size[0], $size[1], $format, $size[0]), [[480, 320], [640, 427], [960, 640]]));
    }
}
