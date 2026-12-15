<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfo;

/**
 * A support or a facility a venue or an event offers. The values are stable keys, to translate in the application;
 * `label()` is the English name published as a schema.org `amenityFeature`.
 */
enum Feature: string
{
    case StepFreeRoute = 'step-free-route';
    case AccessibleParking = 'accessible-parking';
    case AccessibleSeating = 'accessible-seating';
    case RestSeating = 'rest-seating';
    case AccessibleQueue = 'accessible-queue';
    case AccessibleSelfService = 'accessible-self-service';
    case WheelchairLoan = 'wheelchair-loan';
    case ChargingStation = 'charging-station';
    case HearingLoop = 'hearing-loop';
    case AmericanSignLanguage = 'asl';
    case QuebecSignLanguage = 'lsq';
    case Intervenor = 'intervenor';
    case Captioning = 'captioning';
    case AudioDescription = 'audio-description';
    case LargePrint = 'large-print';
    case Braille = 'braille';
    case PlainLanguage = 'plain-language';
    case QuietRoom = 'quiet-room';
    case SensoryKit = 'sensory-kit';
    case RelaxedSession = 'relaxed-session';
    case ServiceDogReliefArea = 'service-dog-relief-area';

    public function label(): string
    {
        return match ($this) {
            self::StepFreeRoute => 'Step-free route',
            self::AccessibleParking => 'Accessible parking',
            self::AccessibleSeating => 'Accessible seating',
            self::RestSeating => 'Rest seating',
            self::AccessibleQueue => 'Accessible queue and waiting area',
            self::AccessibleSelfService => 'Accessible self-service devices',
            self::WheelchairLoan => 'Wheelchair loan',
            self::ChargingStation => 'Mobility device charging',
            self::HearingLoop => 'Hearing loop',
            self::AmericanSignLanguage => 'American Sign Language interpretation',
            self::QuebecSignLanguage => 'Quebec Sign Language interpretation',
            self::Intervenor => 'Intervenor services',
            self::Captioning => 'Real-time captioning',
            self::AudioDescription => 'Audio description',
            self::LargePrint => 'Large print',
            self::Braille => 'Braille',
            self::PlainLanguage => 'Plain language',
            self::QuietRoom => 'Quiet room',
            self::SensoryKit => 'Sensory kit',
            self::RelaxedSession => 'Relaxed session',
            self::ServiceDogReliefArea => 'Service dog relief area',
        };
    }
}
