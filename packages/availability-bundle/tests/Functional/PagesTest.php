<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Functional;

use DOMElement;
use Phil\Availability\AbsenceReason;
use Phil\AvailabilityBundle\Application\AbsenceDraft;
use Phil\AvailabilityBundle\Application\Absences;
use Phil\AvailabilityBundle\Application\HolidayFeeds;
use Phil\AvailabilityBundle\Application\SpecialDates;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;
use Phil\AvailabilityBundle\Domain\Repository\ProfileRepository;
use Phil\AvailabilityBundle\Infrastructure\Form\AbsenceInput;
use Phil\AvailabilityBundle\Infrastructure\Form\AbsenceType;
use Phil\AvailabilityBundle\Infrastructure\Form\DayHoursText;
use Phil\AvailabilityBundle\Infrastructure\Form\FormErrors;
use Phil\AvailabilityBundle\Infrastructure\Form\ProfileInput;
use Phil\AvailabilityBundle\Infrastructure\Form\ProfileType;
use Phil\AvailabilityBundle\Infrastructure\Form\SpecialDatesInput;
use Phil\AvailabilityBundle\Infrastructure\Form\SpecialDatesType;
use Phil\AvailabilityBundle\Infrastructure\Http\AbsenceController;
use Phil\AvailabilityBundle\Infrastructure\Http\DatesController;
use Phil\AvailabilityBundle\Infrastructure\Http\HolidaysController;
use Phil\AvailabilityBundle\Infrastructure\Http\Pages;
use Phil\AvailabilityBundle\Infrastructure\Http\ResourceController;
use Phil\AvailabilityBundle\Infrastructure\Security\AvailabilityVoter;
use Phil\AvailabilityBundle\Infrastructure\Twig\AvailabilityExtension;
use Phil\AvailabilityBundle\Tests\Functional\App\NoFeed;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The pages: who opens them, what they tell to whom, and each form from its page to the tables.
 */
#[CoversClass(Pages::class)]
#[CoversClass(AbsenceController::class)]
#[CoversClass(DatesController::class)]
#[CoversClass(ResourceController::class)]
#[CoversClass(HolidaysController::class)]
#[CoversClass(AvailabilityVoter::class)]
#[CoversClass(AbsenceInput::class)]
#[CoversClass(AbsenceType::class)]
#[CoversClass(DayHoursText::class)]
#[CoversClass(FormErrors::class)]
#[CoversClass(ProfileInput::class)]
#[CoversClass(ProfileType::class)]
#[CoversClass(SpecialDatesInput::class)]
#[CoversClass(SpecialDatesType::class)]
#[CoversClass(AvailabilityExtension::class)]
#[CoversClass(Absences::class)]
final class PagesTest extends AvailabilityTestCase
{
    private const string FORM = 'phil_availability_absence';

    public function testWhoOpensEachPage(): void
    {
        $id = $this->sickness();
        $own = ['', '/'.$id, '/'.$id.'/edit', '/'.$id.'/delete', '/new', '/resources/'.$this->ana->id.'/dates'];
        $managed = ['/holidays', '/resources/'.$this->ana->id];

        foreach (['' => [401, 401], 'nobody' => [403, 403], 'ana' => [200, 403], 'boss' => [200, 200]] as $user => [$forOwn, $forManaged]) {
            foreach ([$forOwn => $own, $forManaged + 1000 => $managed] as $status => $pages) {
                foreach ($pages as $page) {
                    $this->open($user, $page);
                    self::assertSame($status % 1000, $this->client->getResponse()->getStatusCode(), $user.' '.$page);
                }
            }
        }

        // Someone else's absence is not there, rather than refused.
        foreach (['/'.$id, '/'.$id.'/edit', '/'.$id.'/delete', '/resources/'.$this->ana->id.'/dates'] as $page) {
            $this->open('bob', $page);
            self::assertResponseStatusCodeSame(404, $page);
        }

        self::assertStringNotContainsString('Ana', $this->open('bob', '')->filter('main')->text());
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    public function testTheReasonIsHiddenFromAManagerUntilItIsShown(): void
    {
        $id = $this->sickness();

        foreach (['', '/'.$id, '/'.$id.'/edit'] as $page) {
            self::assertStringNotContainsString('Sickness', $this->open('boss', $page)->html(), $page);
        }

        self::assertStringContainsString('Sickness', $this->open('ana', '/'.$id)->filter('dl')->text());
        // What visitors read holds neither the reason nor the private note.
        $visitors = $this->open('ana', '/'.$id)->filter('section')->first()->text();
        self::assertStringContainsString('Back <soon>', $visitors);
        self::assertStringNotContainsString('Sickness', $visitors);
        self::assertStringNotContainsString('Surgery', $visitors);

        // The manager changes the days: the reason stays.
        $form = $this->open('boss', '/'.$id.'/edit')->filter('form')->form();
        self::assertFalse($form->has(self::FORM.'[reason]'));
        $this->client->submit($form, [self::FORM.'[lastDay]' => '2027-03-13']);
        self::assertResponseRedirects();
        $this->forget();
        $absence = $this->service(AbsenceRepository::class)->of([$this->ana->id])[0];
        self::assertSame([AbsenceReason::Sickness, false], [$absence->reason(), $absence->showsReason()]);
        self::assertSame('2027-03-14 00:00', $absence->interval()->end->format('Y-m-d H:i'));
    }

    public function testAnAbsenceFromTheFormToItsPage(): void
    {
        $crawler = $this->open('ana', '/new');
        self::assertCount(1, $crawler->filter('#phil_availability_absence_resource option[value="'.$this->ana->id.'"]'));
        self::assertCount(0, $crawler->filter('#phil_availability_absence_resource option[value="'.$this->bob->id.'"]'));

        $crawler = $this->submit($crawler, ['firstDay' => '2027-03-12', 'lastDay' => '2027-03-08', 'publicNote' => 'Typed']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('#phil_availability_absence_lastDay', $crawler->filter('[data-slot="error-summary"] a')->attr('href'));
        self::assertSame('Typed', $crawler->filter('#phil_availability_absence_publicNote')->text());

        $crawler = $this->submit($crawler, ['firstDay' => '2027-03-08', 'forwardTo' => $this->ana->id]);
        self::assertResponseStatusCodeSame(422);

        $this->submit($crawler, ['firstDay' => '2027-03-08', 'lastDay' => '2027-03-12', 'forwardTo' => $this->bob->id]);
        self::assertResponseRedirects();
        $page = $this->client->followRedirect();
        self::assertCount(1, $page->filter('[role="status"]'));
        self::assertStringContainsString('You can ask Bob instead.', $page->filter('main')->text());
    }

    /**
     * The choices of a form are only a help: the resource sent by hand is checked too.
     */
    public function testAResourceSentByHand(): void
    {
        $form = $this->open('ana', '/new')->filter('form')->form();
        $values = $form->getPhpValues();
        self::assertIsArray($values[self::FORM]);
        $values[self::FORM] = [...$values[self::FORM], 'resource' => $this->bob->id, 'firstDay' => '2027-03-08', 'lastDay' => '2027-03-12'];
        $this->client->request('POST', '/absences/new', $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->service(AbsenceRepository::class)->of([$this->bob->id]));
    }

    public function testARemovalIsConfirmedAndNeedsItsToken(): void
    {
        $id = $this->sickness();
        $crawler = $this->open('ana', '/'.$id.'/delete');
        self::assertStringContainsString('Ana', $crawler->filter('form button')->text());
        self::assertCount(1, $this->service(AbsenceRepository::class)->of([$this->ana->id]));

        $this->client->request('POST', '/absences/'.$id.'/delete', ['_token' => 'wrong']);
        self::assertResponseStatusCodeSame(403);

        $this->client->submit($crawler->filter('form')->form());
        self::assertResponseRedirects('/absences/?saved=removed');
        self::assertSame([], $this->service(AbsenceRepository::class)->of([$this->ana->id]));
    }

    public function testTheSpecialDates(): void
    {
        $page = '/resources/'.$this->ana->id.'/dates';
        $crawler = $this->open('ana', $page);

        foreach ([['hours' => ''], ['hours' => '9 to noon-ish'], ['hours' => '09:00-10:00', 'closed' => '1']] as $wrong) {
            $crawler = $this->submit($crawler, ['firstDay' => '2027-12-24', ...$wrong], 'phil_availability_dates');
            self::assertResponseStatusCodeSame(422);
            self::assertSame('#phil_availability_dates_hours', $crawler->filter('[data-slot="error-summary"] a')->attr('href'));
            $crawler = $this->open('ana', $page);
        }

        $this->submit($crawler, ['firstDay' => '2027-12-24', 'hours' => '09:00-12:00, 20:00-02:00'], 'phil_availability_dates');
        self::assertResponseRedirects();
        self::assertSame([[540, 720], [1200, 1560]], $this->service(DateRepository::class)->exceptions($this->ana->id, '2027-12-24', '2027-12-24')[0]->hours);
        self::assertStringContainsString('09:00-12:00, 20:00-02:00', $this->client->followRedirect()->filter('table')->text());
    }

    public function testTheSettingsOfAResource(): void
    {
        $crawler = $this->open('boss', '/resources/'.$this->bob->id);
        $crawler = $this->submit($crawler, ['person' => 'bob smith'], 'phil_availability_resource');
        self::assertResponseStatusCodeSame(422);

        $this->submit($crawler, ['person' => 'robert', 'worked' => "Fête nationale\r\n\r\nNoël"], 'phil_availability_resource');
        self::assertResponseRedirects();
        $this->forget();
        $profile = $this->service(ProfileRepository::class)->get($this->bob->id);
        self::assertSame(['robert', ['quebec'], ['Fête nationale', 'Noël']], [$profile?->person(), $profile?->calendars(), $profile?->worked()]);
    }

    public function testTheHolidaysNeverShowTheAddress(): void
    {
        $crawler = $this->open('boss', '/holidays');
        self::assertStringContainsString('never read', $crawler->filter('main')->text());
        self::assertStringNotContainsString('private-secret', $crawler->html());

        $this->client->submit($crawler->filter('form')->form());
        self::assertResponseRedirects('/absences/holidays?saved=refreshed');
        self::assertStringContainsString('Fête nationale', $this->client->followRedirect()->filter('main')->text());
        self::assertFalse($this->service(HolidayFeeds::class)->refresh('quebec'));
    }

    /**
     * A manager who may not read a reason cannot learn it by giving the absence to their own resource.
     */
    public function testAHiddenReasonDoesNotFollowTheAbsenceToAnotherResource(): void
    {
        $id = $this->sickness();
        $boss = $this->resource('Boss', 'boss');
        $this->submit($this->open('boss', '/'.$id.'/edit'), ['resource' => $boss->id]);

        self::assertResponseRedirects('/absences/'.$id.'?saved=changed');
        $this->forget();
        $moved = $this->service(AbsenceRepository::class)->of([$boss->id])[0];
        self::assertSame([AbsenceReason::Unspecified, false], [$moved->reason(), $moved->showsReason()]);
        self::assertStringNotContainsString('Sickness', $this->open('boss', '/'.$id)->html());
    }

    public function testAnAbsenceChangedMeanwhileIsNotOverwritten(): void
    {
        $id = $this->sickness();
        $crawler = $this->open('ana', '/'.$id.'/edit');
        $this->submit($crawler, ['publicNote' => 'First']);
        self::assertResponseRedirects('/absences/'.$id.'?saved=changed');

        $this->submit($crawler, ['publicNote' => 'Second']);
        self::assertResponseRedirects('/absences/'.$id.'?saved=conflict');
        $page = $this->client->followRedirect()->filter('main')->text();
        self::assertStringContainsString('Your changes were not saved', $page);
        self::assertStringContainsString('First', $page);
    }

    public function testATimeThatEndsTheAbsenceBeforeItStarts(): void
    {
        $crawler = $this->submit($this->open('ana', '/new'), ['firstDay' => '2027-03-08', 'startTime' => '15:00', 'lastDay' => '2027-03-08', 'endTime' => '14:00']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('#phil_availability_absence_endTime', $crawler->filter('[data-slot="error-summary"] a')->attr('href'));

        $this->submit($crawler, ['firstDay' => '2027-03-08', 'startTime' => '13:00', 'lastDay' => '2027-03-08', 'endTime' => '14:00', 'reason' => 'training', 'showsReason' => '1']);
        self::assertResponseRedirects();
        $page = $this->client->followRedirect()->filter('main')->text();
        self::assertStringContainsString('from 2027-03-08 13:00 to 2027-03-08 14:00', $page);
        self::assertStringContainsString('(Training)', $page);
    }

    public function testAReplacementThatIsClosedIsChosenAnew(): void
    {
        $id = $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-12'), forwardTo: $this->bob->id))->id->toString();
        $this->bob->activate(false);
        $this->service(ResourceRepository::class)->save($this->bob);

        $crawler = $this->open('ana', '/'.$id.'/edit');
        self::assertCount(0, $crawler->filter('#phil_availability_absence_forwardTo option[value="'.$this->bob->id.'"]'));
        $this->submit($crawler, []);
        self::assertResponseRedirects('/absences/'.$id.'?saved=changed');
        $this->forget();
        self::assertNull($this->service(AbsenceRepository::class)->of([$this->ana->id])[0]->forwardTo());
    }

    public function testThePageOfAnAbsenceNamesTheReservationsToMove(): void
    {
        $booking = $this->reservations()->book($this->ana->id, $this->at('2027-03-10 10:00'), $this->at('2027-03-10 11:00'));
        $id = $this->sickness();
        $this->absences()->record(new AbsenceDraft($this->bob->id, $this->days('2027-03-08', '2027-03-12'), forwardTo: $this->ana->id));

        $page = $this->open('ana', '/'.$id)->filter('main')->text();
        self::assertStringContainsString($booking->id, $page);
        self::assertStringContainsString('from 2027-03-10 10:00 to 2027-03-10 11:00', $page);
        $list = $this->open('boss', '')->filter('table')->text();
        self::assertStringContainsString('1 reservation', $list);
        self::assertStringContainsString('None', $list);
        self::assertStringContainsString('from 2027-03-08 to 2027-03-12 inclusive', $list);

        $bob = $this->service(AbsenceRepository::class)->of([$this->bob->id])[0]->id()->toString();
        self::assertStringContainsString('Ana is away too during this time', $this->open('bob', '/'.$bob)->filter('main')->text());
    }

    public function testTheAbsencesByPages(): void
    {
        for ($number = 0; $number < Pages::LINES; ++$number) {
            $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-04-01', '2027-04-02'), publicNote: 'Note '.$number));
        }

        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-05-03', '2027-05-03')));
        $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-02-03', '2027-02-04')));

        $first = $this->open('ana', '');
        self::assertCount(Pages::LINES, $first->filter('tbody tr'));
        self::assertStringContainsString('51 absences', $first->filter('caption')->text());
        self::assertStringContainsString('Page 1 of 2', $first->filter('main')->text());

        foreach (['2', '99', '9999999'] as $page) {
            $last = $this->open('ana', '/?page='.$page);
            self::assertCount(1, $last->filter('tbody tr'), $page);
            self::assertStringContainsString('on 2027-05-03', $last->filter('tbody')->text());
        }

        foreach (['0', '-1', 'two', '99999999'] as $page) {
            self::assertCount(Pages::LINES, $this->open('ana', '/?page='.$page)->filter('tbody tr'), $page);
        }

        $past = $this->open('ana', '/?show=past');
        self::assertCount(1, $past->filter('tbody tr'));
        self::assertStringContainsString('from 2027-02-03 to 2027-02-04 inclusive', $past->filter('tbody')->text());
        self::assertCount(0, $this->open('bob', '')->filter('table'));
    }

    public function testAnIdentifierThatIsNotOne(): void
    {
        foreach (['01890a5d-ac96-774b-bcce-b302099a8057', 'not-one'] as $id) {
            foreach (['', '/edit', '/delete'] as $page) {
                $this->open('boss', '/'.$id.$page);
                self::assertResponseStatusCodeSame(404, $id.$page);
            }
        }

        foreach (['/resources/unknown', '/resources/unknown/dates'] as $page) {
            $this->open('boss', $page);
            self::assertResponseStatusCodeSame(404, $page);
        }
    }

    public function testASpecialDateIsRemoved(): void
    {
        $this->service(SpecialDates::class)->set($this->ana->id, '2027-12-24', '2027-12-25', []);
        $page = '/resources/'.$this->ana->id.'/dates';
        $crawler = $this->open('ana', $page);
        self::assertStringContainsString('2 special dates from today', $crawler->filter('caption')->text());

        foreach (['2027-12-24' => 403, '2027-13-24' => 404] as $day => $status) {
            $this->client->request('POST', '/absences'.$page.'/'.$day.'/delete', 403 === $status ? [] : ['_token' => $crawler->filter('td form input[name="_token"]')->attr('value')]);
            self::assertResponseStatusCodeSame($status, $day);
        }

        $this->client->submit($this->open('ana', $page)->filter('td form')->form());
        self::assertResponseRedirects('/absences'.$page.'?saved=date_removed');
        self::assertCount(1, $this->client->followRedirect()->filter('tbody tr'));
    }

    public function testTheDaysOfASpecialDate(): void
    {
        $page = '/resources/'.$this->ana->id.'/dates';

        foreach ([['2027-12-24', '2027-12-23'], ['2027-01-01', '2028-01-02']] as [$first, $last]) {
            $crawler = $this->submit($this->open('ana', $page), ['firstDay' => $first, 'lastDay' => $last, 'closed' => '1'], 'phil_availability_dates');
            self::assertResponseStatusCodeSame(422);
            self::assertSame('#phil_availability_dates_lastDay', $crawler->filter('[data-slot="error-summary"] a')->attr('href'));
        }

        $this->submit($this->open('ana', $page), ['firstDay' => '2028-01-01', 'lastDay' => '2028-12-31', 'closed' => '1'], 'phil_availability_dates');
        self::assertResponseRedirects('/absences'.$page.'?saved=dates');
        self::assertCount(366, $this->service(DateRepository::class)->between($this->ana->id, '2028-01-01', '2028-12-31'));
    }

    public function testTheCalendarOfHolidaysReadByHand(): void
    {
        $token = $this->open('boss', '/holidays')->filter('form input[name="_token"]')->attr('value');
        $read = function (string $feed, array $values): void {
            $this->client->request('POST', '/absences/holidays/'.$feed.'/refresh', $values);
        };

        $read('quebec', []);
        self::assertResponseStatusCodeSame(403);
        $read('unknown', ['_token' => $token]);
        self::assertResponseStatusCodeSame(404);

        $this->service(NoFeed::class)->fails = true;
        $read('quebec', ['_token' => $token]);
        self::assertStringContainsString('did not answer', $this->client->followRedirect()->filter('main')->text());

        $this->service(NoFeed::class)->fails = false;
        $read('quebec', ['_token' => $token]);
        $read('quebec', ['_token' => $token]);
        self::assertResponseRedirects('/absences/holidays?saved=too_soon');

        $this->open('ana', '/holidays');
        $read('quebec', ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testThePagesInFrench(): void
    {
        $this->client->setServerParameter('HTTP_ACCEPT_LANGUAGE', 'fr');
        $this->client->request('GET', '/absences/new', server: ['PHP_AUTH_USER' => 'ana', 'PHP_AUTH_PW' => 'unused', 'HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('label[for="phil_availability_absence_publicNote"]', 'Note pour les visiteurs');
    }

    /**
     * Each field, with its label, whether it must be filled, its longest text and what explains it.
     */
    public function testTheFieldsOfTheForms(): void
    {
        self::assertSame([
            'resource' => ['Who or what is away', true, null, true],
            'firstDay' => ['First day', true, null, false],
            'startTime' => ['Start time', false, null, true],
            'lastDay' => ['Last day', true, null, true],
            'endTime' => ['End time', false, null, true],
            'reason' => ['Reason', false, null, true],
            'showsReason' => ['Show the reason', false, null, true],
            'publicNote' => ['Note for visitors', false, '500', true],
            'privateNote' => ['Private note', false, '1000', true],
            'forwardTo' => ['Replacement', false, null, true],
        ], $this->fields($this->open('boss', '/new'), self::FORM));
        self::assertSame([
            'firstDay' => ['First day', true, null, false],
            'lastDay' => ['Last day', false, null, true],
            'closed' => ['Closed all day', false, null, false],
            'hours' => ['Hours', false, '200', true],
        ], $this->fields($this->open('boss', '/resources/'.$this->ana->id.'/dates'), 'phil_availability_dates'));
        self::assertSame([
            'person' => ['Person', false, '255', true],
            'worked' => ['Holidays worked', false, null, true],
        ], $this->fields($this->open('boss', '/resources/'.$this->ana->id), 'phil_availability_resource'));
        self::assertSame('Vacation', $this->open('boss', '/new')->filter('option[value="vacation"]')->text());
    }

    public function testATextTooLongAndADayLeftBlank(): void
    {
        foreach ([
            ['/new', self::FORM, ['publicNote' => str_repeat('é', 501)], ['firstDay', 'lastDay', 'publicNote']],
            ['/new', self::FORM, ['firstDay' => '2027-03-08', 'lastDay' => '2027-03-08', 'privateNote' => str_repeat('é', 1001)], ['privateNote']],
            ['/resources/'.$this->ana->id.'/dates', 'phil_availability_dates', ['hours' => str_repeat('0', 201)], ['firstDay', 'hours']],
            ['/resources/'.$this->ana->id, 'phil_availability_resource', ['person' => str_repeat('é', 256), 'worked' => str_repeat('x', 20_001)], ['person', 'worked']],
        ] as [$page, $name, $values, $wrong]) {
            $crawler = $this->submit($this->open('boss', $page), $values + ('/new' === $page ? ['resource' => $this->ana->id] : []), $name);
            self::assertResponseStatusCodeSame(422);
            self::assertSame(array_map(static fn (string $field): string => '#'.$name.'_'.$field, $wrong), $crawler->filter('[data-slot="error-summary"] a')->extract(['href']));
        }
    }

    public function testTheResourceChosenBeforehand(): void
    {
        $chosen = '#phil_availability_absence_resource option[selected]';
        self::assertSame($this->ana->id, $this->open('ana', '/new')->filter($chosen)->attr('value'));
        self::assertSame($this->bob->id, $this->open('boss', '/new?resource='.$this->bob->id)->filter($chosen)->attr('value'));
        self::assertCount(0, $this->open('boss', '/new')->filter($chosen.':not([value=""])'));
        // The resource of someone else is not taken from the address.
        self::assertSame($this->ana->id, $this->open('ana', '/new?resource='.$this->bob->id)->filter($chosen)->attr('value'));
    }

    public function testTheReplacementStaysChosen(): void
    {
        $id = $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-12'), forwardTo: $this->bob->id))->id->toString();

        self::assertSame($this->bob->id, $this->open('ana', '/'.$id.'/edit')->filter('#phil_availability_absence_forwardTo option[selected]')->attr('value'));
    }

    public function testEachThingDoneIsSaidOnItsPageAlone(): void
    {
        $id = $this->sickness();

        foreach ([
            '/' => ['removed' => 'The absence is removed.'],
            '/'.$id => ['recorded' => 'The absence is recorded.', 'changed' => 'The absence is changed.', 'conflict' => 'Your changes were not saved'],
            '/resources/'.$this->ana->id.'/dates' => ['dates' => 'The dates are saved.', 'date_removed' => 'The day has its usual hours again.'],
            '/resources/'.$this->ana->id => ['resource' => 'The settings are saved.'],
            '/holidays' => ['refreshed' => 'The calendar was asked for again.', 'too_soon' => 'less than five minutes ago', 'unreadable' => 'This calendar cannot be read'],
        ] as $page => $messages) {
            foreach ($messages as $saved => $message) {
                self::assertStringContainsString($message, $this->open('boss', $page.'?saved='.$saved)->filter('main')->text(), $page);
            }

            self::assertCount(0, $this->open('boss', $page.'?saved=anything')->filter('[role="status"]'), $page);
        }
    }

    public function testTheSpecialDatesByPages(): void
    {
        $this->service(SpecialDates::class)->set($this->ana->id, '2027-04-01', '2027-05-21', []);
        $page = '/resources/'.$this->ana->id.'/dates';

        self::assertCount(Pages::LINES, $this->open('ana', $page)->filter('tbody tr'));
        self::assertCount(1, $this->open('ana', $page.'?page=2')->filter('tbody tr'));
    }

    public function testTheCalendarsOfAResourceKeepWhatIsStillConfigured(): void
    {
        $profiles = $this->service(ProfileRepository::class);
        $profile = $profiles->get($this->ana->id);
        self::assertNotNull($profile);
        $box = 'input[type="checkbox"][checked]';

        foreach ([['removed', 'quebec'], ['removed']] as $followed) {
            $profile->follow($followed);
            $profiles->save($profile);
            self::assertSame(array_values(array_diff($followed, ['removed'])), $this->open('boss', '/resources/'.$this->ana->id)->filter($box)->extract(['value']));
        }
    }

    public function testNoPageIsKeptNorIndexed(): void
    {
        $this->open('ana', '');
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex');
        self::assertStringNotContainsString('Page 1 of', $this->open('ana', '')->filter('main')->text());
    }

    public function testTooManyHolidaysWorked(): void
    {
        $crawler = $this->submit($this->open('boss', '/resources/'.$this->bob->id), ['worked' => implode("\n", range(1, 201))], 'phil_availability_resource');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('more than 200 holidays', $crawler->filter('[data-slot="error-summary"]')->text());
    }

    private function sickness(): string
    {
        return $this->absences()->record(new AbsenceDraft($this->ana->id, $this->days('2027-03-08', '2027-03-12'), AbsenceReason::Sickness, false, 'Back <soon>', 'Surgery'))->id->toString();
    }

    /**
     * @return array<string, array{string, bool, ?string, bool}> the label, whether it is required, its longest text and
     *                                                           whether something explains it
     */
    private function fields(Crawler $crawler, string $name): array
    {
        $fields = [];

        foreach ($crawler->filter(\sprintf('form[name="%s"] :is(input, select, textarea):not([type="hidden"])', $name)) as $control) {
            self::assertInstanceOf(DOMElement::class, $control);
            $id = $control->getAttribute('id');

            if (!str_contains($id, '_calendars_')) {
                $fields[substr($id, \strlen($name) + 1)] = [
                    $crawler->filter('label[for="'.$id.'"]')->text(),
                    $control->hasAttribute('required'),
                    $control->hasAttribute('maxlength') ? $control->getAttribute('maxlength') : null,
                    '' !== $control->getAttribute('aria-describedby'),
                ];
            }
        }

        return $fields;
    }

    private function open(string $user, string $page): Crawler
    {
        $this->client->setServerParameters(['HTTP_HOST' => 'localhost', 'HTTP_ORIGIN' => 'http://localhost'] + ('' === $user ? [] : ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => 'unused']));

        return $this->client->request('GET', '/absences'.('' === $page ? '/' : $page));
    }

    /**
     * @param array<string, string> $values
     */
    private function submit(Crawler $crawler, array $values, string $name = self::FORM): Crawler
    {
        $form = $crawler->filter(\sprintf('form[name="%s"]', $name))->form();

        return $this->client->submit($form, array_combine(array_map(static fn (string $field): string => \sprintf('%s[%s]', $name, $field), array_keys($values)), $values));
    }
}
