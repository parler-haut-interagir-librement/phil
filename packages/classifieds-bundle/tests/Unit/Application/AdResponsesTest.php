<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Tests\Unit\Application;

use Phil\ClassifiedsBundle\Application\AdResponses;
use Phil\ClassifiedsBundle\Domain\DeclineReason;
use Phil\ClassifiedsBundle\Domain\Event\ResponseAccepted;
use Phil\ClassifiedsBundle\Domain\Event\ResponseDeclined;
use Phil\ClassifiedsBundle\Domain\Event\ResponseReceived;
use Phil\ClassifiedsBundle\Domain\Event\ResponseWithdrawn;
use Phil\ClassifiedsBundle\Domain\Exception\InvalidQuery;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownAd;
use Phil\ClassifiedsBundle\Domain\Exception\UnknownResponse;
use Phil\ClassifiedsBundle\Domain\Model\AdResponse;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\ClassifiedsBundle\Tests\Unit\Fixture\World;
use Phil\Listings\Exception\ResponseRefused;
use Phil\Listings\KindPolicies;
use Phil\Listings\Refusal;
use Phil\Listings\Responder;
use Phil\Listings\ResponseId;
use Phil\Listings\ResponseStatus;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\ClassifiedsBundle')]
final class AdResponsesTest extends TestCase
{
    use AssertsRefusal;

    public function testAResponseWaitsForTheAuthor(): void
    {
        $world = new World();
        $ad = $world->ad();
        $world->dispatcher->flush();
        self::assertNull($world->responses->refusal($ad, World::member('bob')));
        $response = $world->respond();

        self::assertSame([ResponseStatus::Pending, 'ada', 'bob', false, null, null], [$response->status(), $response->author, $response->respondent, $response->permitsContact(), $response->declineReason(), $response->decidedAt()]);
        self::assertEquals([new ResponseReceived(World::id('ad-1'), ResponseId::of('bob-ad-1'), World::member('ada'))], $world->dispatcher->flush());
        $world->entityManager->clear();
        self::assertEquals($world->clock->now(), $world->answers->get(ResponseId::of('bob-ad-1'))?->sentAt);
    }

    public function testWhoMayNotRespond(): void
    {
        $world = new World(maxOpenResponses: 2);
        $ad = $world->ad();
        $world->ad('knife', content: World::content(category: 'knives'));
        $world->respond('eve');
        $world->community->blocks = [['ada', 'blocked'], ['blocker', 'ada']];
        $world->community->suspended = ['suspended'];
        $world->community->ages = ['minor' => 17, 'adult' => 18];

        $this->assertRefusal(Refusal::OwnListing, static fn (): AdResponse => $world->respond('ada'));
        $this->assertRefusal(Refusal::AlreadyResponded, static fn (): AdResponse => $world->respond('eve', id: 'again'));
        $this->assertRefusal(Refusal::NotOpen, static fn (): AdResponse => $world->respond('suspended'));
        self::assertSame(Refusal::NotOpen, $world->responses->refusal($ad, World::member('suspended')));
        $this->assertRefusal(Refusal::AgeUnknown, static fn (): AdResponse => $world->respond('bob', 'knife'));
        $this->assertRefusal(Refusal::TooYoung, static fn (): AdResponse => $world->respond('minor', 'knife'));
        self::assertSame(ResponseStatus::Pending, $world->respond('adult', 'knife')->status());

        // A member who may not see the ad does not learn that it exists.
        foreach (['blocked', 'blocker'] as $member) {
            self::assertThrows(UnknownAd::class, static fn (): AdResponse => $world->respond($member));
            self::assertSame(Refusal::Blocked, $world->responses->refusal($ad, World::member($member)));
        }

        $world->respond('dan');
        $this->assertRefusal(Refusal::Full, static fn (): AdResponse => $world->respond('zoe'));
    }

    public function testTheAdOfASuspendedAuthorTakesNoResponse(): void
    {
        $world = new World();
        $ad = $world->ad();
        $world->community->suspended = ['ada'];

        self::assertSame(Refusal::NotOpen, $world->responses->refusal($ad, World::member('bob')));
        self::assertThrows(UnknownAd::class, static fn (): AdResponse => $world->respond());
    }

    public function testAnAuthorSuspendedMeanwhileReceivesNothing(): void
    {
        $world = new World();
        $world->ad();

        $responses = new AdResponses($world->answers, new World($world->entityManager->getConnection(), create: false)->board, $world->changes, $this->responder($world), $world->community);
        $world->community->suspended = ['ada'];

        $this->assertRefusal(Refusal::NotOpen, static fn (): AdResponse => $responses->respond(World::id('ad-1'), ResponseId::of('r1'), World::member('bob')));
        self::assertSame([1, 0], $world->rows());
    }

    public function testAnIdentifierAlreadyTakenIsRefused(): void
    {
        $world = new World();
        $world->ad();
        $world->ad('ad-2', 'dan');
        $world->respond('bob', id: 'same');
        $world->dispatcher->flush();

        $this->assertRefusal(Refusal::IdentifierTaken, static fn (): AdResponse => $world->respond('eve', id: 'same'));
        $this->assertRefusal(Refusal::IdentifierTaken, static fn (): AdResponse => $world->respond('eve', 'ad-2', 'same'));
        self::assertSame([], $world->dispatcher->flush());
        $world->entityManager->clear();
        $kept = $world->answers->get(ResponseId::of('same'));
        self::assertSame(['bob', 'ad-1'], [$kept?->respondent, $kept?->ad->id]);
        self::assertTrue($world->entityManager->isOpen());
    }

    public function testTheFirstContactOfEachIsTold(): void
    {
        $world = new World();
        $world->ad();
        $world->ad('ad-2', 'dan');
        $world->respond('bob');
        $world->respond('eve');
        $world->respond('bob', 'ad-2');
        $world->dispatcher->flush();

        foreach ([['bob-ad-1', 'ada'], ['eve-ad-1', 'ada'], ['bob-ad-2', 'dan']] as [$response, $author]) {
            $world->travel('+1 minute');
            $accepted = $world->responses->accept(ResponseId::of($response), World::member($author));
            self::assertSame([ResponseStatus::Accepted, true], [$accepted->status(), $accepted->permitsContact()]);
            self::assertEquals($world->clock->now(), $accepted->decidedAt());
        }

        self::assertEquals([
            new ResponseAccepted(World::id('ad-1'), ResponseId::of('bob-ad-1'), World::member('ada'), World::member('bob'), true, true),
            new ResponseAccepted(World::id('ad-1'), ResponseId::of('eve-ad-1'), World::member('ada'), World::member('eve'), false, true),
            new ResponseAccepted(World::id('ad-2'), ResponseId::of('bob-ad-2'), World::member('dan'), World::member('bob'), true, false),
        ], $world->dispatcher->flush());

        // They did write to each other, even once the response is withdrawn.
        $world->responses->withdraw(ResponseId::of('bob-ad-2'), World::member('bob'));
        self::assertTrue($world->answers->hasMadeContact(World::member('dan')));
    }

    public function testNoOneIsPutInTouchOnceBlockedOrSuspended(): void
    {
        $world = new World();
        $world->ad();
        $world->respond();

        $accept = static fn (): AdResponse => $world->responses->accept(ResponseId::of('bob-ad-1'), World::member('ada'));

        foreach (['ada', 'bob'] as $suspended) {
            $world->community->suspended = [$suspended];
            $this->assertRefusal(Refusal::NotOpen, $accept);
        }

        $world->community->suspended = [];
        $world->community->blocks = [['bob', 'ada']];
        $this->assertRefusal(Refusal::Blocked, $accept);

        $world->community->blocks = [];
        self::assertSame(ResponseStatus::Accepted, $accept()->status());
        self::assertForbidden($accept);
    }

    public function testADeclinedMemberMayRespondAgain(): void
    {
        $world = new World();
        $world->ad();
        $world->respond();
        $world->dispatcher->flush();

        $declined = $world->responses->decline(ResponseId::of('bob-ad-1'), World::member('ada'));

        self::assertSame([ResponseStatus::Declined, DeclineReason::Author], [$declined->status(), $declined->declineReason()]);
        self::assertEquals([new ResponseDeclined(World::id('ad-1'), ResponseId::of('bob-ad-1'), World::member('bob'), DeclineReason::Author)], $world->dispatcher->flush());
        self::assertSame(ResponseStatus::Pending, $world->respond(id: 'second')->status());
        self::assertFalse($world->answers->hasMadeContact(World::member('bob')));
    }

    public function testWithdrawingClosesTheExactPlace(): void
    {
        $world = new World();
        $world->ad();
        $world->accepted();
        self::assertSame('12 Example Street', $world->board->location($world->stored(), World::member('bob'))->exact);

        $world->dispatcher->flush();
        $withdrawn = $world->responses->withdraw(ResponseId::of('bob-ad-1'), World::member('bob'));

        self::assertSame([ResponseStatus::Withdrawn, false, null], [$withdrawn->status(), $withdrawn->permitsContact(), $withdrawn->declineReason()]);
        self::assertEquals([new ResponseWithdrawn(World::id('ad-1'), ResponseId::of('bob-ad-1'), World::member('ada'))], $world->dispatcher->flush());
        self::assertNull($world->board->location($world->stored(), World::member('bob'))->exact);
    }

    public function testTheResponsesOfOthersAreUnknown(): void
    {
        $world = new World();
        $world->ad();
        $world->respond();

        $id = ResponseId::of('bob-ad-1');

        foreach ([
            static fn (): AdResponse => $world->responses->accept($id, World::member('eve')),
            static fn (): AdResponse => $world->responses->accept($id, World::member('bob')),
            static fn (): AdResponse => $world->responses->decline($id, World::member('eve')),
            static fn (): AdResponse => $world->responses->withdraw($id, World::member('ada')),
            static fn (): AdResponse => $world->responses->withdraw(ResponseId::of('none'), World::member('bob')),
        ] as $act) {
            self::assertThrows(UnknownResponse::class, $act);
        }

        self::assertThrows(UnknownAd::class, static fn (): array => $world->responses->ofAd(World::id('ad-1'), World::member('bob')));
    }

    /**
     * A page loaded a moment ago still knows what was deleted since.
     */
    public function testAResponseDeletedMeanwhileIsUnknown(): void
    {
        $world = new World();
        $world->ad();
        $world->respond();
        $world->dispatcher->flush();
        $world->entityManager->getConnection()->executeStatement('DELETE FROM phil_classifieds_response');

        self::assertThrows(UnknownResponse::class, static fn (): AdResponse => $world->responses->accept(ResponseId::of('bob-ad-1'), World::member('ada')));
        self::assertSame([], $world->dispatcher->flush());
        $world->entityManager->getConnection()->executeStatement('DELETE FROM phil_classifieds_ad');
        self::assertThrows(UnknownAd::class, static fn (): AdResponse => $world->responses->withdraw(ResponseId::of('bob-ad-1'), World::member('bob')));
    }

    public function testTheListsAreNewestFirst(): void
    {
        $world = new World();
        $world->ad();
        $world->ad('ad-2', 'dan');
        $world->respond('bob');
        $world->travel('+1 minute');
        $world->respond('eve');
        $world->respond('bob', 'ad-2');

        $ada = World::member('ada');
        $bob = World::member('bob');

        self::assertSame(['eve-ad-1', 'bob-ad-1'], $this->ids($world->responses->ofAd(World::id('ad-1'), $ada)));
        self::assertSame(['bob-ad-1'], $this->ids($world->responses->ofAd(World::id('ad-1'), $ada, 1, 1)));
        self::assertSame(['bob-ad-2', 'bob-ad-1'], $this->ids($world->responses->ofRespondent($bob)));
        self::assertSame(['bob-ad-2'], $this->ids($world->responses->ofRespondent($bob, 1)));
        self::assertSame(['bob-ad-1'], $this->ids($world->responses->ofRespondent($bob, 100, 1)));

        foreach ([[0, 0], [101, 0], [1, -1]] as [$limit, $offset]) {
            self::assertThrows(InvalidQuery::class, static fn (): array => $world->responses->ofAd(World::id('ad-1'), $ada, $limit, $offset));
            self::assertThrows(InvalidQuery::class, static fn (): array => $world->responses->ofRespondent($bob, $limit, $offset));
        }
    }

    public function testASiteMaySuspendNoOne(): void
    {
        $world = new World();
        $ad = $world->ad();
        $responses = new AdResponses($world->answers, $world->board, $world->changes, $this->responder($world));

        self::assertNull($responses->refusal($ad, World::member('bob')));
        $responses->respond(World::id('ad-1'), ResponseId::of('r1'), World::member('bob'));
        self::assertTrue($responses->accept(ResponseId::of('r1'), World::member('ada'))->permitsContact());
    }

    private function responder(World $world): Responder
    {
        return new Responder(new KindPolicies([$world->policy]), $world->community, $world->community, $world->answers, $world->clock);
    }

    /**
     * @param list<AdResponse> $responses
     *
     * @return list<string>
     */
    private function ids(array $responses): array
    {
        return array_map(static fn (AdResponse $response): string => $response->id, $responses);
    }

    /**
     * @param callable(): mixed $act
     */
    private function assertRefusal(Refusal $refusal, callable $act): void
    {
        try {
            $act();
        } catch (ResponseRefused $responseRefused) {
            self::assertSame($refusal, $responseRefused->refusal);

            return;
        }

        self::fail('Nothing was refused as '.$refusal->value);
    }
}
