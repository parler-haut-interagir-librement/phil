<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

use DateTimeImmutable;
use Phil\AccessibilityInfo\Exception\InvalidAccessibilityInfo;
use Phil\AccessibilityInfo\Exception\UnknownEntry;
use Phil\AccessibilityInfo\Internal\Text;
use Phil\AccessibilityInfo\View\Answer;

/**
 * The accessibility information of a venue or an event, always valid, modelled on what CAN-ASC-5.2.1:2026 (Accessible
 * Service Delivery) asks a service provider to publish: the layout and the way in, the toilets, the supports offered,
 * the emergency exits and alarms, who to contact, the welcome of support persons and service dogs, the disruptions,
 * and how to give feedback. Each piece may be missing while it is gathered; `gaps()` names what is still to publish.
 * No method reads the clock.
 */
final readonly class AccessibilityInfo
{
    public const int NAME = 200;

    public const int LAYOUT = 5000;

    public const int MAP = 255;

    public const int DESCRIPTION = 2000;

    public const int PROCEDURE = 5000;

    public const int PHOTOS = 50;

    public const int ENTRANCES = 50;

    public const int TOILETS = 100;

    public const int DISRUPTIONS = 100;

    /**
     * @param list<Photo>      $photos
     * @param list<Entrance>   $entrances
     * @param list<Toilet>     $toilets
     * @param list<Offer>      $offers
     * @param list<FireAlarm>  $fireAlarms
     * @param list<Disruption> $disruptions
     */
    private function __construct(
        public Subject $subject,
        public string $name,
        public Level $wheelchair,
        public ?string $layout,
        public ?string $map,
        public array $photos,
        public array $entrances,
        public array $toilets,
        public array $offers,
        public ?Sensory $sensory,
        public ?string $emergencyExits,
        public array $fireAlarms,
        public ?string $elevators,
        public ?Contact $contact,
        public ?Consultation $consultation,
        public ?bool $supportPersonsFree,
        public ?ServiceDogs $serviceDogs,
        public ?string $disruptionProcedure,
        public ?string $feedback,
        public array $disruptions,
    ) {
    }

    /**
     * @param ?string          $layout              the layout and how to find one's way, in words
     * @param ?string          $map                 the application's reference to a map, such as a path or a URL
     * @param list<Photo>      $photos
     * @param list<Entrance>   $entrances
     * @param list<Toilet>     $toilets
     * @param list<Offer>      $offers              one per feature
     * @param ?string          $emergencyExits      the way out in an emergency, and the help given to evacuate
     * @param list<FireAlarm>  $fireAlarms
     * @param ?string          $elevators           where they are, or that there are none
     * @param ?bool            $supportPersonsFree  whether a support person comes in at no charge and without proof of
     *                                              need (CAN-ASC-5.2.1, clause 14); null while unknown
     * @param ?string          $disruptionProcedure the steps followed when a feature is out of service (clause 11)
     * @param ?string          $feedback            how to give feedback on accessibility, and when it is answered
     *                                              (clause 17)
     * @param list<Disruption> $disruptions
     *
     * @throws InvalidAccessibilityInfo when a text breaks its rule, a list is too long, or an entry appears twice
     */
    public static function of(
        Subject $subject,
        string $name,
        Level $wheelchair,
        ?string $layout = null,
        ?string $map = null,
        array $photos = [],
        array $entrances = [],
        array $toilets = [],
        array $offers = [],
        ?Sensory $sensory = null,
        ?string $emergencyExits = null,
        array $fireAlarms = [],
        ?string $elevators = null,
        ?Contact $contact = null,
        ?Consultation $consultation = null,
        ?bool $supportPersonsFree = null,
        ?ServiceDogs $serviceDogs = null,
        ?string $disruptionProcedure = null,
        ?string $feedback = null,
        array $disruptions = [],
    ): self {
        self::unique(array_map(static fn (Photo $photo): string => $photo->reference, $photos), 'photo', self::PHOTOS);
        self::unique(array_map(static fn (Entrance $entrance): string => $entrance->id, $entrances), 'entrance', self::ENTRANCES);
        self::unique(array_map(static fn (Toilet $toilet): string => $toilet->id, $toilets), 'toilet', self::TOILETS);
        self::unique(array_map(static fn (Offer $offer): string => $offer->feature->value, $offers), 'offer');
        self::unique(array_map(static fn (FireAlarm $alarm): string => $alarm->value, $fireAlarms), 'fire alarm');
        self::unique(array_map(static fn (Disruption $disruption): string => $disruption->id, $disruptions), 'disruption', self::DISRUPTIONS);

        return new self(
            $subject,
            Text::line($name, 'name', self::NAME),
            $wheelchair,
            null === $layout ? null : Text::block($layout, 'layout', self::LAYOUT),
            null === $map ? null : Text::line($map, 'map', self::MAP),
            $photos,
            $entrances,
            $toilets,
            $offers,
            $sensory,
            null === $emergencyExits ? null : Text::block($emergencyExits, 'emergency exits', self::DESCRIPTION),
            $fireAlarms,
            null === $elevators ? null : Text::block($elevators, 'elevators', self::DESCRIPTION),
            $contact,
            $consultation,
            $supportPersonsFree,
            $serviceDogs,
            null === $disruptionProcedure ? null : Text::block($disruptionProcedure, 'disruption procedure', self::PROCEDURE),
            null === $feedback ? null : Text::block($feedback, 'feedback', self::DESCRIPTION),
            $disruptions,
        );
    }

    /**
     * What CAN-ASC-5.2.1:2026 asks to publish that the information does not hold yet, in the order of `Gap`.
     *
     * @return list<Gap>
     */
    public function gaps(): array
    {
        $missing = [
            Gap::Map->value => null === $this->map,
            Gap::Layout->value => null === $this->layout,
            Gap::Photos->value => [] === $this->photos,
            Gap::Entrances->value => [] === $this->entrances,
            Gap::EmergencyExits->value => null === $this->emergencyExits,
            Gap::FireAlarms->value => [] === $this->fireAlarms,
            Gap::Elevators->value => null === $this->elevators,
            Gap::Contact->value => !$this->contact instanceof Contact,
            Gap::Consultation->value => !$this->consultation instanceof Consultation,
            Gap::ServiceDogReliefArea->value => !$this->offer(Feature::ServiceDogReliefArea) instanceof Offer,
            Gap::DisruptionProcedure->value => null === $this->disruptionProcedure,
            Gap::SupportPersons->value => true !== $this->supportPersonsFree,
            Gap::ServiceDogs->value => !$this->serviceDogs instanceof ServiceDogs,
            Gap::Feedback->value => null === $this->feedback,
        ];

        return array_values(array_filter(Gap::cases(), static fn (Gap $gap): bool => $missing[$gap->value]));
    }

    public function isComplete(): bool
    {
        return [] === $this->gaps();
    }

    public function offer(Feature $feature): ?Offer
    {
        return array_find($this->offers, static fn (Offer $offer): bool => $feature === $offer->feature);
    }

    /**
     * @return list<Entrance>
     */
    public function stepFreeEntrances(): array
    {
        return array_values(array_filter($this->entrances, static fn (Entrance $entrance): bool => $entrance->isStepFree()));
    }

    /**
     * The disruptions under way or announced and not yet over, the soonest first.
     *
     * @return list<Disruption>
     */
    public function currentDisruptions(DateTimeImmutable $now): array
    {
        $current = array_filter($this->disruptions, static fn (Disruption $disruption): bool => $disruption->isCurrentAt($now));
        usort($current, static fn (Disruption $a, Disruption $b): int => $a->startsAt <=> $b->startsAt);

        return $current;
    }

    /**
     * What the information says about each need a visitor named, in their order. The needs are the visitor's own
     * data: the application keeps them only as long as the visit requires.
     *
     * @return list<Answer>
     */
    public function answer(Feature ...$needs): array
    {
        $answers = [];

        foreach ($needs as $need) {
            $answers[$need->value] = new Answer($need, $this->offer($need));
        }

        return array_values($answers);
    }

    /**
     * @throws InvalidAccessibilityInfo when the text breaks its rule
     */
    public function withName(string $name): self
    {
        return $this->rebuilt(['name' => $name]);
    }

    public function withWheelchair(Level $wheelchair): self
    {
        return $this->rebuilt(['wheelchair' => $wheelchair]);
    }

    /**
     * @throws InvalidAccessibilityInfo when a text breaks its rule
     */
    public function withLayout(?string $layout, ?string $map = null): self
    {
        return $this->rebuilt(['layout' => $layout, 'map' => $map]);
    }

    /**
     * Adds a photo, or replaces the one with its reference.
     *
     * @throws InvalidAccessibilityInfo when there would be too many photos
     */
    public function withPhoto(Photo $photo): self
    {
        return $this->rebuilt(['photos' => $this->put($this->photos, $photo, static fn (Photo $kept): bool => $kept->reference === $photo->reference)]);
    }

    /**
     * @throws UnknownEntry when no photo has this reference
     */
    public function withoutPhoto(string $reference): self
    {
        return $this->rebuilt(['photos' => $this->remove($this->photos, static fn (Photo $photo): bool => $photo->reference === $reference, 'photo', $reference)]);
    }

    /**
     * Adds an entrance, or replaces the one with its id.
     *
     * @throws InvalidAccessibilityInfo when there would be too many entrances
     */
    public function withEntrance(Entrance $entrance): self
    {
        return $this->rebuilt(['entrances' => $this->put($this->entrances, $entrance, static fn (Entrance $kept): bool => $kept->id === $entrance->id)]);
    }

    /**
     * @throws UnknownEntry when no entrance has this id
     */
    public function withoutEntrance(string $id): self
    {
        return $this->rebuilt(['entrances' => $this->remove($this->entrances, static fn (Entrance $entrance): bool => $entrance->id === $id, 'entrance', $id)]);
    }

    /**
     * Adds a toilet, or replaces the one with its id.
     *
     * @throws InvalidAccessibilityInfo when there would be too many toilets
     */
    public function withToilet(Toilet $toilet): self
    {
        return $this->rebuilt(['toilets' => $this->put($this->toilets, $toilet, static fn (Toilet $kept): bool => $kept->id === $toilet->id)]);
    }

    /**
     * @throws UnknownEntry when no toilet has this id
     */
    public function withoutToilet(string $id): self
    {
        return $this->rebuilt(['toilets' => $this->remove($this->toilets, static fn (Toilet $toilet): bool => $toilet->id === $id, 'toilet', $id)]);
    }

    /**
     * Adds an offer, or replaces the one of its feature.
     */
    public function withOffer(Offer $offer): self
    {
        return $this->rebuilt(['offers' => $this->put($this->offers, $offer, static fn (Offer $kept): bool => $kept->feature === $offer->feature)]);
    }

    /**
     * @throws UnknownEntry when the feature is not offered
     */
    public function withoutOffer(Feature $feature): self
    {
        return $this->rebuilt(['offers' => $this->remove($this->offers, static fn (Offer $offer): bool => $offer->feature === $feature, 'offer', $feature->value)]);
    }

    public function withSensory(?Sensory $sensory): self
    {
        return $this->rebuilt(['sensory' => $sensory]);
    }

    /**
     * @param ?string         $emergencyExits the way out in an emergency, and the help given to evacuate
     * @param list<FireAlarm> $fireAlarms
     * @param ?string         $elevators      where they are, or that there are none
     *
     * @throws InvalidAccessibilityInfo when a text breaks its rule, or an alarm appears twice
     */
    public function withEmergency(?string $emergencyExits, array $fireAlarms, ?string $elevators): self
    {
        return $this->rebuilt(['emergencyExits' => $emergencyExits, 'fireAlarms' => $fireAlarms, 'elevators' => $elevators]);
    }

    public function withContact(?Contact $contact): self
    {
        return $this->rebuilt(['contact' => $contact]);
    }

    public function withConsultation(?Consultation $consultation): self
    {
        return $this->rebuilt(['consultation' => $consultation]);
    }

    /**
     * @param bool $free whether a support person comes in at no charge and without proof of need
     */
    public function withSupportPersons(bool $free): self
    {
        return $this->rebuilt(['supportPersonsFree' => $free]);
    }

    public function withServiceDogs(?ServiceDogs $serviceDogs): self
    {
        return $this->rebuilt(['serviceDogs' => $serviceDogs]);
    }

    /**
     * @throws InvalidAccessibilityInfo when a text breaks its rule
     */
    public function withProcedures(?string $disruptionProcedure, ?string $feedback): self
    {
        return $this->rebuilt(['disruptionProcedure' => $disruptionProcedure, 'feedback' => $feedback]);
    }

    /**
     * Adds a disruption, or replaces the one with its id.
     *
     * @throws InvalidAccessibilityInfo when there would be too many disruptions
     */
    public function withDisruption(Disruption $disruption): self
    {
        return $this->rebuilt(['disruptions' => $this->put($this->disruptions, $disruption, static fn (Disruption $kept): bool => $kept->id === $disruption->id)]);
    }

    /**
     * @throws UnknownEntry when no disruption has this id
     */
    public function withoutDisruption(string $id): self
    {
        return $this->rebuilt(['disruptions' => $this->remove($this->disruptions, static fn (Disruption $disruption): bool => $disruption->id === $id, 'disruption', $id)]);
    }

    /**
     * @param array{subject?: Subject, name?: string, wheelchair?: Level, layout?: ?string, map?: ?string, photos?: list<Photo>, entrances?: list<Entrance>, toilets?: list<Toilet>, offers?: list<Offer>, sensory?: ?Sensory, emergencyExits?: ?string, fireAlarms?: list<FireAlarm>, elevators?: ?string, contact?: ?Contact, consultation?: ?Consultation, supportPersonsFree?: ?bool, serviceDogs?: ?ServiceDogs, disruptionProcedure?: ?string, feedback?: ?string, disruptions?: list<Disruption>} $changes
     */
    private function rebuilt(array $changes): self
    {
        // Through of(), so that each change follows the rules a new piece of information follows.
        return self::of(...[
            'subject' => $this->subject,
            'name' => $this->name,
            'wheelchair' => $this->wheelchair,
            'layout' => $this->layout,
            'map' => $this->map,
            'photos' => $this->photos,
            'entrances' => $this->entrances,
            'toilets' => $this->toilets,
            'offers' => $this->offers,
            'sensory' => $this->sensory,
            'emergencyExits' => $this->emergencyExits,
            'fireAlarms' => $this->fireAlarms,
            'elevators' => $this->elevators,
            'contact' => $this->contact,
            'consultation' => $this->consultation,
            'supportPersonsFree' => $this->supportPersonsFree,
            'serviceDogs' => $this->serviceDogs,
            'disruptionProcedure' => $this->disruptionProcedure,
            'feedback' => $this->feedback,
            'disruptions' => $this->disruptions,
            ...$changes,
        ]);
    }

    /**
     * @template T of object
     *
     * @param list<T>           $entries
     * @param T                 $entry
     * @param callable(T): bool $same
     *
     * @return list<T>
     */
    private function put(array $entries, object $entry, callable $same): array
    {
        foreach ($entries as $index => $kept) {
            if ($same($kept)) {
                $entries[$index] = $entry;

                return $entries;
            }
        }

        $entries[] = $entry;

        return $entries;
    }

    /**
     * @template T of object
     *
     * @param list<T>           $entries
     * @param callable(T): bool $named
     *
     * @return list<T>
     */
    private function remove(array $entries, callable $named, string $kind, string $id): array
    {
        $kept = array_values(array_filter($entries, static fn (object $entry): bool => !$named($entry)));

        if (\count($kept) === \count($entries)) {
            throw new UnknownEntry($kind, $id);
        }

        return $kept;
    }

    /**
     * @param list<string> $keys
     */
    private static function unique(array $keys, string $kind, ?int $max = null): void
    {
        if (null !== $max && \count($keys) > $max) {
            throw InvalidAccessibilityInfo::because(\sprintf('the information has more than %d %ss', $max, $kind));
        }

        foreach (array_count_values($keys) as $key => $count) {
            if ($count > 1) {
                throw InvalidAccessibilityInfo::because(\sprintf('the %s "%s" appears twice', $kind, $key));
            }
        }
    }
}
