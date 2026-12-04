<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Tests\Unit\Infrastructure;

use Phil\IdentityProviderBundle\Application\AccountErasure;
use Phil\IdentityProviderBundle\Domain\Model\Account\Account;
use Phil\IdentityProviderBundle\Domain\Model\Account\AccountAddress;
use Phil\IdentityProviderBundle\Domain\Model\Session\AccountSession;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountAddressRepository;
use Phil\IdentityProviderBundle\Infrastructure\Memory\InMemoryAccountSessionRepository;
use Phil\IdentityProviderBundle\Infrastructure\Privacy\IdentityPrivacy;
use Phil\IdentityProviderBundle\Tests\Unit\Fixture\Services;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(IdentityPrivacy::class)]
final class IdentityPrivacyTest extends TestCase
{
    public function testTheSubjectIsTheIdentifierOfAnAccount(): void
    {
        $services = new Services();
        $privacy = new IdentityPrivacy(new AccountErasure($services->accounts, new InMemoryAccountAddressRepository(), $services->journal, $services->clock, sessionStore: new InMemoryAccountSessionRepository()));
        $ada = $services->account();
        $bob = $services->account('bob@example.com');

        self::assertSame('identity_provider', $privacy->module()->value);
        $export = $privacy->export(DataSubject::fromString($ada->id()));
        self::assertIsArray($export['account'] ?? null);
        self::assertSame('ada@example.com', $export['account']['email'] ?? null);
        self::assertSame([], $privacy->export(DataSubject::fromString('ada@example.com')), 'an address is not an identifier');
        self::assertSame([], $privacy->export(DataSubject::fromString('unknown')));

        $expected = [Account::TABLE => ErasureEffect::Pseudonymised, AccountAddress::TABLE => ErasureEffect::Deleted, AccountSession::TABLE => ErasureEffect::Deleted];
        $report = $privacy->erase(DataSubject::fromString($ada->id()));
        self::assertSame('identity_provider', $report->module->value);
        self::assertSame($expected, $report->effects);
        self::assertTrue($services->accounts->get($ada->id())?->isErased());
        self::assertSame($expected, $privacy->erase(DataSubject::fromString($ada->id()))->effects, 'again, the same report');

        self::assertSame($expected, $privacy->erase(DataSubject::fromString($bob->email()))->effects);
        self::assertFalse($services->accounts->get($bob->id())?->isErased(), 'an address names no account to erase');
        self::assertSame($expected, $privacy->erase(DataSubject::fromString(str_repeat('a', 37)))->effects);
    }
}
