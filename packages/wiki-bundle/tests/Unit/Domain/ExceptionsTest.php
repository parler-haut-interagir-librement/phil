<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Domain;

use InvalidArgumentException;
use Phil\WikiBundle\Domain\Exception\ActionNotAllowed;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Exception\MoveRefused;
use Phil\WikiBundle\Domain\Exception\PageConflict;
use Phil\WikiBundle\Domain\Exception\PageNotFound;
use Phil\WikiBundle\Domain\Exception\RevisionNotFound;
use Phil\WikiBundle\Domain\Exception\WikiExceptionInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ActionNotAllowed::class)]
#[CoversClass(InvalidWiki::class)]
#[CoversClass(MoveRefused::class)]
#[CoversClass(PageConflict::class)]
#[CoversClass(PageNotFound::class)]
#[CoversClass(RevisionNotFound::class)]
final class ExceptionsTest extends TestCase
{
    public function testTheMessagesAndTheFamilies(): void
    {
        self::assertInstanceOf(InvalidArgumentException::class, InvalidWiki::because('x'));

        foreach ([ActionNotAllowed::because('no'), MoveRefused::because('no'), PageConflict::because('no')] as $exception) {
            self::assertInstanceOf(RuntimeException::class, $exception);
            self::assertInstanceOf(WikiExceptionInterface::class, $exception);
            self::assertSame('no', $exception->getMessage());
        }

        self::assertSame('No page goes by "algebra".', PageNotFound::of('algebra')->getMessage());
        self::assertSame('No page goes by "'.str_repeat('a', 40).'".', PageNotFound::of(str_repeat('a', 50))->getMessage());
        self::assertSame('No page goes by "'.str_repeat('é', 40).'".', PageNotFound::of(str_repeat('é', 50))->getMessage());
        self::assertSame('No page goes by "?".', PageNotFound::of("\xff")->getMessage());
        self::assertInstanceOf(WikiExceptionInterface::class, PageNotFound::of('x'));
        self::assertSame('The page "P" has no revision 3.', RevisionNotFound::of('P', 3)->getMessage());
        self::assertInstanceOf(WikiExceptionInterface::class, RevisionNotFound::of('P', 3));
    }
}
