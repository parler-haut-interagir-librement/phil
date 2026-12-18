<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Tests\Unit\Application;

use Phil\GuardianConsent\Exception\InvalidConfiguration;
use Phil\GuardianConsent\MemberId;
use Phil\GuardianConsentBundle\Application\KeyedGuardianIdentifiers;
use Phil\GuardianConsentBundle\Application\NoMemberDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(KeyedGuardianIdentifiers::class)]
#[CoversClass(NoMemberDirectory::class)]
final class GuardiansAndMembersTest extends TestCase
{
    private const string KEY = 'a key of the guardians, long enough for the test';

    public function testAGuardianIsTheKeyedHashOfTheirAddressInLowercase(): void
    {
        $guardians = new KeyedGuardianIdentifiers(self::KEY);

        self::assertSame('guardian-'.hash_hmac('sha256', "phil/guardian-consent-bundle\0guardian\0parent@exämple.org", self::KEY), $guardians->of('Parent@ExÄmple.ORG')->value);
        self::assertTrue($guardians->of('parent@example.org')->equals($guardians->of('PARENT@EXAMPLE.ORG')));
        self::assertFalse($guardians->of('parent@example.org')->equals(new KeyedGuardianIdentifiers(self::KEY.'!')->of('parent@example.org')));
    }

    public function testTheKeyIsThirtyTwoBytesAtLeast(): void
    {
        self::assertSame(73, \strlen(new KeyedGuardianIdentifiers(str_repeat('k', 32))->of('a@b')->value));

        $this->expectExceptionObject(InvalidConfiguration::because("The key of the guardians' identifiers is at least 32 bytes: read it from the secrets vault."));

        new KeyedGuardianIdentifiers(str_repeat('k', 31));
    }

    public function testTheDefaultDirectoryKnowsNobody(): void
    {
        $directory = new NoMemberDirectory();

        self::assertNull($directory->nameOf(new MemberId('member-1')));
        self::assertNull($directory->addressOf(new MemberId('member-1')));
    }
}
