<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Tests\Unit\Application;

use Phil\LocaleBundle\Application\AccountPreference;
use Phil\LocaleBundle\Application\Contract\CurrentAccount;
use Phil\LocaleBundle\Domain\Model\AccountLocale;
use Phil\LocaleBundle\Tests\Unit\Fixture\MemoryAccounts;
use Phil\LocaleDimensions\Locale;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccountLocale::class)]
#[CoversClass(AccountPreference::class)]
final class AccountPreferenceTest extends TestCase
{
    public function testTheLanguageOfTheAccount(): void
    {
        $accounts = new MemoryAccounts('ada', ['bob' => 'en']);
        $preference = new AccountPreference($accounts, $accounts);

        self::assertNull($preference->current());
        self::assertSame('ada', $preference->keep(Locale::fromString('fr')));
        self::assertSame('fr', $preference->current());
        self::assertSame(['bob' => 'en', 'ada' => 'fr'], $accounts->kept);
    }

    /**
     * PostgreSQL refuses a null character and malformed UTF-8 with an error, which would be that of every page.
     */
    #[DataProvider('identifiers')]
    public function testAnIdentifierNoRowCanHoldIsNoAccount(?string $identifier, bool $isKept): void
    {
        $accounts = new MemoryAccounts($identifier);
        $preference = new AccountPreference($accounts, $accounts);

        self::assertSame($isKept ? $identifier : null, $preference->keep(Locale::fromString('fr')));
        self::assertSame($isKept ? 'fr' : null, $preference->current());
        self::assertCount($isKept ? 1 : 0, $accounts->kept);
    }

    /**
     * @return iterable<string, array{?string, bool}>
     */
    public static function identifiers(): iterable
    {
        yield 'nobody' => [null, false];
        yield 'an empty one' => ['', false];
        yield 'a null character' => ["ada\0", false];
        yield 'malformed UTF-8' => ["ad\xE9", false];
        yield '191 characters' => [str_repeat('é', 191), true];
        yield '192 characters' => [str_repeat('a', 192), false];
    }

    public function testWithoutAStoreTheAccountIsLeftAlone(): void
    {
        $current = $this->createMock(CurrentAccount::class);
        $current->expects($this->never())->method('identifier');

        self::assertNull(new AccountPreference($current)->current());
        self::assertNull(new AccountPreference($current)->keep(Locale::fromString('fr')));

        $accounts = new MemoryAccounts('ada');
        self::assertNull(new AccountPreference(locales: $accounts)->keep(Locale::fromString('fr')));
        self::assertSame([], $accounts->kept);
    }

    public function testARow(): void
    {
        $row = new AccountLocale('ada', 'fr');

        self::assertSame(['ada', 'fr'], [$row->account, $row->locale]);
    }
}
