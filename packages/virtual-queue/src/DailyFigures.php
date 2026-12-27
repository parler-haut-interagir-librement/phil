<?php

declare(strict_types=1);

namespace Phil\VirtualQueue;

use DateTimeZone;

/**
 * The figures of each day, over one or several lines: the share of no-shows and the waits as they were, to set the
 * return window and the seats from what happened.
 *
 * The wait of a ticket runs from the moment it joined to its call, or to its service without a call. A ticket put
 * back or that stepped back is left out of the waits: part of its wait is its visitor's own.
 */
final class DailyFigures
{
    public const array CSV_COLUMNS = ['day', 'joined', 'served', 'missed', 'left', 'missed_calls', 'steps_back', 'no_show_percent', 'average_wait_seconds', 'median_wait_seconds'];

    /**
     * @param iterable<Line> $lines    the lines to count together, such as those of one booth
     * @param DateTimeZone   $timeZone where the days start and end
     *
     * @return list<DayFigures> one for each day a ticket joined, in order
     */
    public static function of(iterable $lines, DateTimeZone $timeZone): array
    {
        $days = [];

        foreach ($lines as $line) {
            foreach ($line->tickets() as $ticket) {
                $days[$ticket->joinedAt->setTimezone($timeZone)->format('Y-m-d')][] = $ticket;
            }
        }

        ksort($days);
        $figures = [];

        foreach ($days as $day => $tickets) {
            $figures[] = self::day($day, $tickets);
        }

        return $figures;
    }

    /**
     * The figures as CSV (RFC 4180), with a header line; a figure that was not measured is empty. Every value is a
     * day or a number, so nothing needs quotes or can start a spreadsheet formula.
     *
     * @param iterable<DayFigures> $figures
     */
    public static function csv(iterable $figures): string
    {
        $csv = implode(',', self::CSV_COLUMNS)."\r\n";

        foreach ($figures as $day) {
            $share = $day->noShowShare();

            $csv .= implode(',', [
                $day->day,
                $day->joined,
                $day->served,
                $day->missed,
                $day->left,
                $day->missedCalls,
                $day->stepsBack,
                null === $share ? '' : \sprintf('%.1F', $share * 100),
                $day->averageWait,
                $day->medianWait,
            ])."\r\n";
        }

        return $csv;
    }

    /**
     * @param non-empty-list<Ticket> $tickets
     */
    private static function day(string $day, array $tickets): DayFigures
    {
        $counts = array_count_values(array_map(static fn (Ticket $ticket): string => $ticket->status->value, $tickets));
        $requeues = 0;
        $stepsBack = 0;
        $waits = [];

        foreach ($tickets as $ticket) {
            $requeues += $ticket->requeues;
            $stepsBack += $ticket->stepsBack;
            $turn = $ticket->calledAt ?? (TicketStatus::Served === $ticket->status ? $ticket->endedAt : null);

            if (null !== $turn && 0 === $ticket->requeues && 0 === $ticket->stepsBack) {
                $waits[] = $turn->getTimestamp() - $ticket->joinedAt->getTimestamp();
            }
        }

        sort($waits);
        $measured = \count($waits);
        $missed = $counts[TicketStatus::Missed->value] ?? 0;

        return new DayFigures(
            $day,
            \count($tickets),
            $counts[TicketStatus::Served->value] ?? 0,
            $missed,
            $counts[TicketStatus::Left->value] ?? 0,
            $requeues + $missed,
            $stepsBack,
            0 === $measured ? null : (int) round(array_sum($waits) / $measured),
            0 === $measured ? null : $waits[intdiv($measured - 1, 2)],
        );
    }
}
