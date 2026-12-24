<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Browser;

use Override;
use Phil\UxKitBundle\Test\BrowserTestCase;
use Phil\UxKitBundle\Test\RecipesPage;
use Phil\UxKitBundle\Tests\Functional\App\TestKernel;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * In a Chrome told to reduce motion, as Panther tells it by default: a page moves all the same, unless the test asks
 * for the contrary.
 */
#[CoversNothing]
final class MotionTest extends BrowserTestCase
{
    private const string REDUCED = 'matchMedia("(prefers-reduced-motion: reduce)").matches';

    #[Override]
    public static function setUpBeforeClass(): void
    {
        $setting = $_SERVER['PANTHER_NO_REDUCED_MOTION'] ?? null;
        unset($_SERVER['PANTHER_NO_REDUCED_MOTION']);

        try {
            parent::setUpBeforeClass();
        } finally {
            if (null !== $setting) {
                $_SERVER['PANTHER_NO_REDUCED_MOTION'] = $setting;
            }
        }
    }

    #[Override]
    protected static function recipesPage(): RecipesPage
    {
        return new RecipesPage(
            new TestKernel('test', true),
            TestKernel::KIT_DIR,
            __DIR__.'/layout',
            TestKernel::KIT_DIR.'/../ux-css/dist/phil-ux.css',
            sys_get_temp_dir().'/phil-ux-kit-browser-motion',
            __DIR__.'/node_modules/@hotwired/stimulus/dist/stimulus.js',
        );
    }

    public function testAPageMovesUnlessTheTestAsksForReducedMotion(): void
    {
        $this->open('index.html');
        self::assertFalse($this->read(self::REDUCED));

        $this->emulate([['name' => 'prefers-reduced-motion', 'value' => 'reduce']]);
        $this->open('strict.html');
        self::assertTrue($this->read(self::REDUCED));

        $this->emulate([['name' => 'forced-colors', 'value' => 'active']]);
        $this->open('index.html');
        self::assertSame([false, true], $this->read('['.self::REDUCED.', matchMedia("(forced-colors: active)").matches]'));
    }
}
