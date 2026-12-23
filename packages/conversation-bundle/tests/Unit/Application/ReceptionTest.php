<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Tests\Unit\Application;

use Phil\ConversationBundle\Application\AllInteractions;
use Phil\ConversationBundle\Application\NoContacts;
use Phil\ConversationBundle\Application\Reception;
use Phil\ConversationBundle\Domain\Reception\WhoCanWrite;
use Phil\ConversationBundle\Infrastructure\Doctrine\ConversationTables;
use Phil\ConversationBundle\Infrastructure\Doctrine\DbalConversationRepository;
use Phil\ConversationBundle\Infrastructure\Doctrine\DbalReceptionRepository;
use Phil\ConversationBundle\Tests\Unit\Fixture\FixedContacts;
use Phil\ConversationBundle\Tests\Unit\Fixture\Store;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Reception::class)]
#[CoversClass(NoContacts::class)]
#[CoversClass(AllInteractions::class)]
#[CoversClass(DbalReceptionRepository::class)]
#[CoversClass(DbalConversationRepository::class)]
#[CoversClass(ConversationTables::class)]
final class ReceptionTest extends TestCase
{
    public function testEveryoneMayWriteByDefault(): void
    {
        $reception = new Reception(new DbalReceptionRepository(Store::sqlite()));

        self::assertTrue($reception->mayStart(Store::id('ada'), Store::id('bob')));
        self::assertTrue($reception->mayWrite(Store::id('ada'), Store::id('bob')));
        self::assertEquals([Store::id('bob'), Store::id('cy')], $reception->toNotify(Store::id('ada'), [Store::id('bob'), Store::id('cy')], 'Hi'));
        self::assertSame(WhoCanWrite::Everyone, $reception->settings(Store::id('bob'))->whoCanWrite());
    }

    public function testWhomARecipientLetsWriteDecides(): void
    {
        $store = new Store(contacts: new FixedContacts([['bob', 'ada']]));
        $reception = $store->reception;

        $reception->allow(Store::id('bob'), WhoCanWrite::Contacts);
        self::assertTrue($reception->mayStart(Store::id('ada'), Store::id('bob')));
        self::assertFalse($reception->mayStart(Store::id('cy'), Store::id('bob')));
        self::assertTrue($reception->mayStart(Store::id('bob'), Store::id('cy')), "the setting is the recipient's");

        $reception->allow(Store::id('bob'), WhoCanWrite::Nobody);
        self::assertFalse($reception->mayStart(Store::id('ada'), Store::id('bob')));
        self::assertSame(WhoCanWrite::Nobody, $reception->settings(Store::id('bob'))->whoCanWrite());

        $reception->allow(Store::id('bob'), WhoCanWrite::Everyone);
        self::assertTrue($reception->mayStart(Store::id('cy'), Store::id('bob')));
        self::assertFalse($store->connection->fetchOne('SELECT 1 FROM phil_conversation_reception'), 'the default keeps no row');
    }

    public function testContactsAreNobodyWithoutARelation(): void
    {
        $reception = new Reception(new DbalReceptionRepository(Store::sqlite()));
        $reception->allow(Store::id('bob'), WhoCanWrite::Contacts);

        self::assertFalse($reception->mayStart(Store::id('ada'), Store::id('bob')));
        self::assertFalse(new NoContacts()->areContacts(Store::id('ada'), Store::id('bob')));
    }

    public function testABlockStopsBothWays(): void
    {
        $store = new Store();
        $reception = $store->reception;
        $store->blocks->block('bob', 'ada');

        self::assertFalse($reception->mayStart(Store::id('ada'), Store::id('bob')));
        self::assertFalse($reception->mayStart(Store::id('bob'), Store::id('ada')));
        self::assertFalse($reception->mayWrite(Store::id('ada'), Store::id('bob')));
        self::assertFalse($reception->mayWrite(Store::id('bob'), Store::id('ada')));
        self::assertTrue($reception->mayStart(Store::id('cy'), Store::id('bob')));
    }

    public function testAnIgnoreStopsTheMessagesOfTheIgnoredMemberAlone(): void
    {
        $store = new Store();
        $store->blocks->ignore('bob', 'ada');

        self::assertFalse($store->reception->mayStart(Store::id('ada'), Store::id('bob')));
        self::assertTrue($store->reception->mayStart(Store::id('bob'), Store::id('ada')));
    }

    public function testTheSettingsAreKeptAndForgotten(): void
    {
        $store = new Store();
        $store->reception->allow(Store::id('cy'), WhoCanWrite::Nobody);
        $store->reception->allow(Store::id('bob'), WhoCanWrite::Nobody);

        self::assertSame(WhoCanWrite::Nobody, $store->receptions->of(Store::id('bob'))->whoCanWrite());

        self::assertSame(1, $store->receptions->forget(Store::id('bob')));
        self::assertSame(WhoCanWrite::Everyone, $store->receptions->of(Store::id('bob'))->whoCanWrite());
        self::assertSame(WhoCanWrite::Nobody, $store->receptions->of(Store::id('cy'))->whoCanWrite(), 'the setting of another stays');
        self::assertSame(0, $store->receptions->forget(Store::id('bob')));
    }
}
