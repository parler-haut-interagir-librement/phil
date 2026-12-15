<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo\Tests\Unit;

use DateTimeImmutable;
use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfo\Availability;
use Phil\AccessibilityInfo\Consultation;
use Phil\AccessibilityInfo\Contact;
use Phil\AccessibilityInfo\Disruption;
use Phil\AccessibilityInfo\Entrance;
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfo\FireAlarm;
use Phil\AccessibilityInfo\Level;
use Phil\AccessibilityInfo\Noise;
use Phil\AccessibilityInfo\Offer;
use Phil\AccessibilityInfo\Photo;
use Phil\AccessibilityInfo\Sensory;
use Phil\AccessibilityInfo\ServiceDogs;
use Phil\AccessibilityInfo\Subject;
use Phil\AccessibilityInfo\Toilet;

/**
 * The information of a convention centre, empty or with every piece the standard asks for.
 */
final class Infos
{
    public static function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment);
    }

    public static function empty(): AccessibilityInfo
    {
        return AccessibilityInfo::of(Subject::Venue, 'Centre des congrès', Level::Limited);
    }

    public static function lift(): Disruption
    {
        return Disruption::of(
            'lift-2',
            'Elevator to the second floor',
            self::at('2026-07-11T08:00:00-04:00'),
            self::at('2026-07-11T17:00:00-04:00'),
            'Workshops of the second floor move to room 104.',
            '514-555-0100, accessibility desk',
        );
    }

    public static function complete(): AccessibilityInfo
    {
        return AccessibilityInfo::of(
            Subject::Venue,
            'Centre des congrès',
            Level::Yes,
            layout: "Two halls on the ground floor.\nRooms 201 to 210 upstairs.",
            map: 'maps/centre.pdf',
            photos: [Photo::of('photos/entrance.jpg', 'The main doors, level with the sidewalk, with a push button on the right.')],
            entrances: [
                Entrance::of('main', 'Main entrance, rue Saint-Denis', main: true, doorWidthMm: 900, automaticDoor: true),
                Entrance::of('side', 'Loading dock', steps: 3, stepHeightMm: 180, doorWidthMm: 1200, description: 'Opened on request.'),
            ],
            toilets: [Toilet::of('wc-1', 'Hall A, beside the cloakroom', wheelchair: true, doorWidthMm: 950, grabBars: true, adultChangingTable: true, allGender: true)],
            offers: [
                Offer::of(Feature::ServiceDogReliefArea, Availability::Provided, 'Lawn on the north side of the main entrance'),
                Offer::of(Feature::QuebecSignLanguage, Availability::OnRequest, 'Ask the accessibility desk', 14),
            ],
            sensory: Sensory::of(Noise::Loud, true, 'Crowded halls on Saturday afternoon.'),
            emergencyExits: 'Step-free exits at each end of both halls; staff help upstairs visitors down.',
            fireAlarms: [FireAlarm::Audible, FireAlarm::Visual],
            elevators: 'Two elevators beside the main entrance.',
            contact: Contact::of('Accessibility desk', 'access@example.org', '514-555-0100'),
            consultation: Consultation::of('Regroupement des personnes handicapées', self::at('2026-05-01T10:00:00-04:00')),
            supportPersonsFree: true,
            serviceDogs: ServiceDogs::admitted(),
            disruptionProcedure: 'A notice on the site and at the doors, with its duration, the alternatives and a phone number.',
            feedback: 'Write to the accessibility desk; we answer within five days.',
            disruptions: [self::lift()],
        );
    }
}
