<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\Tests\Unit;

use DomainException;
use InvalidArgumentException;
use OutOfBoundsException;
use Phil\PressAccreditation\Exception\InvalidAccreditation;
use Phil\PressAccreditation\Exception\PressAccreditationException;
use Phil\PressAccreditation\Exception\RefusedTransition;
use Phil\PressAccreditation\Exception\UnknownApplicant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidAccreditation::class)]
#[CoversClass(RefusedTransition::class)]
#[CoversClass(UnknownApplicant::class)]
final class ExceptionsTest extends TestCase
{
    public function testAnInvalidAccreditationNamesItsPlaceWhenItHasOne(): void
    {
        $at = InvalidAccreditation::at('requests[2]', 'not an object');
        $because = InvalidAccreditation::because('the desk is full');

        self::assertSame('The accreditation is invalid at requests[2]: not an object.', $at->getMessage());
        self::assertSame(['requests[2]', 'not an object'], [$at->path, $at->reason]);
        self::assertSame('The accreditation is invalid: the desk is full.', $because->getMessage());
        self::assertSame('', $because->path);
        self::assertInstanceOf(InvalidArgumentException::class, $at);
        self::assertInstanceOf(PressAccreditationException::class, $at);
    }

    public function testARefusedTransitionNamesTheApplicantAndTheRule(): void
    {
        $refused = new RefusedTransition('u-1', 'only a pending request is decided');

        self::assertSame('The request of "u-1" cannot change: only a pending request is decided.', $refused->getMessage());
        self::assertSame(['u-1', 'only a pending request is decided'], [$refused->applicant, $refused->reason]);
        self::assertInstanceOf(DomainException::class, $refused);
        self::assertInstanceOf(PressAccreditationException::class, $refused);
    }

    public function testAnUnknownApplicantIsNamed(): void
    {
        $unknown = new UnknownApplicant('u-9');

        self::assertSame('The press desk has no request from "u-9".', $unknown->getMessage());
        self::assertSame('u-9', $unknown->applicant);
        self::assertInstanceOf(OutOfBoundsException::class, $unknown);
        self::assertInstanceOf(PressAccreditationException::class, $unknown);
    }
}
