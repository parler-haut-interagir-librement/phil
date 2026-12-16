<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain;

/**
 * A need a guest may declare, from a closed list and without its reason: the bundle keeps that a guest cannot sleep in
 * an upper bunk, never why (Loi 25, art. 4 and 5: only what the lodging needs).
 */
enum LodgingNeed: string
{
    case NoUpperBunk = 'no_upper_bunk';
    case GroundFloor = 'ground_floor';
    case StepFree = 'step_free';
    case PrivateBathroom = 'private_bathroom';
    case Quiet = 'quiet';

    /**
     * The room feature that meets the need, or null for the need a bed meets.
     */
    public function feature(): ?RoomFeature
    {
        return match ($this) {
            self::NoUpperBunk => null,
            self::GroundFloor => RoomFeature::GroundFloor,
            self::StepFree => RoomFeature::StepFree,
            self::PrivateBathroom => RoomFeature::PrivateBathroom,
            self::Quiet => RoomFeature::Quiet,
        };
    }

    /**
     * The needs in their declared order, each once.
     *
     * @param list<self> $needs
     *
     * @return list<self>
     */
    public static function sorted(array $needs): array
    {
        return array_values(array_filter(self::cases(), static fn (self $need): bool => \in_array($need, $needs, true)));
    }
}
