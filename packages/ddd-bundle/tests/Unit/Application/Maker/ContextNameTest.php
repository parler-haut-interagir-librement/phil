<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Application\Maker;

use Phil\DddBundle\Application\Maker\ContextName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ContextName::class)]
final class ContextNameTest extends TestCase
{
    #[DataProvider('names')]
    public function testAContextIsNamedInSnakeCase(string $context, string $expected): void
    {
        self::assertSame($expected, ContextName::snakeCase($context));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function names(): iterable
    {
        yield 'one word' => ['Ordering', 'ordering'];
        yield 'two words' => ['OrderManagement', 'order_management'];
        yield 'an acronym' => ['PDFExport', 'pdf_export'];
        yield 'a digit' => ['Order2Line', 'order2_line'];
    }
}
