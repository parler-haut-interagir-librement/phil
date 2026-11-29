<?php

declare(strict_types=1);

namespace Phil\VirtualQueue\Tests\Benchmark;

use DateTimeImmutable;
use Phil\VirtualQueue\Line;
use Phil\VirtualQueue\LineCodec;
use Phil\VirtualQueue\QueuePolicy;

/**
 * The hot paths of a busy day: a line of 5,000 tickets, a fifth of them served, decoded from its stored JSON, a
 * waiting ticket's estimate read, the reminders due found, the next parties called and the line encoded back, as one
 * request of the staff or of a visitor's phone does.
 */
final readonly class VirtualQueueBench
{
    private string $encoded;

    private LineCodec $codec;

    private DateTimeImmutable $now;

    public function __construct()
    {
        $line = new Line(new QueuePolicy(capacity: 5_000, reminderPositions: 10, groupSize: 500));
        $start = 1_800_000_000;

        for ($i = 1; $i <= 5_000; ++$i) {
            $line->join('t'.$i, 1 + $i % 4, new DateTimeImmutable('@'.($start + $i)));
        }

        for ($i = 1; $i <= 1_000; ++$i) {
            $line->serve('t'.$i, new DateTimeImmutable('@'.($start + 5_000 + $i * 6)));

            if (0 === $i % 500) {
                $line->openNextGroup();
            }
        }

        $this->codec = new LineCodec();
        $this->encoded = $this->codec->encode($line);
        $this->now = new DateTimeImmutable('@'.($start + 11_000));
    }

    public function benchDecode(): int
    {
        return $this->codec->decode($this->encoded)->version();
    }

    public function benchEstimateTheLastTicket(): int
    {
        return $this->codec->decode($this->encoded)->estimate('t5000', $this->now)->seconds;
    }

    public function benchDueReminders(): int
    {
        return \count($this->codec->decode($this->encoded)->dueReminders($this->now));
    }

    public function benchCallAndSave(): int
    {
        $line = $this->codec->decode($this->encoded);
        $line->expire($this->now);
        $line->callNext(8, $this->now, true);

        return \strlen($this->codec->encode($line));
    }
}
