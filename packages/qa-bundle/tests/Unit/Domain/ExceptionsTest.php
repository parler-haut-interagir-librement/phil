<?php

declare(strict_types=1);

namespace Phil\QaBundle\Tests\Unit\Domain;

use InvalidArgumentException;
use Phil\QaBundle\Domain\Exception\ActionNotAllowed;
use Phil\QaBundle\Domain\Exception\AnswerNotFound;
use Phil\QaBundle\Domain\Exception\AnswerRefused;
use Phil\QaBundle\Domain\Exception\CloseRefused;
use Phil\QaBundle\Domain\Exception\InvalidQa;
use Phil\QaBundle\Domain\Exception\PostNotFound;
use Phil\QaBundle\Domain\Exception\QaExceptionInterface;
use Phil\QaBundle\Domain\Exception\QuestionNotFound;
use Phil\QaBundle\Domain\Exception\VoteRefused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ActionNotAllowed::class)]
#[CoversClass(AnswerRefused::class)]
#[CoversClass(CloseRefused::class)]
#[CoversClass(VoteRefused::class)]
#[CoversClass(QuestionNotFound::class)]
#[CoversClass(AnswerNotFound::class)]
#[CoversClass(PostNotFound::class)]
final class ExceptionsTest extends TestCase
{
    public function testEveryExceptionIsCaughtTogether(): void
    {
        foreach ([ActionNotAllowed::because('a'), AnswerRefused::because('b'), CloseRefused::because('c'), VoteRefused::because('d')] as $exception) {
            self::assertInstanceOf(QaExceptionInterface::class, $exception);
            self::assertInstanceOf(RuntimeException::class, $exception);
        }

        self::assertSame('d', VoteRefused::because('d')->getMessage());
        self::assertInstanceOf(InvalidArgumentException::class, InvalidQa::because('e'));
        self::assertInstanceOf(QaExceptionInterface::class, InvalidQa::because('e'));
    }

    public function testNotFoundNamesABoundedIdentifier(): void
    {
        self::assertSame('No question goes by "'.str_repeat('é', 40).'".', QuestionNotFound::of(str_repeat('é', 50))->getMessage());
        self::assertSame('No answer goes by "?".', AnswerNotFound::of("\xff")->getMessage());
        $long = implode('', range('a', 'z')).'0123456789ABCDEFGHIJ';
        $first = substr($long, 0, 40);
        self::assertSame('No question goes by "'.$first.'".', QuestionNotFound::of($long)->getMessage());
        self::assertSame('No answer goes by "'.$first.'".', AnswerNotFound::of($long)->getMessage());
        self::assertSame('No question or answer goes by "'.$first.'".', PostNotFound::of($long)->getMessage());
        self::assertSame('No answer goes by "'.str_repeat('é', 40).'".', AnswerNotFound::of(str_repeat('é', 50))->getMessage());
        self::assertSame('No question or answer goes by "'.str_repeat('é', 40).'".', PostNotFound::of(str_repeat('é', 50))->getMessage());
        self::assertSame('No question or answer goes by "x".', PostNotFound::of('x')->getMessage());
        self::assertInstanceOf(QaExceptionInterface::class, PostNotFound::of('x'));
        self::assertInstanceOf(QaExceptionInterface::class, AnswerNotFound::of('x'));
        self::assertInstanceOf(QaExceptionInterface::class, QuestionNotFound::of('x'));
    }
}
