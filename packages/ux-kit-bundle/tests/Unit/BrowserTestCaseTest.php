<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit;

use Phil\UxKitBundle\Test\BrowserTestCase;
use Phil\UxKitBundle\Tests\Unit\Fixtures\SuiteWithoutChrome;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Panther\Client;
use Throwable;

#[CoversClass(BrowserTestCase::class)]
final class BrowserTestCaseTest extends TestCase
{
    /**
     * Neither on the PATH, nor in the `./drivers` and `./vendor/bin` of the current directory, where Panther looks too.
     */
    public function testWithoutAChromedriverTheSuiteIsSkippedWithTheReason(): void
    {
        if (!class_exists(Client::class)) {
            self::markTestSkipped('symfony/panther is installed for development only.');
        }

        $path = (string) getenv('PATH');
        $directory = (string) getcwd();
        $empty = sys_get_temp_dir().'/phil-ux-kit-without-chromedriver';
        @mkdir($empty);

        try {
            putenv('PATH='.$empty);
            chdir($empty);
            SuiteWithoutChrome::setUpBeforeClass();
            self::fail('The suite is not skipped.');
        } catch (Throwable $skipped) {
            self::assertStringStartsWith('No Chrome session starts: "chromedriver" binary not found.', $skipped->getMessage());
            self::assertStringNotContainsString("\n", $skipped->getMessage());
        } finally {
            putenv('PATH='.$path);
            chdir($directory);
            rmdir($empty);
        }
    }
}
