<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo\Tests\Unit;

use Closure;
use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfo\Availability;
use Phil\AccessibilityInfo\Consultation;
use Phil\AccessibilityInfo\Contact;
use Phil\AccessibilityInfo\Disruption;
use Phil\AccessibilityInfo\Entrance;
use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Exception\UnknownEntry;
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfo\FireAlarm;
use Phil\AccessibilityInfo\Gap;
use Phil\AccessibilityInfo\Level;
use Phil\AccessibilityInfo\Noise;
use Phil\AccessibilityInfo\Offer;
use Phil\AccessibilityInfo\Photo;
use Phil\AccessibilityInfo\ServiceDogs;
use Phil\AccessibilityInfo\Subject;
use Phil\AccessibilityInfo\Toilet;
use Phil\AccessibilityInfo\View\Answer;
use Phil\AccessibilityInfo\View\SchemaOrg;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessibilityInfo::class)]
#[CoversClass(Gap::class)]
#[CoversClass(Answer::class)]
#[CoversClass(SchemaOrg::class)]
#[CoversClass(UnknownEntry::class)]
final class AccessibilityInfoTest extends TestCase
{
    public function testEmptyInformationNamesEveryGapInOrder(): void
    {
        $info = Infos::empty();

        self::assertSame(Subject::Venue, $info->subject);
        self::assertSame('Centre des congrès', $info->name);
        self::assertSame(Level::Limited, $info->wheelchair);
        self::assertSame(Gap::cases(), $info->gaps());
        self::assertFalse($info->isComplete());
    }

    public function testCompleteInformationHasNoGap(): void
    {
        $info = Infos::complete();

        self::assertSame([], $info->gaps());
        self::assertTrue($info->isComplete());
        self::assertSame("Two halls on the ground floor.\nRooms 201 to 210 upstairs.", $info->layout);
        self::assertSame('maps/centre.pdf', $info->map);
        self::assertSame('Step-free exits at each end of both halls; staff help upstairs visitors down.', $info->emergencyExits);
        self::assertSame([FireAlarm::Audible, FireAlarm::Visual], $info->fireAlarms);
        self::assertSame('Two elevators beside the main entrance.', $info->elevators);
        self::assertSame(Noise::Loud, $info->sensory?->noise);
        self::assertTrue($info->supportPersonsFree);
        self::assertSame('A notice on the site and at the doors, with its duration, the alternatives and a phone number.', $info->disruptionProcedure);
        self::assertSame('Write to the accessibility desk; we answer within five days.', $info->feedback);
    }

    public function testEachMissingPieceIsItsOwnGapUnderItsClause(): void
    {
        $info = Infos::complete();
        $relief = $info->withoutOffer(Feature::ServiceDogReliefArea);

        self::assertSame([Gap::Map], $info->withLayout('Two halls.')->gaps());
        self::assertSame([Gap::Layout], $info->withLayout(null, 'maps/centre.pdf')->gaps());
        self::assertSame([Gap::Photos], $info->withoutPhoto('photos/entrance.jpg')->gaps());
        self::assertSame([Gap::Entrances], $info->withoutEntrance('main')->withoutEntrance('side')->gaps());
        self::assertSame([Gap::EmergencyExits], $info->withEmergency(null, $info->fireAlarms, $info->elevators)->gaps());
        self::assertSame([Gap::FireAlarms], $info->withEmergency($info->emergencyExits, [], $info->elevators)->gaps());
        self::assertSame([Gap::Elevators], $info->withEmergency($info->emergencyExits, $info->fireAlarms, null)->gaps());
        self::assertSame([Gap::Contact], $info->withContact(null)->gaps());
        self::assertSame([Gap::Consultation], $info->withConsultation(null)->gaps());
        self::assertSame([Gap::ServiceDogReliefArea], $relief->gaps());
        self::assertSame([Gap::DisruptionProcedure], $info->withProcedures(null, $info->feedback)->gaps());
        self::assertSame([Gap::SupportPersons], $info->withSupportPersons(false)->gaps());
        self::assertSame([Gap::ServiceDogs], $info->withServiceDogs(null)->gaps());
        self::assertSame([Gap::Feedback], $info->withProcedures($info->disruptionProcedure, null)->gaps());
        self::assertSame([], $info->withSensory(null)->withoutToilet('wc-1')->gaps());

        self::assertSame(11, Gap::DisruptionProcedure->clause());
        self::assertSame(13, Gap::Map->clause());
        self::assertSame(13, Gap::ServiceDogReliefArea->clause());
        self::assertSame(14, Gap::SupportPersons->clause());
        self::assertSame(15, Gap::ServiceDogs->clause());
        self::assertSame(17, Gap::Feedback->clause());

        $references = [];

        foreach (Gap::cases() as $gap) {
            $references[$gap->value] = $gap->reference();
            self::assertStringStartsWith((string) $gap->clause(), $gap->reference());
        }

        self::assertSame([
            'map' => '13.2 a) i',
            'layout' => '13.2 a) i',
            'photos' => '13.2 a) ii',
            'entrances' => '13.2 a) ii',
            'emergency-exits' => '13.2 a) iii',
            'fire-alarms' => '13.2 a) iii',
            'elevators' => '13.2 a) iii',
            'contact' => '13.2 a) iv',
            'consultation' => '13.2 b) i',
            'service-dog-relief-area' => '13.5',
            'disruption-procedure' => '11.5.1',
            'support-persons' => '14.1',
            'service-dogs' => '15.1',
            'feedback' => '17',
        ], $references);
    }

    public function testTheChangesReplaceWhatTheyNameAndKeepTheRest(): void
    {
        $info = Infos::complete();

        self::assertEquals($info, $info->withName($info->name));
        self::assertEquals($info, $info->withSensory($info->sensory));

        self::assertSame('Palais', $info->withName('Palais')->name);
        self::assertSame(Level::No, $info->withWheelchair(Level::No)->wheelchair);
        self::assertNull($info->withSensory(null)->sensory);
        self::assertSame('access@example.org', $info->withContact(Contact::of('Desk', 'access@example.org'))->contact?->email);
        self::assertSame('Club', $info->withConsultation(Consultation::of('Club', Infos::at('2026-01-01T00:00:00+00:00')))->consultation?->with);
        self::assertTrue($info->withServiceDogs(ServiceDogs::restricted('Kitchen', 'Tasting at the counter'))->serviceDogs?->isRestricted());

        $photo = Photo::of('photos/entrance.jpg', 'Another description');
        self::assertSame([$photo], $info->withPhoto($photo)->photos);
        self::assertCount(2, $info->withPhoto(Photo::of('photos/hall.jpg', 'Hall A'))->photos);

        $main = Entrance::of('main', 'Main entrance');
        self::assertSame([$main, $info->entrances[1]], $info->withEntrance($main)->entrances);
        self::assertSame([...$info->entrances, $main = Entrance::of('north', 'North')], $info->withEntrance($main)->entrances);

        $toilet = Toilet::of('wc-1', 'Hall B');
        self::assertSame([$toilet], $info->withToilet($toilet)->toilets);
        self::assertCount(2, $info->withToilet(Toilet::of('wc-2', 'Hall B'))->toilets);

        $offer = Offer::of(Feature::QuebecSignLanguage, Availability::Provided);
        self::assertSame([$info->offers[0], $offer], $info->withOffer($offer)->offers);
        self::assertSame($offer, $info->withOffer($offer)->offer(Feature::QuebecSignLanguage));
        self::assertNull($info->offer(Feature::Braille));
        self::assertCount(3, $info->withOffer(Offer::of(Feature::Braille, Availability::OnRequest))->offers);

        $longer = Disruption::of('lift-2', 'Elevator', Infos::at('2026-07-11T08:00:00-04:00'), Infos::at('2026-07-12T08:00:00-04:00'), 'Room 104', 'Desk');
        self::assertSame([$longer], $info->withDisruption($longer)->disruptions);
        self::assertSame([], $info->withoutDisruption('lift-2')->disruptions);
        self::assertSame([$info->offers[1]], $info->withoutOffer(Feature::ServiceDogReliefArea)->offers);
        self::assertSame([$info->entrances[1]], $info->withoutEntrance('main')->entrances);
        self::assertSame([$info->offers[0], $offer = Offer::of(Feature::Braille, Availability::Provided)], $info->withOffer($offer)->withoutOffer(Feature::QuebecSignLanguage)->offers);
    }

    public function testARemovalNamesWhatIsMissing(): void
    {
        $info = Infos::complete();

        foreach ([
            'photo "x"' => static fn (): AccessibilityInfo => $info->withoutPhoto('x'),
            'entrance "x"' => static fn (): AccessibilityInfo => $info->withoutEntrance('x'),
            'toilet "x"' => static fn (): AccessibilityInfo => $info->withoutToilet('x'),
            'offer "braille"' => static fn (): AccessibilityInfo => $info->withoutOffer(Feature::Braille),
            'disruption "x"' => static fn (): AccessibilityInfo => $info->withoutDisruption('x'),
        ] as $named => $removal) {
            try {
                $removal();
                self::fail('A removal of '.$named.' is accepted.');
            } catch (UnknownEntry $unknownEntry) {
                self::assertSame('The accessibility information has no '.$named.'.', $unknownEntry->getMessage());
            }
        }

        $unknown = new UnknownEntry('toilet', 'wc-9');
        self::assertSame('toilet', $unknown->kind);
        self::assertSame('wc-9', $unknown->id);
    }

    public function testEveryChangeGoesThroughTheRules(): void
    {
        $info = Infos::complete();

        $this->refuse('the name is empty', static fn (): AccessibilityInfo => $info->withName(''));
        $this->refuse('the name is longer than 200 characters', static fn (): AccessibilityInfo => $info->withName(str_repeat('é', 201)));
        self::assertSame(str_repeat('é', 200), $info->withName(str_repeat('é', 200))->name);
        $this->refuse('the layout is empty', static fn (): AccessibilityInfo => $info->withLayout(''));
        $this->refuse('the layout is longer than 5000 characters', static fn (): AccessibilityInfo => $info->withLayout(str_repeat('a', 5001)));
        self::assertSame(5000, mb_strlen((string) $info->withLayout(str_repeat('a', 5000))->layout));
        $this->refuse('the map is not UTF-8 without control characters', static fn (): AccessibilityInfo => $info->withLayout('Halls', "maps/\na.pdf"));
        $this->refuse('the map is longer than 255 characters', static fn (): AccessibilityInfo => $info->withLayout('Halls', str_repeat('a', 256)));
        self::assertSame(255, \strlen((string) $info->withLayout('Halls', str_repeat('a', 255))->map));
        $this->refuse('the emergency exits is empty', static fn (): AccessibilityInfo => $info->withEmergency('', [], null));
        $this->refuse('the elevators is longer than 2000 characters', static fn (): AccessibilityInfo => $info->withEmergency(null, [], str_repeat('a', 2001)));
        self::assertSame(2000, mb_strlen((string) $info->withEmergency(str_repeat('a', 2000), [], str_repeat('a', 2000))->elevators));
        $this->refuse('the fire alarm "visual" appears twice', static fn (): AccessibilityInfo => $info->withEmergency(null, [FireAlarm::Visual, FireAlarm::Visual], null));
        $this->refuse('the disruption procedure is longer than 5000 characters', static fn (): AccessibilityInfo => $info->withProcedures(str_repeat('a', 5001), null));
        self::assertSame(5000, mb_strlen((string) $info->withProcedures(str_repeat('a', 5000), str_repeat('a', 2000))->disruptionProcedure));
        $this->refuse('the feedback is longer than 2000 characters', static fn (): AccessibilityInfo => $info->withProcedures(null, str_repeat('a', 2001)));
        $this->refuse('the feedback has surrounding spaces', static fn (): AccessibilityInfo => $info->withProcedures(null, ' Write to us'));
    }

    public function testTheListsHaveTheirLimitsAndNoDuplicates(): void
    {
        $photos = array_map(static fn (int $n): Photo => Photo::of('p'.$n, 'Photo '.$n), range(1, AccessibilityInfo::PHOTOS + 1));
        self::assertCount(50, AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, photos: \array_slice($photos, 0, 50))->photos);
        $this->refuse('the information has more than 50 photos', static fn (): AccessibilityInfo => AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, photos: $photos));
        $this->refuse('the photo "p1" appears twice', static fn (): AccessibilityInfo => AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, photos: [$photos[0], $photos[0]]));

        $entrances = array_map(static fn (int $n): Entrance => Entrance::of('e'.$n, 'Entrance '.$n), range(1, AccessibilityInfo::ENTRANCES + 1));
        self::assertCount(50, AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, entrances: \array_slice($entrances, 0, 50))->entrances);
        $this->refuse('the information has more than 50 entrances', static fn (): AccessibilityInfo => AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, entrances: $entrances));
        $this->refuse('the entrance "e1" appears twice', static fn (): AccessibilityInfo => AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, entrances: [$entrances[0], $entrances[0]]));

        $toilets = array_map(static fn (int $n): Toilet => Toilet::of('t'.$n, 'Toilet '.$n), range(1, AccessibilityInfo::TOILETS + 1));
        self::assertCount(100, AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, toilets: \array_slice($toilets, 0, 100))->toilets);
        $this->refuse('the information has more than 100 toilets', static fn (): AccessibilityInfo => AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, toilets: $toilets));
        $this->refuse('the toilet "t1" appears twice', static fn (): AccessibilityInfo => AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, toilets: [$toilets[0], $toilets[0]]));

        $disruptions = array_map(static fn (int $n): Disruption => Disruption::of('d'.$n, 'Lift', Infos::at('@0'), Infos::at('@60'), 'Stairs', 'Desk'), range(1, AccessibilityInfo::DISRUPTIONS + 1));
        self::assertCount(100, AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, disruptions: \array_slice($disruptions, 0, 100))->disruptions);
        $this->refuse('the information has more than 100 disruptions', static fn (): AccessibilityInfo => AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, disruptions: $disruptions));
        $this->refuse('the disruption "d1" appears twice', static fn (): AccessibilityInfo => AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, disruptions: [$disruptions[0], $disruptions[0]]));

        $this->refuse('the offer "braille" appears twice', static fn (): AccessibilityInfo => AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, offers: [Offer::of(Feature::Braille, Availability::Provided), Offer::of(Feature::Braille, Availability::OnRequest)]));
        self::assertCount(\count(Feature::cases()), AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, offers: array_map(static fn (Feature $feature): Offer => Offer::of($feature, Availability::Provided), Feature::cases()))->offers);
        self::assertCount(\count(FireAlarm::cases()), AccessibilityInfo::of(Subject::Event, 'Weekend', Level::Yes, fireAlarms: FireAlarm::cases())->fireAlarms);
    }

    public function testStepFreeEntrancesAreTheOnesWithoutSteps(): void
    {
        $info = Infos::complete();

        self::assertSame([$info->entrances[0]], $info->stepFreeEntrances());
        self::assertSame([Entrance::of('ramp', 'Ramp')->id], array_map(static fn (Entrance $entrance): string => $entrance->id, Infos::complete()->withoutEntrance('main')->withEntrance(Entrance::of('ramp', 'Ramp'))->stepFreeEntrances()));
    }

    public function testCurrentDisruptionsAreThoseNotYetOverTheSoonestFirst(): void
    {
        $later = Disruption::of('loop', 'Hearing loop of room 104', Infos::at('2026-07-12T08:00:00-04:00'), Infos::at('2026-07-12T12:00:00-04:00'), 'Captioning on screen', 'Desk');
        $info = Infos::complete()->withDisruption($later);

        self::assertSame([Infos::lift()->id, 'loop'], array_map(static fn (Disruption $disruption): string => $disruption->id, $info->currentDisruptions(Infos::at('2026-07-10T08:00:00-04:00'))));
        self::assertSame(['loop'], array_map(static fn (Disruption $disruption): string => $disruption->id, $info->currentDisruptions(Infos::at('2026-07-11T17:00:00-04:00'))));
        self::assertSame([], $info->currentDisruptions(Infos::at('2026-07-12T12:00:00-04:00')));

        $first = $info->withoutDisruption('lift-2')->withDisruption(Infos::lift());
        self::assertSame(['loop', 'lift-2'], array_map(static fn (Disruption $disruption): string => $disruption->id, $first->disruptions));
        self::assertSame(['lift-2', 'loop'], array_map(static fn (Disruption $disruption): string => $disruption->id, $first->currentDisruptions(Infos::at('2026-07-10T08:00:00-04:00'))));
    }

    public function testAVisitorsNeedsAreAnsweredOnceEachInTheirOrder(): void
    {
        $answers = Infos::complete()->answer(Feature::QuebecSignLanguage, Feature::Braille, Feature::ServiceDogReliefArea, Feature::Braille);

        self::assertSame([Feature::QuebecSignLanguage, Feature::Braille, Feature::ServiceDogReliefArea], array_map(static fn (Answer $answer): Feature => $answer->need, $answers));
        self::assertSame([true, false, true], array_map(static fn (Answer $answer): bool => $answer->isOffered(), $answers));
        self::assertSame([true, false, false], array_map(static fn (Answer $answer): bool => $answer->needsArranging(), $answers));
        self::assertSame(14, $answers[0]->offer?->noticeDays);
        self::assertSame([], Infos::complete()->answer());
    }

    public function testTheAmenityFeaturesAreTheSchemaOrgFormOfTheOffers(): void
    {
        $feature = static fn (string $name, bool $value): array => ['@type' => 'LocationFeatureSpecification', 'name' => $name, 'value' => $value];

        self::assertSame([
            $feature('Wheelchair accessible', true),
            $feature('Wheelchair accessible toilet', true),
            $feature('Service dog relief area', true),
            $feature('Quebec Sign Language interpretation', true),
        ], SchemaOrg::amenityFeatures(Infos::complete()));

        self::assertSame([$feature('Wheelchair accessible', false)], SchemaOrg::amenityFeatures(Infos::empty()->withWheelchair(Level::No)->withToilet(Toilet::of('wc', 'Hall'))));
        self::assertSame([], SchemaOrg::amenityFeatures(Infos::empty()));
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
