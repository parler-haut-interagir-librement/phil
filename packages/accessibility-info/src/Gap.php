<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

/**
 * Something CAN-ASC-5.2.1:2026 asks a service provider to publish that the information does not hold yet. The clause
 * and the reference are the standard's own numbering, so that an organiser reads the requirement at its source.
 */
enum Gap: string
{
    case Map = 'map';
    case Layout = 'layout';
    case Photos = 'photos';
    case Entrances = 'entrances';
    case EmergencyExits = 'emergency-exits';
    case FireAlarms = 'fire-alarms';
    case Elevators = 'elevators';
    case Contact = 'contact';
    case Consultation = 'consultation';
    case ServiceDogReliefArea = 'service-dog-relief-area';
    case DisruptionProcedure = 'disruption-procedure';
    case SupportPersons = 'support-persons';
    case ServiceDogs = 'service-dogs';
    case Feedback = 'feedback';

    public function clause(): int
    {
        return match ($this) {
            self::DisruptionProcedure => 11,
            self::SupportPersons => 14,
            self::ServiceDogs => 15,
            self::Feedback => 17,
            default => 13,
        };
    }

    /**
     * The subclause and item that ask for the piece, as the full text of the standard numbers them.
     */
    public function reference(): string
    {
        return match ($this) {
            self::Map, self::Layout => '13.2 a) i',
            self::Photos, self::Entrances => '13.2 a) ii',
            self::EmergencyExits, self::FireAlarms, self::Elevators => '13.2 a) iii',
            self::Contact => '13.2 a) iv',
            self::Consultation => '13.2 b) i',
            self::ServiceDogReliefArea => '13.5',
            self::DisruptionProcedure => '11.5.1',
            self::SupportPersons => '14.1',
            self::ServiceDogs => '15.1',
            self::Feedback => '17',
        };
    }
}
