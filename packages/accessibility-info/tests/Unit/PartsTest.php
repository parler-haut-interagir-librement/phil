<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo\Tests\Unit;

use Closure;
use Phil\AccessibilityInfo\Availability;
use Phil\AccessibilityInfo\Consultation;
use Phil\AccessibilityInfo\Contact;
use Phil\AccessibilityInfo\Disruption;
use Phil\AccessibilityInfo\Entrance;
use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfo\Internal\Text;
use Phil\AccessibilityInfo\Noise;
use Phil\AccessibilityInfo\Offer;
use Phil\AccessibilityInfo\Photo;
use Phil\AccessibilityInfo\Sensory;
use Phil\AccessibilityInfo\ServiceDogs;
use Phil\AccessibilityInfo\Toilet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Entrance::class)]
#[CoversClass(Toilet::class)]
#[CoversClass(Offer::class)]
#[CoversClass(Photo::class)]
#[CoversClass(Sensory::class)]
#[CoversClass(Contact::class)]
#[CoversClass(Consultation::class)]
#[CoversClass(ServiceDogs::class)]
#[CoversClass(Disruption::class)]
#[CoversClass(Feature::class)]
#[CoversClass(Text::class)]
#[CoversClass(InvalidAccessibilityInfo::class)]
final class PartsTest extends TestCase
{
    public function testAnEntranceKeepsItsMeasurements(): void
    {
        $entrance = Entrance::of('side', 'Loading dock', true, 3, 180, 1200, true, true, "Opened on request.\nRing the bell.");

        self::assertSame('side', $entrance->id);
        self::assertSame('Loading dock', $entrance->label);
        self::assertTrue($entrance->main);
        self::assertSame(3, $entrance->steps);
        self::assertSame(180, $entrance->stepHeightMm);
        self::assertSame(1200, $entrance->doorWidthMm);
        self::assertTrue($entrance->ramp);
        self::assertTrue($entrance->automaticDoor);
        self::assertSame("Opened on request.\nRing the bell.", $entrance->description);
        self::assertFalse($entrance->isStepFree());

        $plain = Entrance::of('main', 'Main');
        self::assertFalse($plain->main);
        self::assertSame(0, $plain->steps);
        self::assertNull($plain->stepHeightMm);
        self::assertNull($plain->doorWidthMm);
        self::assertFalse($plain->ramp);
        self::assertFalse($plain->automaticDoor);
        self::assertNull($plain->description);
        self::assertTrue($plain->isStepFree());
    }

    public function testAnEntranceRefusesWhatCannotBeMeasured(): void
    {
        self::assertSame(200, Entrance::of('a', 'A', steps: 200)->steps);
        self::assertSame(1, Entrance::of('a', 'A', steps: 1, stepHeightMm: 1)->stepHeightMm);
        self::assertSame(10_000, Entrance::of('a', 'A', doorWidthMm: 10_000)->doorWidthMm);

        $this->refuse('an entrance has from 0 to 200 steps', static fn (): Entrance => Entrance::of('a', 'A', steps: 201));
        $this->refuse('an entrance has from 0 to 200 steps', static fn (): Entrance => Entrance::of('a', 'A', steps: -1));
        $this->refuse('an entrance without steps has no step height', static fn (): Entrance => Entrance::of('a', 'A', stepHeightMm: 150));
        $this->refuse('the step height is not from 1 to 10000 millimetres', static fn (): Entrance => Entrance::of('a', 'A', steps: 1, stepHeightMm: 0));
        $this->refuse('the door width is not from 1 to 10000 millimetres', static fn (): Entrance => Entrance::of('a', 'A', doorWidthMm: 10_001));
        $this->refuse('the entrance id is not an id of letters, digits, dots, dashes and underscores, 64 at most', static fn (): Entrance => Entrance::of('-a', 'A'));
        $this->refuse('the entrance label is longer than 120 characters', static fn (): Entrance => Entrance::of('a', str_repeat('a', 121)));
        $this->refuse('the entrance description is longer than 2000 characters', static fn (): Entrance => Entrance::of('a', 'A', description: str_repeat('a', 2001)));
        self::assertSame(120, mb_strlen(Entrance::of('a', str_repeat('é', 120), description: str_repeat('a', 2000))->label));
    }

    public function testATextIdIsShortAndSafe(): void
    {
        self::assertSame(str_repeat('a', 64), Text::id(str_repeat('a', 64), 'id'));
        self::assertSame('A0._-', Text::id('A0._-', 'id'));

        foreach ([str_repeat('a', 65), '', '.a', "a\n", 'a b', 'é'] as $id) {
            $this->refuse('the id is not an id of letters, digits, dots, dashes and underscores, 64 at most', static fn (): string => Text::id($id, 'id'));
        }
    }

    public function testALineHasNoLineFeedAndABlockMay(): void
    {
        self::assertSame("a\nb", Text::block("a\nb", 'text', 3));
        $this->refuse('the text is not UTF-8 without control characters', static fn (): string => Text::line("a\nb", 'text', 3));
        $this->refuse('the text is not UTF-8 without control characters', static fn (): string => Text::block("a\rb", 'text', 3));
        $this->refuse('the text is not UTF-8 without control characters', static fn (): string => Text::block("\xC3", 'text', 3));
        $this->refuse('the text has surrounding spaces', static fn (): string => Text::block("a\n", 'text', 3));
        $this->refuse('the text has surrounding spaces', static fn (): string => Text::line('a ', 'text', 3));
        $this->refuse('the text is empty', static fn (): string => Text::line('', 'text', 3));
        $this->refuse('the text is longer than 3 characters', static fn (): string => Text::line('éééé', 'text', 3));
        self::assertSame('ééé', Text::line('ééé', 'text', 3));
    }

    public function testAToiletKeepsWhatItHas(): void
    {
        $toilet = Toilet::of('wc-1', 'Hall A', true, 950, true, true, true);

        self::assertSame('wc-1', $toilet->id);
        self::assertSame('Hall A', $toilet->location);
        self::assertTrue($toilet->wheelchair);
        self::assertSame(950, $toilet->doorWidthMm);
        self::assertTrue($toilet->grabBars);
        self::assertTrue($toilet->adultChangingTable);
        self::assertTrue($toilet->allGender);

        $plain = Toilet::of('wc-2', 'Hall B');
        self::assertFalse($plain->wheelchair);
        self::assertNull($plain->doorWidthMm);
        self::assertFalse($plain->grabBars);
        self::assertFalse($plain->adultChangingTable);
        self::assertFalse($plain->allGender);

        $this->refuse('the toilet id is not an id of letters, digits, dots, dashes and underscores, 64 at most', static fn (): Toilet => Toilet::of('', 'Hall'));
        $this->refuse('the toilet location is longer than 120 characters', static fn (): Toilet => Toilet::of('a', str_repeat('a', 121)));
        $this->refuse('the door width is not from 1 to 10000 millimetres', static fn (): Toilet => Toilet::of('a', 'Hall', doorWidthMm: 0));
        self::assertSame(120, mb_strlen(Toilet::of('a', str_repeat('a', 120))->location));
    }

    public function testAnOfferOnRequestMayAskForNotice(): void
    {
        $offer = Offer::of(Feature::Intervenor, Availability::OnRequest, 'Ask the desk', 90);

        self::assertSame(Feature::Intervenor, $offer->feature);
        self::assertSame(Availability::OnRequest, $offer->availability);
        self::assertSame('Ask the desk', $offer->note);
        self::assertSame(90, $offer->noticeDays);
        self::assertSame(0, Offer::of(Feature::Intervenor, Availability::OnRequest, noticeDays: 0)->noticeDays);
        self::assertNull(Offer::of(Feature::Intervenor, Availability::Provided)->note);
        self::assertNull(Offer::of(Feature::Intervenor, Availability::Provided)->noticeDays);
        self::assertSame(500, mb_strlen((string) Offer::of(Feature::Braille, Availability::Provided, str_repeat('a', 500))->note));

        $this->refuse('a notice is asked only for a support given on request', static fn (): Offer => Offer::of(Feature::Braille, Availability::Provided, noticeDays: 2));
        $this->refuse('the notice is not from 0 to 90 days', static fn (): Offer => Offer::of(Feature::Braille, Availability::OnRequest, noticeDays: 91));
        $this->refuse('the notice is not from 0 to 90 days', static fn (): Offer => Offer::of(Feature::Braille, Availability::OnRequest, noticeDays: -1));
        $this->refuse('the note is longer than 500 characters', static fn (): Offer => Offer::of(Feature::Braille, Availability::Provided, str_repeat('a', 501)));
    }

    public function testEachFeatureHasItsOwnLabel(): void
    {
        $labels = array_map(static fn (Feature $feature): string => $feature->label(), Feature::cases());

        self::assertSame([
            'Step-free route',
            'Accessible parking',
            'Accessible seating',
            'Rest seating',
            'Accessible queue and waiting area',
            'Accessible self-service devices',
            'Wheelchair loan',
            'Mobility device charging',
            'Hearing loop',
            'American Sign Language interpretation',
            'Quebec Sign Language interpretation',
            'Intervenor services',
            'Real-time captioning',
            'Audio description',
            'Large print',
            'Braille',
            'Plain language',
            'Quiet room',
            'Sensory kit',
            'Relaxed session',
            'Service dog relief area',
        ], $labels);
    }

    public function testAPhotoComesWithItsDescription(): void
    {
        $photo = Photo::of('photos/a.jpg', "The door.\nA button on the right.");

        self::assertSame('photos/a.jpg', $photo->reference);
        self::assertSame("The door.\nA button on the right.", $photo->description);
        self::assertSame(255, \strlen(Photo::of(str_repeat('a', 255), str_repeat('a', 1000))->reference));

        $this->refuse('the photo description is empty', static fn (): Photo => Photo::of('photos/a.jpg', ''));
        $this->refuse('the photo reference is longer than 255 characters', static fn (): Photo => Photo::of(str_repeat('a', 256), 'A'));
        $this->refuse('the photo description is longer than 1000 characters', static fn (): Photo => Photo::of('a', str_repeat('a', 1001)));
    }

    public function testTheSensoryNotes(): void
    {
        $sensory = Sensory::of(Noise::Varies, true, 'Loud at noon');

        self::assertSame(Noise::Varies, $sensory->noise);
        self::assertTrue($sensory->flashingLights);
        self::assertSame('Loud at noon', $sensory->description);
        self::assertFalse(Sensory::of(Noise::Quiet)->flashingLights);
        self::assertNull(Sensory::of(Noise::Quiet)->description);
        self::assertSame(2000, mb_strlen((string) Sensory::of(Noise::Quiet, description: str_repeat('a', 2000))->description));

        $this->refuse('the sensory description is longer than 2000 characters', static fn (): Sensory => Sensory::of(Noise::Quiet, description: str_repeat('a', 2001)));
    }

    public function testAContactIsReachable(): void
    {
        $contact = Contact::of('Accessibility desk', 'access@example.org', '514-555-0100');

        self::assertSame('Accessibility desk', $contact->name);
        self::assertSame('access@example.org', $contact->email);
        self::assertSame('514-555-0100', $contact->phone);
        self::assertNull(Contact::of('Desk', phone: '514')->email);
        self::assertNull(Contact::of('Desk', 'a@example.org')->phone);
        self::assertSame(40, \strlen((string) Contact::of(str_repeat('a', 120), phone: str_repeat('1', 40))->phone));

        $this->refuse('a contact has an email address or a phone number', static fn (): Contact => Contact::of('Desk'));
        $this->refuse('the email address is not valid', static fn (): Contact => Contact::of('Desk', 'desk'));
        $this->refuse('the email address is empty', static fn (): Contact => Contact::of('Desk', ''));
        $this->refuse('the email address is longer than 254 characters', static fn (): Contact => Contact::of('Desk', str_repeat('a', 243).'@example.org'));
        $this->refuse('the phone number is longer than 40 characters', static fn (): Contact => Contact::of('Desk', phone: str_repeat('1', 41)));
        $this->refuse('the contact name is longer than 120 characters', static fn (): Contact => Contact::of(str_repeat('a', 121), phone: '1'));
        self::assertSame(254, \strlen((string) Contact::of('Desk', str_repeat('a', 54).'@'.str_repeat('b', 60).'.'.str_repeat('e', 60).'.'.str_repeat('c', 60).'.'.str_repeat('d', 12).'.org')->email));
    }

    public function testAConsultationNamesWhoAndWhen(): void
    {
        $consultation = Consultation::of('Members', Infos::at('2026-05-01T10:00:00-04:00'));

        self::assertSame('Members', $consultation->with);
        self::assertEquals(Infos::at('2026-05-01T10:00:00-04:00'), $consultation->on);
        self::assertSame(200, mb_strlen(Consultation::of(str_repeat('a', 200), Infos::at('now'))->with));
        $this->refuse('the consultation is longer than 200 characters', static fn (): Consultation => Consultation::of(str_repeat('a', 201), Infos::at('now')));
    }

    public function testServiceDogsAreAdmittedOrRestrictedWithAnAlternative(): void
    {
        $admitted = ServiceDogs::admitted();
        self::assertFalse($admitted->isRestricted());
        self::assertNull($admitted->restriction);
        self::assertNull($admitted->alternative);

        $restricted = ServiceDogs::restricted('Kitchen workshop', 'A tasting at the counter');
        self::assertTrue($restricted->isRestricted());
        self::assertSame('Kitchen workshop', $restricted->restriction);
        self::assertSame('A tasting at the counter', $restricted->alternative);
        self::assertSame(1000, mb_strlen((string) ServiceDogs::restricted(str_repeat('a', 1000), str_repeat('a', 1000))->alternative));

        $this->refuse('the alternative is empty', static fn (): ServiceDogs => ServiceDogs::restricted('Kitchen', ''));
        $this->refuse('the restriction is longer than 1000 characters', static fn (): ServiceDogs => ServiceDogs::restricted(str_repeat('a', 1001), 'Tasting'));
    }

    public function testADisruptionGivesItsDurationAlternativesAndContact(): void
    {
        $lift = Infos::lift();

        self::assertSame('lift-2', $lift->id);
        self::assertSame('Elevator to the second floor', $lift->service);
        self::assertEquals(Infos::at('2026-07-11T08:00:00-04:00'), $lift->startsAt);
        self::assertEquals(Infos::at('2026-07-11T17:00:00-04:00'), $lift->estimatedEndAt);
        self::assertSame('Workshops of the second floor move to room 104.', $lift->alternatives);
        self::assertSame('514-555-0100, accessibility desk', $lift->contact);

        self::assertTrue($lift->isCurrentAt(Infos::at('2026-07-10T08:00:00-04:00')));
        self::assertFalse($lift->isUnderWayAt(Infos::at('2026-07-11T07:59:59-04:00')));
        self::assertTrue($lift->isUnderWayAt(Infos::at('2026-07-11T08:00:00-04:00')));
        self::assertTrue($lift->isUnderWayAt(Infos::at('2026-07-11T16:59:59-04:00')));
        self::assertFalse($lift->isUnderWayAt(Infos::at('2026-07-11T17:00:00-04:00')));
        self::assertFalse($lift->isCurrentAt(Infos::at('2026-07-11T17:00:00-04:00')));

        $this->refuse('a disruption ends after it starts', static fn (): Disruption => Disruption::of('a', 'Lift', Infos::at('@60'), Infos::at('@60'), 'Stairs', 'Desk'));
        self::assertEquals(Infos::at('@61'), Disruption::of('a', 'Lift', Infos::at('@60'), Infos::at('@61'), 'Stairs', 'Desk')->estimatedEndAt);
        $this->refuse('the disrupted service is longer than 200 characters', static fn (): Disruption => Disruption::of('a', str_repeat('a', 201), Infos::at('@0'), Infos::at('@60'), 'Stairs', 'Desk'));
        $this->refuse('the alternatives is longer than 1000 characters', static fn (): Disruption => Disruption::of('a', 'Lift', Infos::at('@0'), Infos::at('@60'), str_repeat('a', 1001), 'Desk'));
        $this->refuse('the disruption contact is longer than 1000 characters', static fn (): Disruption => Disruption::of('a', 'Lift', Infos::at('@0'), Infos::at('@60'), 'Stairs', str_repeat('a', 1001)));
        $this->refuse('the disruption id is not an id of letters, digits, dots, dashes and underscores, 64 at most', static fn (): Disruption => Disruption::of('', 'Lift', Infos::at('@0'), Infos::at('@60'), 'Stairs', 'Desk'));
        self::assertSame(1000, mb_strlen(Disruption::of('a', str_repeat('a', 200), Infos::at('@0'), Infos::at('@60'), str_repeat('a', 1000), str_repeat('a', 1000))->contact));
    }

    public function testTheMessageNamesThePlace(): void
    {
        self::assertSame('The accessibility information is invalid: broken.', InvalidAccessibilityInfo::because('broken')->getMessage());
        self::assertSame('The accessibility information is invalid at entrances[0]: broken.', InvalidAccessibilityInfo::at('entrances[0]', 'broken')->getMessage());
        self::assertSame('entrances[0]', InvalidAccessibilityInfo::at('entrances[0]', 'broken')->path);
    }

    /**
     * @param Closure(): mixed $build
     */
    private function refuse(string $reason, Closure $build): void
    {
        try {
            $build();
            self::fail('Accepted where "'.$reason.'" was expected.');
        } catch (InvalidAccessibilityInfo $invalidAccessibilityInfo) {
            self::assertSame($reason, $invalidAccessibilityInfo->reason);
        }
    }
}
