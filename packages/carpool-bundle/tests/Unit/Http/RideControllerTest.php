<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Http;

use Phil\CarpoolBundle\Application\CostSharing;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Enum\RequestStatus;
use Phil\CarpoolBundle\Domain\Model\Area;
use Phil\CarpoolBundle\Domain\Model\Ride;
use Phil\CarpoolBundle\Tests\Unit\Fixture\Pages;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversNamespace;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[CoversNamespace('Phil\CarpoolBundle')]
final class RideControllerTest extends PagesTestCase
{
    private const array OFFER = ['way' => 'to_event', 'departs_at' => '2027-04-10T06:30', 'area' => 'Rosemont', 'meeting_point' => 'At the library', 'seats' => '3', 'kilometers' => '140', 'contribution' => '18,90', 'features' => ['pets']];

    private const array BACK = ['way' => 'both', 'return_departs_at' => '2027-04-11T18:30', 'return_meeting_point' => 'At the gate'];

    /**
     * @param array<string, mixed>|null $fields
     */
    private function assertMissing(string $path, string $member = 'ada', ?array $fields = null): void
    {
        try {
            null === $fields ? $this->pages->get($path, member: $member) : $this->pages->post($path, $fields, $member);
            $found = true;
        } catch (NotFoundHttpException) {
            $found = false;
        }

        self::assertFalse($found, 'Found: '.$path);
    }

    private function path(Ride $ride, string $event = World::EVENT): string
    {
        return '/'.$event.'/rides/'.$ride->id;
    }

    public function testARideIsOffered(): void
    {
        $response = $this->pages->post('/spring/rides/new', self::OFFER);
        $ride = $this->world->repository->ridesOf('ada')[0];

        self::assertRedirect($this->path($ride).'?saved=offer', $response);
        self::assertSame([Direction::ToEvent, 'At the library', '18.90', 'Rosemont', '2027-04-10T06:30'], [$ride->direction, $ride->meetingPoint(), $ride->contribution()->toDecimal(), $ride->area()->label(), $ride->departsAt(World::at('now')->getTimezone())->format('Y-m-d\TH:i')]);
        self::assertStatus('Your ride is offered.', $this->pages->get($this->path($ride), ['saved' => 'offer']));
    }

    public function testBothWaysAreOffered(): void
    {
        $response = $this->pages->post('/spring/rides/new', self::BACK + self::OFFER);
        [$there, $back] = $this->world->repository->ridesOf('ada');

        self::assertRedirect($this->path($there).'?saved=offer', $response);
        self::assertSame([$back->id, Direction::FromEvent, 'At the gate'], [$there->other(), $back->direction, $back->meetingPoint()]);
    }

    public function testTheFormOfAnOffer(): void
    {
        $page = Pages::crawl($this->pages->get('/spring/rides/new'));
        self::assertSame(['Offer a ride: Spring Days', 'both', '7', 'Offer the ride'], [$page->filter('h1')->text(), $page->filter('input[type=radio][checked]')->attr('value'), $page->filter('#seats')->attr('max'), $page->filter('button')->text()]);
        self::assertStringContainsString('CA$0.54 per kilometre', $page->filter('#contribution-help')->text());
        self::assertStringContainsString('America/Toronto', $page->filter('#timezone')->text());
        self::assertSame('from_event', Pages::crawl($this->pages->get('/spring/rides/new', ['direction' => 'from_event']))->filter('input[type=radio][checked]')->attr('value'));
        self::assertCount(0, $page->filter('[role]'));
    }

    public function testAnOfferRefusedKeepsWhatWasTyped(): void
    {
        $refused = $this->pages->post('/spring/rides/new', ['contribution' => '18.91'] + self::BACK + self::OFFER);
        self::assertAlert('For 140 km and 3 seats, each seat asks for 18.90 CAD at most: the driver keeps a share too.', $refused);
        $page = Pages::crawl($refused);

        self::assertSame(['both', 'Rosemont', '18.91', '2027-04-11T18:30', 'refusal'], [$page->filter('input[type=radio][checked]')->attr('value'), $page->filter('#area')->attr('value'), $page->filter('#contribution')->attr('value'), $page->filter('#return_departs_at')->attr('value'), $page->filter('form')->attr('aria-describedby')]);
        self::assertSame(['pets'], $page->filter('input[type=checkbox][checked]')->extract(['value']));
        self::assertSame('At the library', $page->filter('#meeting_point')->text());

        self::assertAlert('Choose the direction of the ride.', $this->pages->post('/spring/rides/new', ['way' => ''] + self::OFFER));
        self::assertAlert('The form expired. Send it again.', $this->pages->post('/spring/rides/new', ['_token' => ''] + self::OFFER));
        self::assertAlert('Give the date and the time of each departure. An hour the clocks skip does not exist.', $this->pages->post('/spring/rides/new', ['return_departs_at' => ''] + self::BACK + self::OFFER));
        self::assertSame([2, 0, 0, 0], $this->world->rows());
    }

    public function testAnEventDeletedMeanwhileIsNotFound(): void
    {
        foreach ([self::OFFER, self::BACK + self::OFFER] as $fields) {
            $this->world->event();
            $this->pages->tokens->meanwhile = fn (): bool => $this->world->events->remove(World::EVENT);
            $this->assertMissing('/spring/rides/new', fields: $fields);
        }
    }

    public function testARideIsChangedByItsDriver(): void
    {
        $ride = $this->world->ride('ada');
        $form = Pages::crawl($this->pages->get($this->path($ride).'/edit'));
        self::assertSame(['Change your ride: Spring Days', '2027-04-10T06:30', 'Save the changes'], [$form->filter('h1')->text(), $form->filter('#departs_at')->attr('value'), $form->filter('button')->text()]);
        self::assertCount(0, $form->filter('input[type=radio], #return_departs_at'));

        self::assertRedirect($this->path($ride).'?saved=edit', $this->pages->post($this->path($ride).'/edit', ['area' => 'Laval'] + self::OFFER));
        self::assertSame('Laval', $this->world->repository->ride($ride->id)?->area()->label());
        self::assertStatus('Your ride is changed.', $this->pages->get($this->path($ride), ['saved' => 'edit']));

        $refused = $this->pages->post($this->path($ride).'/edit', ['seats' => '8'] + self::OFFER);
        self::assertAlert('Choose from 1 to 7 seats.', $refused);
        self::assertSame('8', Pages::crawl($refused)->filter('#seats')->attr('value'));
        self::assertAlert('The form expired. Send it again.', $this->pages->post($this->path($ride).'/edit', ['_token' => ''] + self::OFFER));
    }

    public function testNobodyElseChangesARide(): void
    {
        $ride = $this->world->ride('ada');
        $elsewhere = $this->world->ride('ada', event: 'autumn');

        $this->assertMissing($this->path($ride).'/edit', 'bob');
        $this->assertMissing($this->path($ride).'/edit', 'bob', self::OFFER);
        $this->assertMissing($this->path($elsewhere).'/edit');
        $this->assertMissing('/spring/rides/'.self::NOBODY.'/edit');

        $this->pages->tokens->meanwhile = fn () => $this->world->rides->cancel($ride->id, 'ada');
        $this->assertMissing($this->path($ride).'/edit', fields: self::OFFER);
    }

    public function testAPassengerAsksAndTakesTheirRequestBack(): void
    {
        [$there, $back] = $this->world->bothWays();
        $page = Pages::crawl($this->pages->get($this->path($there)));
        self::assertStringNotContainsString('library', $page->text());
        self::assertStringContainsString('The meeting point is shown once you are accepted.', $page->text());
        self::assertSame(['/spring/rides/'.$back->id, '/write/driver'], [$page->selectLink('See the ride back with the same driver')->attr('href'), $page->selectLink('Write to the driver')->attr('href')]);
        self::assertSame(['3', '1'], $page->filter('#seats')->extract(['max', 'value'])[0]);

        self::assertRedirect($this->path($there).'?saved=ask', $this->pages->post($this->path($there), ['action' => 'ask', 'seats' => '2', 'both_ways' => '1']));
        $requests = $this->world->repository->requestsOf('ada');
        self::assertSame([2, 2], [\count($requests), $requests[0]->seats()]);

        $asked = $this->pages->get($this->path($there), ['saved' => 'ask']);
        self::assertStatus('Your request is sent to the driver.', $asked);
        self::assertCount(0, Pages::crawl($asked)->filter('#seats'));
        $form = Pages::crawl($asked)->selectButton('Withdraw my request')->form();
        self::assertRedirect('/spring/mine?saved=withdraw', $this->pages->post($this->path($there), self::values($form)));
        self::assertCount(1, $this->world->repository->requestsOf('ada'));

        self::assertRedirect($this->path($there).'?saved=ask', $this->pages->post($this->path($there), ['action' => 'ask', 'seats' => '1']));
        self::assertCount(2, $this->world->repository->requestsOf('ada'));
    }

    public function testARequestRefusedKeepsTheSeatsTyped(): void
    {
        $ride = $this->world->ride();
        $refused = $this->pages->post($this->path($ride), ['action' => 'ask', 'seats' => '4']);

        self::assertAlert('This ride no longer has enough seats.', $refused);
        $page = Pages::crawl($refused);
        self::assertSame(['4', 'ask-help refusal'], [$page->filter('#seats')->attr('value'), $page->filter('form')->attr('aria-describedby')]);
        self::assertAlert('The form expired. Send it again.', $this->pages->post($this->path($ride), ['action' => 'ask', 'seats' => '1', '_token' => 'x']));
        self::assertSame([2, 1, 0, 0], $this->world->rows());
    }

    public function testTheDriverAnswers(): void
    {
        $ride = $this->world->ride();
        $request = $this->world->ask($ride, 'ada', 2);
        $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'bob', new Area('Verdun'));
        $path = $this->path($ride);
        $press = function (string $button) use ($path): Response {
            $form = Pages::crawl($this->pages->get($path, member: 'driver'))->selectButton($button)->form();

            return $this->pages->post($path, self::values($form), 'driver');
        };
        $status = fn (): RequestStatus => $this->world->stored($request)->status();
        $page = Pages::crawl($this->pages->get($path, member: 'driver'));
        self::assertSame('Name of ada', $page->filter('article h3')->text());
        self::assertSame('/write/ada', $page->selectLink('Write to Name of ada')->attr('href'));
        self::assertStringContainsString('One person waits for a ride to the event.', $page->text());
        self::assertStringNotContainsString('Verdun', $page->text());
        self::assertStringContainsString('In front of the library', $page->text());

        self::assertRedirect($path.'?saved=accept', $press('Accept'));
        self::assertSame(RequestStatus::Accepted, $status());
        self::assertStatus('The passenger has their seats.', $this->pages->get($path, ['saved' => 'accept'], 'driver'));
        self::assertStringContainsString('In front of the library', Pages::crawl($this->pages->get($path))->text());
        self::assertStringContainsString('2 seats are taken.', Pages::crawl($this->pages->get($path, member: 'eve'))->text());

        self::assertRedirect($path.'?saved=decline', $press('Take the seats back'));
        self::assertSame(RequestStatus::Declined, $status());
        self::assertStatus('Your answer is recorded.', $this->pages->get($path, ['saved' => 'decline'], 'driver'));
        self::assertCount(0, Pages::crawl($this->pages->get($path))->filter('form'), 'a refusal ends it for the passenger');

        self::assertRedirect($path.'?saved=reconsider', $press('Undo my refusal'));
        self::assertSame(RequestStatus::Pending, $status());
        self::assertStatus('Your refusal is undone: this request awaits your answer.', $this->pages->get($path, ['saved' => 'reconsider'], 'driver'));
        self::assertRedirect($path.'?saved=decline', $press('Decline'));
    }

    public function testARideThatLeftOnlyLetsItsDriverTakeSeatsBack(): void
    {
        $ride = $this->world->ride();
        $this->world->accepted($ride, 'ada');
        $this->world->seats->decline($this->world->ask($ride, 'bob')->id, 'driver');
        $this->world->ask($ride, 'eve');
        $this->world->travel('2027-04-10 07:00');

        $page = Pages::crawl($this->pages->get($this->path($ride), member: 'driver'));

        self::assertSame(['decline', 'decline', 'cancel'], $page->filter('button')->extract(['value']));
        self::assertCount(0, $page->filter('a[href$="/edit"]'));
        self::assertStringNotContainsString('waits', $page->text());
        self::assertCount(0, Pages::crawl($this->pages->get($this->path($ride)))->filter('#ask'));
    }

    public function testARideIsCancelled(): void
    {
        $ride = $this->world->ride();
        $form = Pages::crawl($this->pages->get($this->path($ride), member: 'driver'))->selectButton('Yes, cancel this ride')->form();

        self::assertRedirect('/spring/mine?saved=cancel', $this->pages->post($this->path($ride), self::values($form), 'driver'));
        self::assertSame([2, 0, 0, 0], $this->world->rows());
    }

    public function testAProposalIsConfirmedOrTurnedDown(): void
    {
        $ride = $this->world->ride();
        $waiting = $this->world->waiting->join(World::EVENT, Direction::ToEvent, 'ada', new Area('Verdun'), 2);
        $this->world->waiting->propose(World::EVENT, $waiting->id, $ride->id);

        $page = Pages::crawl($this->pages->get($this->path($ride)));
        self::assertSame('The team of the event proposes this ride to you', $page->filter('#ask')->text());
        self::assertSame('2', $page->filter('input#seats')->attr('value'));
        self::assertCount(1, $page->selectButton('Turn this proposal down'));
        self::assertStringContainsString('Nobody asked for a seat yet.', Pages::crawl($this->pages->get($this->path($ride), member: 'driver'))->text());
    }

    public function testARequestIsReachedThroughItsOwnRideOnly(): void
    {
        $ride = $this->world->ride();
        $other = $this->world->ride();
        $elsewhere = $this->world->ride(event: 'autumn');
        $request = $this->world->ask($ride, 'ada');
        $far = $this->world->ask($elsewhere, 'ada');

        foreach (['accept', 'decline', 'reconsider'] as $action) {
            $this->assertMissing($this->path($other), 'driver', ['action' => $action, 'request' => $request->id]);
            $this->assertMissing($this->path($ride), 'driver', ['action' => $action, 'request' => $far->id]);
            $this->assertMissing($this->path($ride), 'driver', ['action' => $action]);
            $this->assertMissing($this->path($ride), 'bob', ['action' => $action, 'request' => $request->id]);
        }

        $this->assertMissing($this->path($other), 'ada', ['action' => 'withdraw', 'request' => $request->id]);
        $this->assertMissing($this->path($ride), 'bob', ['action' => 'withdraw', 'request' => $request->id]);
        $this->assertMissing($this->path($ride), 'bob', ['action' => 'cancel']);
        $this->assertMissing($this->path($elsewhere), 'driver', ['action' => 'cancel']);
        $this->assertMissing($this->path($elsewhere), 'bob', ['action' => 'ask', 'seats' => '1']);
        $this->assertMissing($this->path($elsewhere));
        $this->assertMissing('/spring/rides/'.self::NOBODY, fields: ['action' => 'ask', 'seats' => '1']);
        self::assertSame([2, 3, 2, 0], $this->world->rows());
        self::assertSame(RequestStatus::Pending, $this->world->stored($request)->status());
    }

    public function testAnotherActionIsABadRequest(): void
    {
        $ride = $this->world->ride();

        $this->expectException(BadRequestHttpException::class);
        $this->pages->post($this->path($ride), ['action' => 'dance']);
    }

    public function testWhatAMemberWroteIsEscaped(): void
    {
        $hostile = '<script>alert(1)</script>"\'';
        $this->world->events->save(World::EVENT, $hostile, $hostile, 'America/Toronto', World::at('2027-04-10 09:00'), World::at('2027-04-11 18:00'));
        $ride = $this->world->ride('ada', World::offer(area: $hostile, meetingPoint: $hostile."\nsecond line"));
        $this->world->ask($ride, $hostile);
        $this->world->waiting->join(World::EVENT, Direction::FromEvent, 'ada', new Area($hostile));

        foreach (['/spring', '/spring/mine', '/spring/rides/new', '/spring/waiting', $this->path($ride), $this->path($ride).'/edit'] as $path) {
            $html = (string) $this->pages->get($path, ['near' => $hostile, 'saved' => $hostile])->getContent();
            self::assertStringNotContainsString('<script', $html);
            self::assertStringContainsString('&lt;script&gt;', $html);
        }

        self::assertCount(1, Pages::crawl($this->pages->get($this->path($ride)))->filter('#meeting ~ p br'));
        self::assertStringNotContainsString('<script', (string) $this->pages->post('/spring/rides/new', ['area' => $hostile, 'meeting_point' => '</textarea><script>', 'contribution' => $hostile] + self::OFFER)->getContent());
        self::assertStringNotContainsString('<script', (string) $this->pages->get('/spring/team', member: 'organiser')->getContent());
    }

    /**
     * @return list<string>
     */
    private function templates(): array
    {
        $templates = glob(\dirname(__DIR__, 3).'/templates/*.twig');
        self::assertIsArray($templates);
        self::assertNotSame([], $templates);

        return $templates;
    }

    public function testNoTemplateSkipsTheEscaping(): void
    {
        foreach ($this->templates() as $template) {
            self::assertDoesNotMatchRegularExpression('/\|\s*raw|autoescape|<script|style=|https?:/', (string) file_get_contents($template), $template);
        }
    }

    public function testFreeRidesHaveNoFieldForTheCosts(): void
    {
        $pages = new Pages($this->world, costs: new CostSharing('CAD', '0'));

        self::assertCount(0, Pages::crawl($pages->get('/spring/rides/new'))->filter('#contribution'));
        self::assertPage(303, $pages->post('/spring/rides/new', ['contribution' => ''] + self::OFFER));
        self::assertStringContainsString('Nothing is asked for', Pages::crawl($pages->get('/spring'))->text());
    }

    public function testThePagesInFrench(): void
    {
        $ride = $this->world->ride();
        $this->world->ask($ride, 'ada');

        foreach (['/spring', '/spring/mine', '/spring/rides/new', '/spring/waiting', $this->path($ride)] as $path) {
            foreach (['ada', 'driver'] as $member) {
                $page = Pages::crawl($this->pages->get($path, member: $member, locale: 'fr'));
                self::assertDoesNotMatchRegularExpression('/\b(ride|form|requests|mine|ask|status|nav|waiting)\.[a-z_]+/', $page->text());
                self::assertSame('Covoiturage', $page->filter('nav')->attr('aria-label'));
            }
        }
    }

    public function testEveryFieldHasItsLabelAndEveryReferenceItsTarget(): void
    {
        $ride = $this->world->ride();
        $this->world->ask($ride, 'bob');
        $this->world->ask($this->world->ride('ada'), 'eve');
        $this->world->ask($this->world->ride('other'), 'ada');
        $this->world->waiting->join(World::EVENT, Direction::FromEvent, 'ada', new Area('Verdun'));

        foreach ([['/spring', 'ada'], ['/spring/mine', 'ada'], ['/spring/rides/new', 'ada'], ['/spring/waiting', 'ada'], [$this->path($ride), 'ada'], [$this->path($ride), 'driver'], ['/spring/team', 'organiser']] as [$path, $member]) {
            $page = Pages::crawl($this->pages->get($path, member: $member));
            $ids = $page->filter('[id]')->each(static fn (Crawler $element): string => (string) $element->attr('id'));
            self::assertSame(array_values(array_unique($ids)), $ids, $path);
            self::assertCount(1, $page->filter('h1'));
            $page->filter('input:not([type=hidden]), select, textarea')->each(static fn (Crawler $field) => self::assertCount(1, $page->filter('label[for="'.$field->attr('id').'"]'), $path));

            foreach (['aria-describedby', 'aria-labelledby'] as $attribute) {
                foreach ($page->filter('['.$attribute.']')->each(static fn (Crawler $element): string => (string) $element->attr($attribute)) as $references) {
                    self::assertSame([], array_diff(explode(' ', $references), $ids), $path);
                }
            }
        }
    }
}
