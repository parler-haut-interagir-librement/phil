<?php

declare(strict_types=1);

namespace Phil\SecretSanta\Tests\Benchmark;

use Phil\SecretSanta\Constraints;
use Phil\SecretSanta\CyclePolicy;
use Phil\SecretSanta\Draw;
use Phil\SecretSanta\Drawer;
use Phil\SecretSanta\JsonCodec;
use Phil\SecretSanta\Repairer;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * The hot paths of a large exchange: a thousand participants in households of four, the most one draw holds; the same
 * thousand with half of them in one group, where every shuffle fails and the matching and the joining of loops do the
 * work; a withdrawal mended; and a stored draw of a thousand decoded.
 */
final readonly class DrawerBench
{
    private Drawer $drawer;

    /** @var list<string> */
    private array $participants;

    private Constraints $households;

    private Constraints $halves;

    private Draw $draw;

    private string $encoded;

    public function __construct()
    {
        $this->drawer = new Drawer();
        $this->participants = array_map(static fn (int $i): string => 'member-'.$i, range(0, Draw::MAX_PARTICIPANTS - 1));
        $this->households = Constraints::none()->keepApartAll(array_chunk($this->participants, 4));
        $this->halves = Constraints::none()->keepApart(...\array_slice($this->participants, 0, Draw::MAX_PARTICIPANTS / 2));
        $this->draw = $this->drawer->draw($this->participants, $this->households, CyclePolicy::SingleCycle, new Randomizer(new Mt19937(1)));
        $this->encoded = new JsonCodec()->encodeDraw($this->draw);
    }

    public function benchDrawAThousandInHouseholds(): int
    {
        return \count($this->drawer->draw($this->participants, $this->households, CyclePolicy::SingleCycle, new Randomizer(new Mt19937(2))));
    }

    public function benchDrawAThousandWithHalfInOneGroup(): int
    {
        return \count($this->drawer->draw($this->participants, $this->halves, CyclePolicy::SingleCycle, new Randomizer(new Mt19937(3))));
    }

    public function benchMendAWithdrawal(): int
    {
        return \count(new Repairer()->withdraw($this->draw, 'member-500', $this->households, CyclePolicy::SingleCycle, new Randomizer(new Mt19937(4)))->changedGivers);
    }

    public function benchDecodeAThousand(): int
    {
        return \count(new JsonCodec()->decodeDraw($this->encoded));
    }
}
