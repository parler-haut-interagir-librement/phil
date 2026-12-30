<?php

declare(strict_types=1);

namespace Phil\Rector\Tests\Unit;

use Iterator;
use Override;
use Phil\Rector\MarkerInterface;
use Phil\Rector\MarkerInterfaceToAttributeRector;
use Phil\Rector\PhilSetList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;

require_once __DIR__.'/../autoload.php';

/**
 * Before the version a rule is for, the old names are the right ones.
 */
#[CoversClass(MarkerInterface::class)]
#[CoversClass(MarkerInterfaceToAttributeRector::class)]
#[CoversClass(PhilSetList::class)]
final class DddBundle04Test extends AbstractRectorTestCase
{
    #[DataProvider('fixtures')]
    public function testTheFileIsUpgraded(string $file): void
    {
        $this->doTestFile($file);
    }

    /**
     * @return Iterator<int, array{string}>
     */
    public static function fixtures(): Iterator
    {
        return self::yieldFilesFromDirectory(__DIR__.'/../Fixtures/ddd-bundle/0.4');
    }

    #[Override]
    public function provideConfigFilePath(): string
    {
        return PhilSetList::COMPOSER_BASED;
    }

    #[Override]
    protected function provideComposerJsonFilePath(): string
    {
        return __DIR__.'/../Fixtures/ddd-bundle/installed-0.4.json';
    }
}
