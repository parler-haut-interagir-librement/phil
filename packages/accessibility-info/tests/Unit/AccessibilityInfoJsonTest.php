<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo\Tests\Unit;

use Phil\AccessibilityInfo\Availability;
use Phil\AccessibilityInfo\Contact;
use Phil\AccessibilityInfo\Disruption;
use Phil\AccessibilityInfo\Entrance;
use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfo\Format\AccessibilityInfoJson;
use Phil\AccessibilityInfo\Gap;
use Phil\AccessibilityInfo\Internal\Reader;
use Phil\AccessibilityInfo\Noise;
use Phil\AccessibilityInfo\Offer;
use Phil\AccessibilityInfo\Photo;
use Phil\AccessibilityInfo\Sensory;
use Phil\AccessibilityInfo\ServiceDogs;
use Phil\AccessibilityInfo\Toilet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessibilityInfoJson::class)]
#[CoversClass(Reader::class)]
final class AccessibilityInfoJsonTest extends TestCase
{
    public function testCompleteInformationReadsBackTheSame(): void
    {
        $info = Infos::complete();
        $json = AccessibilityInfoJson::encode($info);

        self::assertEquals($info, AccessibilityInfoJson::decode($json));
        self::assertSame($json, AccessibilityInfoJson::encode(AccessibilityInfoJson::decode($json)));
        self::assertStringContainsString('"name":"Centre des congrès"', $json);
        self::assertStringContainsString('"map":"maps/centre.pdf"', $json);
        self::assertStringContainsString('"serviceDogs":"admitted"', $json);
        self::assertStringContainsString('"on":"2026-05-01T10:00:00-04:00"', $json);
    }

    public function testMissingPiecesAreNotWrittenAndReadBackMissing(): void
    {
        $info = Infos::empty();

        self::assertSame(
            ['subject' => 'venue', 'name' => 'Centre des congrès', 'wheelchair' => 'limited', 'photos' => [], 'entrances' => [], 'toilets' => [], 'offers' => [], 'fireAlarms' => [], 'disruptions' => []],
            AccessibilityInfoJson::toArray($info),
        );
        self::assertSame(Gap::cases(), AccessibilityInfoJson::decode(AccessibilityInfoJson::encode($info))->gaps());
    }

    public function testOptionalPartsReadBackAsWritten(): void
    {
        $info = Infos::complete()
            ->withServiceDogs(ServiceDogs::restricted('Kitchen', 'Tasting at the counter'))
            ->withSupportPersons(false)
            ->withContact(Contact::of('Desk', phone: '514'))
            ->withSensory(Sensory::of(Noise::Quiet));
        $array = AccessibilityInfoJson::toArray($info);

        self::assertSame(['restriction' => 'Kitchen', 'alternative' => 'Tasting at the counter'], $array['serviceDogs']);
        self::assertFalse($array['supportPersonsFree']);
        self::assertSame(['name' => 'Desk', 'phone' => '514'], $array['contact']);
        self::assertSame(['noise' => 'quiet', 'flashingLights' => false], $array['sensory']);
        $offers = $array['offers'];
        $entrances = $array['entrances'];
        $toilets = $array['toilets'];
        self::assertIsArray($offers);
        self::assertIsArray($entrances);
        self::assertIsArray($toilets);
        self::assertSame(['feature' => 'service-dog-relief-area', 'availability' => 'provided', 'note' => 'Lawn on the north side of the main entrance'], $offers[0]);
        self::assertSame(['id' => 'main', 'label' => 'Main entrance, rue Saint-Denis', 'main' => true, 'steps' => 0, 'doorWidthMm' => 900, 'ramp' => false, 'automaticDoor' => true], $entrances[0]);
        self::assertSame(['id' => 'wc-1', 'location' => 'Hall A, beside the cloakroom', 'wheelchair' => true, 'doorWidthMm' => 950, 'grabBars' => true, 'adultChangingTable' => true, 'allGender' => true], $toilets[0]);
        self::assertEquals($info, AccessibilityInfoJson::fromArray($array));
        self::assertEquals($info, AccessibilityInfoJson::decode(AccessibilityInfoJson::encode($info)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusals(): iterable
    {
        $valid = AccessibilityInfoJson::toArray(Infos::complete());
        $with = static fn (array $changes): string => json_encode(array_replace_recursive($valid, $changes), \JSON_THROW_ON_ERROR);
        $without = static function (string $key) use ($valid): string {
            unset($valid[$key]);

            return json_encode($valid, \JSON_THROW_ON_ERROR);
        };

        yield 'not JSON' => ['{', 'The accessibility information is invalid: the stored information is not JSON: Syntax error.'];
        yield 'too deep' => ['[[[[1]]]]', 'The accessibility information is invalid: the stored information is not JSON: Maximum stack depth exceeded.'];
        yield 'a list' => ['[1]', 'The accessibility information is invalid: not an object.'];
        yield 'a scalar' => ['1', 'The accessibility information is invalid: not an object.'];
        yield 'no name' => [$without('name'), 'The accessibility information is invalid: no "name".'];
        yield 'an unknown key' => [$with(['extra' => 1]), 'The accessibility information is invalid: an unknown key "extra".'];
        yield 'an unknown subject' => [$with(['subject' => 'room']), 'The accessibility information is invalid at subject: "room" is not a known value.'];
        yield 'a name of another type' => [$with(['name' => 1]), 'The accessibility information is invalid at name: not a string.'];
        yield 'an empty name' => [$with(['name' => '']), 'The accessibility information is invalid: the name is empty.'];
        yield 'a layout of another type' => [$with(['layout' => 1]), 'The accessibility information is invalid at layout: not a string.'];
        yield 'photos as an object' => [$with(['photos' => ['a' => 1]]), 'The accessibility information is invalid at photos: not a list.'];
        yield 'a photo without description' => [$with(['photos' => [['description' => '']]]), 'The accessibility information is invalid at photos[0]: the photo description is empty.'];
        yield 'an entrance with text steps' => [$with(['entrances' => [1 => ['steps' => '3']]]), 'The accessibility information is invalid at entrances[1].steps: not an integer.'];
        yield 'an entrance with a text width' => [$with(['entrances' => [0 => ['doorWidthMm' => '900']]]), 'The accessibility information is invalid at entrances[0].doorWidthMm: not an integer.'];
        yield 'an entrance with a text ramp' => [$with(['entrances' => [0 => ['ramp' => 'no']]]), 'The accessibility information is invalid at entrances[0].ramp: not a boolean.'];
        yield 'an entrance with a broken rule' => [$with(['entrances' => [0 => ['stepHeightMm' => 100]]]), 'The accessibility information is invalid at entrances[0]: an entrance without steps has no step height.'];
        yield 'a toilet with an unknown key' => [$with(['toilets' => [0 => ['ramp' => true]]]), 'The accessibility information is invalid at toilets[0]: an unknown key "ramp".'];
        yield 'a toilet with a broken rule' => [$with(['toilets' => [0 => ['doorWidthMm' => 0]]]), 'The accessibility information is invalid at toilets[0]: the door width is not from 1 to 10000 millimetres.'];
        yield 'an unknown feature' => [$with(['offers' => [0 => ['feature' => 'teleporter']]]), 'The accessibility information is invalid at offers[0].feature: "teleporter" is not a known value.'];
        yield 'a notice on what is provided' => [$with(['offers' => [0 => ['noticeDays' => 2]]]), 'The accessibility information is invalid at offers[0]: a notice is asked only for a support given on request.'];
        yield 'a notice of another type' => [$with(['offers' => [1 => ['feature' => 'service-dog-relief-area', 'availability' => 'provided', 'noticeDays' => null]]]), 'The accessibility information is invalid at offers[1].noticeDays: not an integer.'];
        yield 'an unknown noise' => [$with(['sensory' => ['noise' => 'deafening']]), 'The accessibility information is invalid at sensory.noise: "deafening" is not a known value.'];
        yield 'a sensory with a broken rule' => [$with(['sensory' => ['description' => '']]), 'The accessibility information is invalid at sensory: the sensory description is empty.'];
        yield 'an unknown alarm' => [$with(['fireAlarms' => ['smell']]), 'The accessibility information is invalid at fireAlarms[0]: "smell" is not a known value.'];
        yield 'an alarm twice' => [$with(['fireAlarms' => ['visual', 'visual']]), 'The accessibility information is invalid: the fire alarm "visual" appears twice.'];
        yield 'a contact without a way' => [$with(['contact' => ['email' => null]]), 'The accessibility information is invalid at contact.email: not a string.'];
        yield 'a contact with a bad email' => [$with(['contact' => ['email' => 'desk']]), 'The accessibility information is invalid at contact: the email address is not valid.'];
        yield 'a contact without name' => [$with(['contact' => ['name' => '']]), 'The accessibility information is invalid at contact: the contact name is empty.'];
        yield 'a consultation on no date' => [$with(['consultation' => ['on' => '2026-02-30T10:00:00-04:00']]), 'The accessibility information is invalid at consultation.on: "2026-02-30T10:00:00-04:00" is not a moment written YYYY-MM-DDTHH:MM:SS+HH:MM.'];
        yield 'a consultation without who' => [$with(['consultation' => ['with' => '']]), 'The accessibility information is invalid at consultation: the consultation is empty.'];
        yield 'support persons as text' => [$with(['supportPersonsFree' => 'yes']), 'The accessibility information is invalid at supportPersonsFree: not a boolean.'];
        yield 'service dogs as another word' => [$with(['serviceDogs' => 'welcome']), 'The accessibility information is invalid at serviceDogs: not an object.'];
        yield 'a restriction without alternative' => [$with(['serviceDogs' => ['restriction' => 'Kitchen']]), 'The accessibility information is invalid at serviceDogs: no "alternative".'];
        yield 'a restriction of another type' => [$with(['serviceDogs' => ['restriction' => 1, 'alternative' => 'Tasting']]), 'The accessibility information is invalid at serviceDogs.restriction: not a string.'];
        yield 'an alternative of another type' => [$with(['serviceDogs' => ['restriction' => 'Kitchen', 'alternative' => 1]]), 'The accessibility information is invalid at serviceDogs.alternative: not a string.'];
        yield 'an empty alternative' => [$with(['serviceDogs' => ['restriction' => 'Kitchen', 'alternative' => '']]), 'The accessibility information is invalid at serviceDogs: the alternative is empty.'];
        yield 'a disruption ending before it starts' => [$with(['disruptions' => [0 => ['estimatedEndAt' => '2026-07-11T07:00:00-04:00']]]), 'The accessibility information is invalid at disruptions[0]: a disruption ends after it starts.'];
        yield 'a disruption without contact' => [$with(['disruptions' => [0 => ['contact' => null]]]), 'The accessibility information is invalid at disruptions[0].contact: not a string.'];
        yield 'a feedback of another type' => [$with(['feedback' => false]), 'The accessibility information is invalid at feedback: not a string.'];
    }

    public function testEveryEntryOfEachListReadsBack(): void
    {
        $info = Infos::complete()
            ->withPhoto(Photo::of('photos/hall.jpg', 'Hall A'))
            ->withToilet(Toilet::of('wc-2', 'Hall B'))
            ->withEntrance(Entrance::of('north', 'North door'))
            ->withOffer(Offer::of(Feature::Braille, Availability::Provided))
            ->withDisruption(Disruption::of('loop', 'Hearing loop', Infos::at('2026-07-12T08:00:00-04:00'), Infos::at('2026-07-12T12:00:00-04:00'), 'Captioning', 'Desk'));

        self::assertEquals($info, AccessibilityInfoJson::decode(AccessibilityInfoJson::encode($info)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function wrongTypes(): iterable
    {
        $fields = [
            'photos' => ['reference', 'description'],
            'entrances' => ['id', 'label', 'main', 'steps', 'stepHeightMm', 'doorWidthMm', 'ramp', 'automaticDoor', 'description'],
            'toilets' => ['id', 'location', 'wheelchair', 'doorWidthMm', 'grabBars', 'adultChangingTable', 'allGender'],
            'offers' => ['feature', 'availability', 'note', 'noticeDays'],
            'disruptions' => ['id', 'service', 'startsAt', 'estimatedEndAt', 'alternatives', 'contact'],
        ];
        $valid = AccessibilityInfoJson::toArray(Infos::complete()
            ->withPhoto(Photo::of('photos/hall.jpg', 'Hall A'))
            ->withToilet(Toilet::of('wc-2', 'Hall B'))
            ->withDisruption(Disruption::of('loop', 'Hearing loop', Infos::at('2026-07-12T08:00:00-04:00'), Infos::at('2026-07-12T12:00:00-04:00'), 'Captioning', 'Desk')));

        foreach ($fields as $list => $keys) {
            foreach ($keys as $key) {
                $place = $list.'[1].'.$key;
                $data = array_replace_recursive($valid, [$list => [1 => [$key => null]]]);

                yield $place => [json_encode($data, \JSON_THROW_ON_ERROR), $place];
            }
        }

        foreach (['sensory' => ['noise', 'flashingLights', 'description'], 'contact' => ['name', 'email', 'phone'], 'consultation' => ['with', 'on']] as $object => $keys) {
            foreach ($keys as $key) {
                yield $object.'.'.$key => [json_encode(array_replace_recursive($valid, [$object => [$key => null]]), \JSON_THROW_ON_ERROR), $object.'.'.$key];
            }
        }
    }

    #[DataProvider('wrongTypes')]
    public function testAValueOfAnotherTypeIsRefusedAtItsPlace(string $json, string $place): void
    {
        try {
            AccessibilityInfoJson::decode($json);
            self::fail('Accepted a wrong type at '.$place);
        } catch (InvalidAccessibilityInfo $invalidAccessibilityInfo) {
            self::assertSame($place, $invalidAccessibilityInfo->path);
        }
    }

    #[DataProvider('refusals')]
    public function testAnInvalidStoredFormIsRefusedWithItsPlace(string $json, string $message): void
    {
        try {
            AccessibilityInfoJson::decode($json);
            self::fail('Accepted: '.$json);
        } catch (InvalidAccessibilityInfo $invalidAccessibilityInfo) {
            self::assertSame($message, $invalidAccessibilityInfo->getMessage());
        }
    }

    public function testATooLargeStoredFormIsRefusedBeforeParsing(): void
    {
        self::assertSame(2 * 1024 * 1024, Reader::MAX_BYTES);

        try {
            AccessibilityInfoJson::decode(str_repeat(' ', Reader::MAX_BYTES + 1));
            self::fail('A stored form above the limit is read.');
        } catch (InvalidAccessibilityInfo $invalidAccessibilityInfo) {
            self::assertSame('The accessibility information is invalid: the stored information is larger than 2097152 bytes.', $invalidAccessibilityInfo->getMessage());
        }

        $padded = str_pad(AccessibilityInfoJson::encode(Infos::empty()), Reader::MAX_BYTES);
        self::assertSame('Centre des congrès', AccessibilityInfoJson::decode($padded)->name);
    }

    public function testTheDeepestValidFormIsRead(): void
    {
        self::assertSame(['visual'], AccessibilityInfoJson::toArray(AccessibilityInfoJson::decode('{"subject":"event","name":"E","wheelchair":"no","photos":[],"entrances":[{"id":"a","label":"A","main":false,"steps":0,"ramp":false,"automaticDoor":false}],"toilets":[],"offers":[],"fireAlarms":["visual"],"disruptions":[]}'))['fireAlarms']);
    }
}
