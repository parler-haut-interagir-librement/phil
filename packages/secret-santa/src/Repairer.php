<?php

declare(strict_types=1);

namespace Phil\SecretSanta;

use Phil\SecretSanta\Exception\InvalidInput;
use Phil\SecretSanta\Exception\NoValidDraw;
use Random\Engine\Secure;
use Random\Randomizer;

/**
 * Mends a draw after a withdrawal or a late arrival, changing as few gifts as the rules allow, so that only the givers
 * concerned learn a new name and everybody else keeps theirs.
 *
 * A withdrawal is mended by the first of these that the rules allow:
 *
 * 1. the giver of the person who left gives to that person's receiver: one giver told;
 * 2. when the two gave to each other, the giver left alone slips between two others of the draw: two givers told;
 * 3. another participant moves between that giver and that receiver, their own giver taking their receiver: three
 *    givers told;
 * 4. unless a single loop is required, that giver and another giver swap receivers: two givers told, the loop split in
 *    two.
 *
 * A late arrival slips between a giver and their receiver: the arrival and that giver are told. The first and third
 * kinds of withdrawal and every arrival keep the number of loops, so a single loop stays single; the second joins the
 * giver left alone to another loop. Candidates are tried in a shuffled order, so the repair reveals nothing about the
 * rest of the draw. When nothing small works, `NoValidDraw` asks for a new draw.
 *
 * The repairer keeps no state between two calls.
 */
final readonly class Repairer
{
    /**
     * @param Randomizer|null $randomizer the system's secure source when null
     */
    public function withdraw(
        Draw $draw,
        string $participant,
        ?Constraints $constraints = null,
        CyclePolicy $policy = CyclePolicy::PreferSingleCycle,
        ?Randomizer $randomizer = null,
    ): Repair {
        $constraints ??= Constraints::none();
        $randomizer ??= new Randomizer(new Secure());
        $giver = $draw->giverOf($participant);
        $receiver = $draw->receiverOf($participant);
        $receivers = [];

        foreach ($draw->pairs() as $pair) {
            if ($pair->giver !== $participant) {
                $receivers[$pair->giver] = $pair->receiver;
            }
        }

        $others = [];

        foreach ($randomizer->shuffleArray($draw->participants()) as $other) {
            if (!\in_array($other, [$participant, $giver, $receiver], true)) {
                $others[] = $other;
            }
        }

        $repair = $giver === $receiver
            ? $this->slipIn($receivers, $giver, $others, $constraints)
            : $this->bridge($receivers, $giver, $receiver, $constraints)
                ?? $this->moveBetween($draw, $receivers, $giver, $receiver, $others, $constraints)
                ?? (CyclePolicy::SingleCycle === $policy ? null : $this->swap($receivers, $giver, $receiver, $others, $constraints));

        return $repair ?? throw NoValidDraw::noRepair($participant);
    }

    /**
     * The giver left alone, after a withdrawal from two people giving to each other, slips between another giver and
     * their receiver.
     *
     * @param array<array-key, string> $receivers
     * @param list<string>             $others
     */
    private function slipIn(array $receivers, string $giver, array $others, Constraints $constraints): ?Repair
    {
        foreach ($others as $before) {
            $after = $receivers[$before];

            if ($constraints->allows($before, $giver) && $constraints->allows($giver, $after)) {
                $receivers[$before] = $giver;
                $receivers[$giver] = $after;

                return self::repair($receivers, [$before, $giver]);
            }
        }

        return null;
    }

    /**
     * @param array<array-key, string> $receivers
     */
    private function bridge(array $receivers, string $giver, string $receiver, Constraints $constraints): ?Repair
    {
        if (!$constraints->allows($giver, $receiver)) {
            return null;
        }

        $receivers[$giver] = $receiver;

        return self::repair($receivers, [$giver]);
    }

    /**
     * Another participant moves between the giver and the receiver; their own giver takes their receiver.
     *
     * @param array<array-key, string> $receivers
     * @param list<string>             $others
     */
    private function moveBetween(Draw $draw, array $receivers, string $giver, string $receiver, array $others, Constraints $constraints): ?Repair
    {
        foreach ($others as $moved) {
            $before = $draw->giverOf($moved);
            $after = $receivers[$moved];

            if ($constraints->allows($giver, $moved) && $constraints->allows($moved, $receiver) && $constraints->allows($before, $after)) {
                $receivers[$before] = $after;
                $receivers[$giver] = $moved;
                $receivers[$moved] = $receiver;

                return self::repair($receivers, [$before, $giver, $moved]);
            }
        }

        return null;
    }

    /**
     * The giver and another giver swap receivers.
     *
     * @param array<array-key, string> $receivers
     * @param list<string>             $others
     */
    private function swap(array $receivers, string $giver, string $receiver, array $others, Constraints $constraints): ?Repair
    {
        foreach ($others as $other) {
            $theirs = $receivers[$other];

            if ($constraints->allows($giver, $theirs) && $constraints->allows($other, $receiver)) {
                $receivers[$giver] = $theirs;
                $receivers[$other] = $receiver;

                return self::repair($receivers, [$giver, $other]);
            }
        }

        return null;
    }

    /**
     * @param Randomizer|null $randomizer the system's secure source when null
     */
    public function join(
        Draw $draw,
        string $participant,
        ?Constraints $constraints = null,
        ?Randomizer $randomizer = null,
    ): Repair {
        Identifier::check($participant);

        if ($draw->has($participant)) {
            throw InvalidInput::because('This participant is already in the draw.');
        }

        if (\count($draw) >= Draw::MAX_PARTICIPANTS) {
            throw InvalidInput::because(\sprintf('A draw holds at most %d participants.', Draw::MAX_PARTICIPANTS));
        }

        $constraints ??= Constraints::none();
        $randomizer ??= new Randomizer(new Secure());
        $receivers = [];

        foreach ($draw->pairs() as $pair) {
            $receivers[$pair->giver] = $pair->receiver;
        }

        foreach ($randomizer->shuffleArray($draw->participants()) as $before) {
            $after = $receivers[$before];

            if ($constraints->allows($before, $participant) && $constraints->allows($participant, $after)) {
                $receivers[$before] = $participant;
                $receivers[$participant] = $after;

                return $this->repair($receivers, [$before, $participant]);
            }
        }

        throw NoValidDraw::noRepair($participant);
    }

    /**
     * @param array<array-key, string> $receivers
     * @param list<string>             $changed
     */
    private function repair(array $receivers, array $changed): Repair
    {
        sort($changed, \SORT_STRING);

        return new Repair(new Draw($receivers), $changed);
    }
}
