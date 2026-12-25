<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Phil\UserBlocks\RestrictionLevel;
use Phil\UserBlocks\Target;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The blocks of 0.2 copied by the queries the documents give, on the database of the test.
 */
trait CopiesTheBlocks
{
    abstract private function upgraded(): Connection;

    /**
     * @return iterable<string, array{string}>
     */
    public static function documents(): iterable
    {
        foreach (['CHANGELOG.md', 'CHANGELOG.fr.md', 'doc/installation.md', 'doc/fr/installation.md'] as $document) {
            yield $document => [$document];
        }
    }

    #[DataProvider('documents')]
    public function testTheUpgradeKeepsTheBlocksWithTheQueriesOfTheDocument(string $document): void
    {
        $upgrade = new BlocksUpgrade($this->upgraded());
        $upgrade->install([['ada', 'bob'], ['ada', 'cy'], ['Dee', 'ada']]);
        $upgrade->run($upgrade->migration((string) file_get_contents(\dirname(__DIR__, 3).'/'.$document)), BlocksUpgrade::mute('ada', 'cy'));

        $store = $upgrade->store();
        self::assertSame(3, $store->countRestrictionsOf('ada') + $store->countRestrictionsOf('Dee'));

        foreach ([['ada', 'bob'], ['ada', 'cy'], ['Dee', 'ada']] as [$owner, $member]) {
            $restriction = $store->find($owner, Target::member($member));
            self::assertSame(RestrictionLevel::Block, $restriction?->level, $owner.' blocked '.$member);
            self::assertNull($restriction->until);
        }

        self::assertEqualsWithDelta(time(), $store->find('ada', Target::member('bob'))?->since->getTimestamp(), 60, 'The copy is dated in UTC.');
    }

    public function testTheUpgradeLeavesAloneTheMeasureOfAnotherSpelling(): void
    {
        $upgrade = new BlocksUpgrade($this->upgraded());
        $upgrade->install([['Ada', 'bob']]);
        $upgrade->run($upgrade->migration((string) file_get_contents(\dirname(__DIR__, 3).'/doc/installation.md')), BlocksUpgrade::mute('ada', 'bob'));

        self::assertSame(RestrictionLevel::Mute, $upgrade->store()->find('ada', Target::member('bob'))?->level);
        self::assertSame(RestrictionLevel::Block, $upgrade->store()->find('Ada', Target::member('bob'))?->level);
    }
}
