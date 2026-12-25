<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Http;

use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Tests\Unit\Fixture\Pages;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNamespace;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[CoversNamespace('Phil\CarpoolBundle')]
final class BoardControllerTest extends PagesTestCase
{
    public function testTheBoardListsTheRidesOfADirection(): void
    {
        $there = $this->world->ride();
        $back = $this->world->ride('other', direction: Direction::FromEvent);

        $response = $this->pages->get('/spring');
        $page = Pages::crawl($response);

        self::assertPage(200, $response);
        self::assertSame(['Carpool: Spring Days', 'One ride', 'From Rosemont'], [$page->filter('h1')->text(), $page->filter('h2')->text(), $page->filter('article h3')->text()]);
        self::assertSame('/spring/rides/'.$there->id, $page->filter('article a')->attr('href'));
        self::assertStringContainsString('Trois-Rivières', $page->filter('main')->text());
        self::assertSame(['Find a ride'], $page->filter('nav a[aria-current=page]')->extract(['_text']));
        self::assertSame(['1', '7', '1'], $page->filter('#seats')->extract(['min', 'max', 'value'])[0]);

        $page = Pages::crawl($this->pages->get('/spring', ['direction' => 'from_event', 'near' => 'Laval']));
        self::assertSame('/spring/rides/'.$back->id, $page->filter('article a')->attr('href'));
        self::assertSame('Back to Rosemont', $page->filter('article h3')->text());
        self::assertSame('from_event', $page->filter('input[type=radio][checked]')->attr('value'));
        self::assertSame('/spring/waiting?direction=from_event&near=Laval', $page->selectLink('No ride suits you? Join the waiting list.')->attr('href'));
        self::assertSame('to_event', Pages::crawl($this->pages->get('/spring', ['direction' => 'up']))->filter('input[type=radio][checked]')->attr('value'));
    }

    public function testTheFactsOfARide(): void
    {
        $this->world->ride();
        $facts = static fn (Crawler $page): array => $page->filter('article dd')->each(static fn (Crawler $one): string => str_replace("\u{202F}", ' ', $one->text()));

        self::assertSame(['To the event', 'Saturday, April 10, 2027 at 6:30 AM', 'Name of driver', '140 km', '3', 'CA$10.00 per seat, settled between you: this site takes no payment'], $facts(Pages::crawl($this->pages->get('/spring'))));
        self::assertSame('This is your ride', array_last($facts(Pages::crawl($this->pages->get('/spring', member: 'driver')))));

        $french = Pages::crawl($this->pages->get('/spring', locale: 'fr'));
        self::assertSame('fr', $french->filter('html')->attr('lang'));
        self::assertStringContainsString('samedi 10 avril 2027', $facts($french)[1]);
    }

    public function testTheSeatsSearchedAreBounded(): void
    {
        $this->world->ride();

        foreach (['0' => '1', '3' => '3', '7' => '7', '8' => '7'] as $typed => $seats) {
            self::assertSame($seats, Pages::crawl($this->pages->get('/spring', ['seats' => (string) $typed]))->filter('#seats')->attr('value'));
        }

        self::assertCount(0, Pages::crawl($this->pages->get('/spring', ['seats' => '4']))->filter('article'));
        $refused = $this->pages->get('/spring', ['seats' => 'x']);
        self::assertAlert('Give the seats and the kilometres as whole numbers.', $refused);
        self::assertCount(1, Pages::crawl($refused)->filter('article'), 'the rides are still there');
        self::assertSame('1', Pages::crawl($refused)->filter('#seats')->attr('value'));

        for ($i = 0; $i < 20; ++$i) {
            $this->world->ride('driver-'.$i);
        }

        self::assertCount(20, Pages::crawl($this->pages->get('/spring', ['page' => 'x']))->filter('article'));
    }

    public function testAnAreaTooLongIsRefused(): void
    {
        self::assertAlert('Fill in every line, with 120 characters at most.', $this->pages->get('/spring', ['near' => str_repeat('a', 121)]));
        self::assertPage(200, $this->pages->get('/spring', ['near' => '  ']));
    }

    public function testThePagesKeepWhatWasSearched(): void
    {
        for ($i = 0; $i < 41; ++$i) {
            $this->world->ride('driver-'.$i);
        }

        $links = static fn (Crawler $page): array => $page->filter('a[rel]')->extract(['rel', 'href']);

        self::assertSame([['next', '/spring?direction=to_event&seats=1&near=Laval&page=2']], $links(Pages::crawl($this->pages->get('/spring', ['near' => 'Laval']))));
        $second = Pages::crawl($this->pages->get('/spring', ['page' => '2']));
        self::assertSame(['prev', 'next'], $second->filter('a[rel]')->extract(['rel']));
        self::assertStringContainsString('Page 2 of 3', $second->text());
        self::assertSame(['prev'], Pages::crawl($this->pages->get('/spring', ['page' => '3']))->filter('a[rel]')->extract(['rel']));
    }

    public function testNobodyElseGetsIn(): void
    {
        foreach (['/spring', '/spring/mine', '/spring/waiting', '/spring/rides/new', '/spring/rides/'.self::NOBODY, '/spring/rides/'.self::NOBODY.'/edit'] as $path) {
            foreach (['' => $path, 'outsider' => $path] as $member => $address) {
                try {
                    $this->pages->get($address, member: $member);
                    self::fail($address);
                } catch (AccessDeniedException) {
                    self::assertNotSame('ada', $this->pages->access->member);
                }
            }
        }
    }

    public function testAnEventIsNotRevealedToSomeoneSignedOut(): void
    {
        try {
            $this->pages->get('/winter');
            self::fail('Found.');
        } catch (NotFoundHttpException) {
        }

        $this->expectException(AccessDeniedException::class);
        $this->pages->get('/winter', member: '');
    }

    public function testTheTeamHasItsLink(): void
    {
        self::assertCount(4, Pages::crawl($this->pages->get('/spring'))->filter('nav a'));
        self::assertSame('/spring/team', Pages::crawl($this->pages->get('/spring', member: 'organiser'))->filter('nav li:last-child a')->attr('href'));
    }

    public function testJoiningAndLeavingTheWaitingList(): void
    {
        $form = Pages::crawl($this->pages->get('/spring/waiting', ['direction' => 'from_event', 'near' => 'Laval']));
        self::assertSame(['from_event', 'Laval', '1', 'consent'], [$form->filter('input[type=radio][checked]')->attr('value'), $form->filter('#area')->attr('value'), $form->filter('#seats')->attr('value'), $form->filter('form')->attr('aria-describedby')]);

        self::assertRedirect('/spring/mine?saved=join', $this->pages->post('/spring/waiting', ['action' => 'join', 'direction' => 'to_event', 'area' => 'Laval', 'seats' => '7']));
        $waiting = $this->world->repository->waitingOf('ada')[0];
        self::assertSame(['Laval', 7, Direction::ToEvent], [$waiting->area()->label(), $waiting->seats(), $waiting->direction]);

        $mine = $this->pages->get('/spring/mine', ['saved' => 'join']);
        self::assertStatus('You are on the waiting list.', $mine);
        self::assertStringContainsString('Laval — 7 seats', Pages::crawl($mine)->text());

        self::assertRedirect('/spring/mine?saved=leave', $this->pages->post('/spring/waiting', ['action' => 'leave', 'direction' => 'to_event']));
        self::assertSame([], $this->world->repository->waitingOf('ada'));
        self::assertStatus('You are off the waiting list.', $this->pages->get('/spring/mine', ['saved' => 'leave']));
    }

    public function testTheWaitingListRefuses(): void
    {
        $fields = ['action' => 'join', 'direction' => 'to_event', 'area' => 'Laval', 'seats' => '8'];
        $refused = $this->pages->post('/spring/waiting', $fields);
        self::assertAlert('Choose from 1 to 7 seats.', $refused);
        $page = Pages::crawl($refused);
        self::assertSame(['Laval', '8', 'consent refusal'], [$page->filter('#area')->attr('value'), $page->filter('#seats')->attr('value'), $page->filter('form')->attr('aria-describedby')]);

        self::assertAlert('Choose the direction of the ride.', $this->pages->post('/spring/waiting', ['direction' => 'up'] + $fields));
        self::assertAlert('The form expired. Send it again.', $this->pages->post('/spring/waiting', ['_token' => 'x', 'seats' => '1'] + $fields));
        self::assertSame([2, 0, 0, 0], $this->world->rows());

        $this->expectException(BadRequestHttpException::class);
        $this->pages->post('/spring/waiting', ['action' => 'dance'] + $fields);
    }

    public function testAnEventDeletedMeanwhileIsNotFound(): void
    {
        $this->pages->tokens->meanwhile = fn (): bool => $this->world->events->remove(World::EVENT);

        $this->expectException(NotFoundHttpException::class);
        $this->pages->post('/spring/waiting', ['action' => 'join', 'direction' => 'to_event', 'area' => 'Laval', 'seats' => '1']);
    }

    public function testWhatAMemberHasInTheCarpool(): void
    {
        $empty = Pages::crawl($this->pages->get('/spring/mine'));
        self::assertSame(['You offer no ride.', 'You asked for no seat.', 'You are not on the waiting list.'], $empty->filter('section > p')->each(static fn (Crawler $one): string => $one->text()));

        $mine = $this->world->ride('ada');
        $this->world->ask($mine, 'bob');
        $asked = $this->world->ride();
        $request = $this->world->ask($asked, 'ada', 2);
        $other = $this->world->ride('other');
        $this->world->seats->decline($this->world->ask($other, 'ada')->id, 'other');
        $this->world->waiting->join(World::EVENT, Direction::FromEvent, 'ada', new Area('Laval'));

        $page = Pages::crawl($this->pages->get('/spring/mine', ['saved' => 'dance']));
        self::assertCount(0, $page->filter('p[role=status]'));
        self::assertStringContainsString('One request awaits your answer.', $page->text());
        $form = $page->selectButton('Withdraw my request')->form();
        self::assertSame(['http://localhost/spring/rides/'.$asked->id, ['action' => 'withdraw', '_token' => 'token-phil_carpool', 'request' => $request->id]], [$form->getUri(), $form->getValues()]);
        self::assertCount(1, $page->filter('button[value=withdraw]'), 'a refusal is not withdrawn');
        self::assertSame(['action' => 'leave', '_token' => 'token-phil_carpool', 'direction' => 'from_event'], $page->selectButton('Leave the waiting list')->form()->getValues());

        foreach (['withdraw' => 'You no longer ask for this ride.', 'cancel' => 'Your ride is cancelled.'] as $saved => $message) {
            self::assertStatus($message, $this->pages->get('/spring/mine', ['saved' => $saved]));
        }
    }

    public function testTheLayoutOfTheApplication(): void
    {
        $page = Pages::crawl(new Pages($this->world, 'own.html.twig')->get('/spring'));

        self::assertSame('Carpool: Spring Days', $page->filter('#own h1')->text());
        self::assertSame('Carpool: Spring Days', $page->filter('title')->text());
    }
}
