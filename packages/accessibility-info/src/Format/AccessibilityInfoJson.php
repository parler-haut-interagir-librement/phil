<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo\Format;

use Phil\AccessibilityInfo\AccessibilityInfo;
use Phil\AccessibilityInfo\Availability;
use Phil\AccessibilityInfo\Consultation;
use Phil\AccessibilityInfo\Contact;
use Phil\AccessibilityInfo\Disruption;
use Phil\AccessibilityInfo\Entrance;
use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Feature;
use Phil\AccessibilityInfo\FireAlarm;
use Phil\AccessibilityInfo\Internal\Reader;
use Phil\AccessibilityInfo\Level;
use Phil\AccessibilityInfo\Noise;
use Phil\AccessibilityInfo\Offer;
use Phil\AccessibilityInfo\Photo;
use Phil\AccessibilityInfo\Sensory;
use Phil\AccessibilityInfo\ServiceDogs;
use Phil\AccessibilityInfo\Subject;
use Phil\AccessibilityInfo\Toilet;

/**
 * The stored form of the information, for a JSON column or a file. Moments are written with their offset; a key whose
 * value is unknown is not written, so that a missing piece reads back missing and `gaps()` still names it.
 */
final class AccessibilityInfoJson
{
    /** The service dogs entry of a place that admits them everywhere; a restriction is an object with its alternative. */
    public const string ADMITTED = 'admitted';

    public static function encode(AccessibilityInfo $info): string
    {
        return Reader::write(self::toArray($info));
    }

    /**
     * @throws InvalidAccessibilityInfo when the text is not JSON, is too large, or does not hold valid information
     */
    public static function decode(string $json): AccessibilityInfo
    {
        return self::fromArray(Reader::json($json));
    }

    /**
     * @return array<string, mixed>
     */
    public static function toArray(AccessibilityInfo $info): array
    {
        return [
            'subject' => $info->subject->value,
            'name' => $info->name,
            'wheelchair' => $info->wheelchair->value,
            ...self::optional('layout', $info->layout),
            ...self::optional('map', $info->map),
            'photos' => array_map(static fn (Photo $photo): array => ['reference' => $photo->reference, 'description' => $photo->description], $info->photos),
            'entrances' => array_map(static fn (Entrance $entrance): array => [
                'id' => $entrance->id,
                'label' => $entrance->label,
                'main' => $entrance->main,
                'steps' => $entrance->steps,
                ...self::optional('stepHeightMm', $entrance->stepHeightMm),
                ...self::optional('doorWidthMm', $entrance->doorWidthMm),
                'ramp' => $entrance->ramp,
                'automaticDoor' => $entrance->automaticDoor,
                ...self::optional('description', $entrance->description),
            ], $info->entrances),
            'toilets' => array_map(static fn (Toilet $toilet): array => [
                'id' => $toilet->id,
                'location' => $toilet->location,
                'wheelchair' => $toilet->wheelchair,
                ...self::optional('doorWidthMm', $toilet->doorWidthMm),
                'grabBars' => $toilet->grabBars,
                'adultChangingTable' => $toilet->adultChangingTable,
                'allGender' => $toilet->allGender,
            ], $info->toilets),
            'offers' => array_map(static fn (Offer $offer): array => [
                'feature' => $offer->feature->value,
                'availability' => $offer->availability->value,
                ...self::optional('note', $offer->note),
                ...self::optional('noticeDays', $offer->noticeDays),
            ], $info->offers),
            ...($info->sensory instanceof Sensory ? ['sensory' => [
                'noise' => $info->sensory->noise->value,
                'flashingLights' => $info->sensory->flashingLights,
                ...self::optional('description', $info->sensory->description),
            ]] : []),
            ...self::optional('emergencyExits', $info->emergencyExits),
            'fireAlarms' => array_map(static fn (FireAlarm $alarm): string => $alarm->value, $info->fireAlarms),
            ...self::optional('elevators', $info->elevators),
            ...($info->contact instanceof Contact ? ['contact' => [
                'name' => $info->contact->name,
                ...self::optional('email', $info->contact->email),
                ...self::optional('phone', $info->contact->phone),
            ]] : []),
            ...($info->consultation instanceof Consultation ? ['consultation' => [
                'with' => $info->consultation->with,
                'on' => Reader::writeMoment($info->consultation->on),
            ]] : []),
            ...self::optional('supportPersonsFree', $info->supportPersonsFree),
            ...($info->serviceDogs instanceof ServiceDogs ? ['serviceDogs' => $info->serviceDogs->isRestricted()
                ? ['restriction' => $info->serviceDogs->restriction, 'alternative' => $info->serviceDogs->alternative]
                : self::ADMITTED] : []),
            ...self::optional('disruptionProcedure', $info->disruptionProcedure),
            ...self::optional('feedback', $info->feedback),
            'disruptions' => array_map(static fn (Disruption $disruption): array => [
                'id' => $disruption->id,
                'service' => $disruption->service,
                'startsAt' => Reader::writeMoment($disruption->startsAt),
                'estimatedEndAt' => Reader::writeMoment($disruption->estimatedEndAt),
                'alternatives' => $disruption->alternatives,
                'contact' => $disruption->contact,
            ], $info->disruptions),
        ];
    }

    /**
     * @throws InvalidAccessibilityInfo when the data does not hold valid information, with the place of the first error
     */
    public static function fromArray(mixed $data): AccessibilityInfo
    {
        $root = Reader::object(
            $data,
            '',
            ['subject', 'name', 'wheelchair', 'photos', 'entrances', 'toilets', 'offers', 'fireAlarms', 'disruptions'],
            ['layout', 'map', 'sensory', 'emergencyExits', 'elevators', 'contact', 'consultation', 'supportPersonsFree', 'serviceDogs', 'disruptionProcedure', 'feedback'],
        );

        return Reader::build('', static fn (): AccessibilityInfo => AccessibilityInfo::of(
            Reader::case($root['subject'], 'subject', Subject::class),
            Reader::string($root['name'], 'name'),
            Reader::case($root['wheelchair'], 'wheelchair', Level::class),
            Reader::optionalString($root, 'layout', ''),
            Reader::optionalString($root, 'map', ''),
            self::photos($root['photos']),
            self::entrances($root['entrances']),
            self::toilets($root['toilets']),
            self::offers($root['offers']),
            \array_key_exists('sensory', $root) ? self::sensory($root['sensory']) : null,
            Reader::optionalString($root, 'emergencyExits', ''),
            Reader::cases($root['fireAlarms'], 'fireAlarms', FireAlarm::class),
            Reader::optionalString($root, 'elevators', ''),
            \array_key_exists('contact', $root) ? self::contact($root['contact']) : null,
            \array_key_exists('consultation', $root) ? self::consultation($root['consultation']) : null,
            \array_key_exists('supportPersonsFree', $root) ? Reader::bool($root['supportPersonsFree'], 'supportPersonsFree') : null,
            \array_key_exists('serviceDogs', $root) ? self::serviceDogs($root['serviceDogs']) : null,
            Reader::optionalString($root, 'disruptionProcedure', ''),
            Reader::optionalString($root, 'feedback', ''),
            self::disruptions($root['disruptions']),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private static function optional(string $key, string|int|bool|null $value): array
    {
        return null === $value ? [] : [$key => $value];
    }

    /**
     * @return list<Photo>
     */
    private static function photos(mixed $data): array
    {
        $photos = [];

        foreach (Reader::list($data, 'photos') as $index => $entry) {
            $path = 'photos['.$index.']';
            $photo = Reader::object($entry, $path, ['reference', 'description']);
            $photos[] = Reader::build($path, static fn (): Photo => Photo::of(
                Reader::string($photo['reference'], $path.'.reference'),
                Reader::string($photo['description'], $path.'.description'),
            ));
        }

        return $photos;
    }

    /**
     * @return list<Entrance>
     */
    private static function entrances(mixed $data): array
    {
        $entrances = [];

        foreach (Reader::list($data, 'entrances') as $index => $entry) {
            $path = 'entrances['.$index.']';
            $entrance = Reader::object($entry, $path, ['id', 'label', 'main', 'steps', 'ramp', 'automaticDoor'], ['stepHeightMm', 'doorWidthMm', 'description']);
            $entrances[] = Reader::build($path, static fn (): Entrance => Entrance::of(
                Reader::string($entrance['id'], $path.'.id'),
                Reader::string($entrance['label'], $path.'.label'),
                Reader::bool($entrance['main'], $path.'.main'),
                Reader::int($entrance['steps'], $path.'.steps'),
                Reader::optionalInt($entrance, 'stepHeightMm', $path),
                Reader::optionalInt($entrance, 'doorWidthMm', $path),
                Reader::bool($entrance['ramp'], $path.'.ramp'),
                Reader::bool($entrance['automaticDoor'], $path.'.automaticDoor'),
                Reader::optionalString($entrance, 'description', $path),
            ));
        }

        return $entrances;
    }

    /**
     * @return list<Toilet>
     */
    private static function toilets(mixed $data): array
    {
        $toilets = [];

        foreach (Reader::list($data, 'toilets') as $index => $entry) {
            $path = 'toilets['.$index.']';
            $toilet = Reader::object($entry, $path, ['id', 'location', 'wheelchair', 'grabBars', 'adultChangingTable', 'allGender'], ['doorWidthMm']);
            $toilets[] = Reader::build($path, static fn (): Toilet => Toilet::of(
                Reader::string($toilet['id'], $path.'.id'),
                Reader::string($toilet['location'], $path.'.location'),
                Reader::bool($toilet['wheelchair'], $path.'.wheelchair'),
                Reader::optionalInt($toilet, 'doorWidthMm', $path),
                Reader::bool($toilet['grabBars'], $path.'.grabBars'),
                Reader::bool($toilet['adultChangingTable'], $path.'.adultChangingTable'),
                Reader::bool($toilet['allGender'], $path.'.allGender'),
            ));
        }

        return $toilets;
    }

    /**
     * @return list<Offer>
     */
    private static function offers(mixed $data): array
    {
        $offers = [];

        foreach (Reader::list($data, 'offers') as $index => $entry) {
            $path = 'offers['.$index.']';
            $offer = Reader::object($entry, $path, ['feature', 'availability'], ['note', 'noticeDays']);
            $offers[] = Reader::build($path, static fn (): Offer => Offer::of(
                Reader::case($offer['feature'], $path.'.feature', Feature::class),
                Reader::case($offer['availability'], $path.'.availability', Availability::class),
                Reader::optionalString($offer, 'note', $path),
                Reader::optionalInt($offer, 'noticeDays', $path),
            ));
        }

        return $offers;
    }

    private static function sensory(mixed $data): Sensory
    {
        $sensory = Reader::object($data, 'sensory', ['noise', 'flashingLights'], ['description']);

        return Reader::build('sensory', static fn (): Sensory => Sensory::of(
            Reader::case($sensory['noise'], 'sensory.noise', Noise::class),
            Reader::bool($sensory['flashingLights'], 'sensory.flashingLights'),
            Reader::optionalString($sensory, 'description', 'sensory'),
        ));
    }

    private static function contact(mixed $data): Contact
    {
        $contact = Reader::object($data, 'contact', ['name'], ['email', 'phone']);

        return Reader::build('contact', static fn (): Contact => Contact::of(
            Reader::string($contact['name'], 'contact.name'),
            Reader::optionalString($contact, 'email', 'contact'),
            Reader::optionalString($contact, 'phone', 'contact'),
        ));
    }

    private static function consultation(mixed $data): Consultation
    {
        $consultation = Reader::object($data, 'consultation', ['with', 'on']);

        return Reader::build('consultation', static fn (): Consultation => Consultation::of(
            Reader::string($consultation['with'], 'consultation.with'),
            Reader::moment($consultation['on'], 'consultation.on'),
        ));
    }

    private static function serviceDogs(mixed $data): ServiceDogs
    {
        if (self::ADMITTED === $data) {
            return ServiceDogs::admitted();
        }

        $serviceDogs = Reader::object($data, 'serviceDogs', ['restriction', 'alternative']);

        return Reader::build('serviceDogs', static fn (): ServiceDogs => ServiceDogs::restricted(
            Reader::string($serviceDogs['restriction'], 'serviceDogs.restriction'),
            Reader::string($serviceDogs['alternative'], 'serviceDogs.alternative'),
        ));
    }

    /**
     * @return list<Disruption>
     */
    private static function disruptions(mixed $data): array
    {
        $disruptions = [];

        foreach (Reader::list($data, 'disruptions') as $index => $entry) {
            $path = 'disruptions['.$index.']';
            $disruption = Reader::object($entry, $path, ['id', 'service', 'startsAt', 'estimatedEndAt', 'alternatives', 'contact']);
            $disruptions[] = Reader::build($path, static fn (): Disruption => Disruption::of(
                Reader::string($disruption['id'], $path.'.id'),
                Reader::string($disruption['service'], $path.'.service'),
                Reader::moment($disruption['startsAt'], $path.'.startsAt'),
                Reader::moment($disruption['estimatedEndAt'], $path.'.estimatedEndAt'),
                Reader::string($disruption['alternatives'], $path.'.alternatives'),
                Reader::string($disruption['contact'], $path.'.contact'),
            ));
        }

        return $disruptions;
    }
}
