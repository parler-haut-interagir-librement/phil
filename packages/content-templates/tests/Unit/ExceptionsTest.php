<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use Phil\ContentTemplates\Exception\ContentTemplatesExceptionInterface;
use Phil\ContentTemplates\Exception\InvalidFill;
use Phil\ContentTemplates\Exception\InvalidSyntax;
use Phil\ContentTemplates\Exception\InvalidTemplate;
use Phil\ContentTemplates\Exception\MissingFields;
use Phil\ContentTemplates\Exception\UnknownSection;
use Phil\ContentTemplates\Exception\UnknownTemplate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidTemplate::class)]
#[CoversClass(InvalidSyntax::class)]
#[CoversClass(InvalidFill::class)]
#[CoversClass(MissingFields::class)]
#[CoversClass(UnknownTemplate::class)]
#[CoversClass(UnknownSection::class)]
final class ExceptionsTest extends TestCase
{
    public function testEveryExceptionIsOfThePackage(): void
    {
        self::assertContainsOnlyInstancesOf(ContentTemplatesExceptionInterface::class, [
            InvalidTemplate::because('x'),
            InvalidSyntax::at(3, 'x'),
            InvalidFill::because('x'),
            MissingFields::named(['a']),
            UnknownTemplate::of('a'),
            UnknownSection::of('a'),
        ]);
    }

    public function testTheMessages(): void
    {
        self::assertSame('The label is blank.', InvalidTemplate::because('the label is blank')->getMessage());
        self::assertSame('Line 3: it is wrong.', InvalidSyntax::at(3, 'it is wrong')->getMessage());
        self::assertSame(3, InvalidSyntax::at(3, 'x')->bodyLine);
        self::assertSame(['a'], new MissingFields(['a'])->fields);
        self::assertSame('Line 2: x.', new InvalidSyntax(2, 'x')->getMessage());
        self::assertSame('Rows are many.', InvalidFill::because('rows are many')->getMessage());
        self::assertSame(['a', 'b.1.c'], MissingFields::named(['a', 'b.1.c'])->fields);
    }
}
