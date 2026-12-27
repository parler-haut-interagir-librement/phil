<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit;

use DateTimeImmutable;
use Phil\CuratedLists\Access;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\ListDefinition;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CuratedList::class)]
final class CuratedListTest extends TestCase
{
    private function list(Access $access): CuratedList
    {
        $at = new DateTimeImmutable('2026-12-04T10:00:00+00:00');

        return new CuratedList('01KBQ8Z0000000000000000000', 'ada', new ListDefinition('Picks', access: $access), ['bob'], $at, $at, ['dee']);
    }

    public function testTheOwnerAndTheCollaboratorsCurateAList(): void
    {
        $list = $this->list(Access::Private);

        self::assertTrue($list->isCurator('ada'));
        self::assertTrue($list->isCurator('bob'));
        self::assertFalse($list->isCurator('cy'));
        self::assertFalse($list->isCurator('dee'));
        self::assertFalse($list->isCurator(null));
    }

    public function testAPrivateListIsSeenByItsCuratorsAlone(): void
    {
        $list = $this->list(Access::Private);

        self::assertFalse($list->isPublic());
        self::assertTrue($list->isVisibleTo('ada'));
        self::assertTrue($list->isVisibleTo('bob'));
        self::assertFalse($list->isVisibleTo('dee'));
        self::assertFalse($list->isVisibleTo('cy'));
        self::assertFalse($list->isVisibleTo(null));
    }

    public function testAClosedOrOpenListIsSeenByAnyone(): void
    {
        foreach ([Access::Closed, Access::Open] as $access) {
            $list = $this->list($access);

            self::assertTrue($list->isPublic());
            self::assertTrue($list->isVisibleTo('cy'));
            self::assertTrue($list->isVisibleTo(null));
        }
    }

    public function testAListIsChangedIntoANewOne(): void
    {
        $list = $this->list(Access::Private);
        $later = new DateTimeImmutable('2026-12-05T10:00:00+00:00');

        $renamed = $list->withDefinition(new ListDefinition('New picks'), $later);
        self::assertSame('New picks', $renamed->definition->title);
        self::assertSame([['bob'], ['dee']], [$renamed->collaborators, $renamed->invited]);
        self::assertSame($list->createdAt, $renamed->createdAt);
        self::assertSame($later, $renamed->updatedAt);
        self::assertSame('Picks', $list->definition->title);

        $joined = $list->withCollaborators(['bob', 'cy'], $later);
        self::assertSame([['bob', 'cy'], ['dee']], [$joined->collaborators, $joined->invited]);
        self::assertSame($list->definition, $joined->definition);
        self::assertSame($list->createdAt, $joined->createdAt);
        self::assertSame($later, $joined->updatedAt);
        self::assertSame($list->id, $joined->id);
        self::assertSame($list->owner, $joined->owner);
        self::assertSame($list->id, $renamed->id);
        self::assertSame($list->owner, $renamed->owner);
    }

    public function testTheInvitedMembersAreReplaced(): void
    {
        $list = $this->list(Access::Private);

        self::assertSame(['cy'], $list->withInvited(['cy'])->invited);
        self::assertEquals($list, $list->withInvited(['cy'])->withInvited(['dee']));
    }

    public function testAListIsExported(): void
    {
        self::assertSame([
            'id' => '01KBQ8Z0000000000000000000',
            'created_at' => '2026-12-04T10:00:00+00:00',
            'updated_at' => '2026-12-04T10:00:00+00:00',
            'collaborators' => ['bob'],
            'invited' => ['dee'],
            'title' => 'Picks',
            'description' => '',
            'access' => 'closed',
            'ranked' => false,
        ], $this->list(Access::Closed)->toArray());
    }
}
