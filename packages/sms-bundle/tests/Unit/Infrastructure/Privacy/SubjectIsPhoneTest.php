<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Infrastructure\Privacy;

use Phil\Phone\PhoneNumber;
use Phil\SmsBundle\Infrastructure\Privacy\SubjectIsPhone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(SubjectIsPhone::class)]
final class SubjectIsPhoneTest extends TestCase
{
    public function testAnIdentifierThatIsANumberInE164(): void
    {
        self::assertEquals([PhoneNumber::parse('+33612345678')], new SubjectIsPhone()->phonesOf('+33612345678'));
    }

    #[TestWith(['member-1'])]
    #[TestWith(['33612345678'])]
    #[TestWith(['+33-6-12-34-56-78'])]
    #[TestWith(['+'])]
    #[TestWith(['ann@example.org'])]
    public function testAnyOtherIdentifierNamesNoNumber(string $subject): void
    {
        self::assertSame([], new SubjectIsPhone()->phonesOf($subject));
    }
}
