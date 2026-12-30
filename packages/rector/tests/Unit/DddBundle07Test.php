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
 * An application that skips versions gets every rule since the one it had.
 */
#[CoversClass(MarkerInterface::class)]
#[CoversClass(MarkerInterfaceToAttributeRector::class)]
#[CoversClass(PhilSetList::class)]
final class DddBundle07Test extends AbstractRectorTestCase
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
        return self::yieldFilesFromDirectory(__DIR__.'/../Fixtures/ddd-bundle/0.5');
    }

    #[Override]
    public function provideConfigFilePath(): string
    {
        return PhilSetList::COMPOSER_BASED;
    }

    #[Override]
    protected function provideComposerJsonFilePath(): string
    {
        return __DIR__.'/../Fixtures/ddd-bundle/installed-0.7.json';
    }
}
