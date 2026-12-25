<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Http;

use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Tests\Unit\Fixture\Pages;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNamespace;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversNamespace('Phil\CarpoolBundle')]
final class TeamControllerTest extends PagesTestCase
{
    public function testTheTeamProposesARide(): void
    {
        $ride = $this->world->ride();
        $waiting = $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'ada', new Area('Verdun'));
        $this->world->waiting->join(World::EVENT, Direction::FromEvent, 'nameless', new Area('Laval'));

        $response = $this->pages->get('/spring/team', member: 'organiser');
        self::assertPage(200, $response);
        $page = Pages::crawl($response);
        self::assertSame(['Carpool, for the team: Spring Days', '2 people wait', 'Name of ada', 'A participant'], [$page->filter('h1')->text(), $page->filter('h2')->text(), ...$page->filter('#waiting ~ article h3')->extract(['_text'])]);
        self::assertStringContainsString('No ride has enough seats for now.', $page->text());
        $form = $page->selectButton('Propose this ride')->form();
        self::assertSame(['action' => 'propose', '_token' => 'token-phil_carpool', 'waiting' => $waiting->id, 'ride' => $ride->id], self::values($form));

        self::assertRedirect('/spring/team?saved=propose', $this->pages->post('/spring/team', self::values($form), 'organiser'));
        self::assertSame(RequestStatus::Proposed, $this->world->repository->requestsOf('ada')[0]->status());
        self::assertStatus('The ride is proposed.', $this->pages->get('/spring/team', ['saved' => 'propose'], 'organiser'));
        self::assertAlert('This ride cannot be proposed to this person. Choose another.', $this->pages->post('/spring/team', self::values($form), 'organiser'));
    }

    public function testTheTeamRemovesARide(): void
    {
        $this->world->ride();
        $form = Pages::crawl($this->pages->get('/spring/team', member: 'organiser'))->selectButton('Yes, remove this ride')->form();

        self::assertAlert('The form expired. Send it again.', $this->pages->post('/spring/team', ['_token' => 'x'] + self::values($form), 'organiser'));
        self::assertRedirect('/spring/team?saved=remove', $this->pages->post('/spring/team', self::values($form), 'organiser'));
        self::assertSame([2, 0, 0, 0], $this->world->rows());
        $page = $this->pages->get('/spring/team', ['saved' => 'remove'], 'organiser');
        self::assertStatus('The ride is removed.', $page);
        self::assertStringContainsString('No ride is offered for now.', Pages::crawl($page)->text());
        self::assertStringContainsString('Nobody waits for a ride.', Pages::crawl($page)->text());
    }

    public function testARideOfAnotherEventIsOutOfReach(): void
    {
        $ride = $this->world->ride(event: 'autumn');

        try {
            $this->pages->post('/spring/team', ['action' => 'remove', 'ride' => $ride->id], 'organiser');
            self::fail('Removed.');
        } catch (NotFoundHttpException) {
            self::assertSame([2, 1, 0, 0], $this->world->rows());
        }
    }

    public function testThePages(): void
    {
        for ($i = 0; $i < 26; ++$i) {
            $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'member-'.$i, new Area('Verdun'));
        }

        self::assertSame('/spring/team?page=2', Pages::crawl($this->pages->get('/spring/team', member: 'organiser'))->filter('a[rel=next]')->attr('href'));
        self::assertCount(1, Pages::crawl($this->pages->get('/spring/team', ['page' => '2'], 'organiser'))->filter('#waiting ~ article'));
        $refused = $this->pages->get('/spring/team', ['page' => 'x'], 'organiser');
        self::assertAlert('Give the seats and the kilometres as whole numbers.', $refused);
        self::assertCount(25, Pages::crawl($refused)->filter('#waiting ~ article'));
    }

    public function testAnotherActionIsABadRequest(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->pages->post('/spring/team', ['action' => 'dance'], 'organiser');
    }

    public function testAParticipantIsNotOfTheTeam(): void
    {
        $this->expectException(AccessDeniedException::class);
        $this->pages->get('/spring/team');
    }
}
