# Figures by day

`DailyFigures::of()` reads the lines an application keeps and gives one `DayFigures` for each day a ticket joined, in
order, to set the return window and the seats of a call from what happened.

```php
use Phil\VirtualQueue\DailyFigures;

$figures = DailyFigures::of($linesOfTheBooth, new DateTimeZone('America/Toronto'));

$figures[0]->day;             // '2026-12-26'
$figures[0]->noShowShare();   // 0.12
$figures[0]->medianWait;      // 840, in seconds
```

The days are those of the time zone given, and a ticket counts on the day it joined, whenever it ended.

| Figure | Counts |
|---|---|
| `joined` | The tickets given. |
| `served`, `missed`, `left` | The tickets by how they ended. A ticket still waiting or called is in `joined` only. |
| `missedCalls` | The calls nobody came to, those of the tickets put back since included. |
| `stepsBack` | The times a visitor stepped back to get more time. |
| `noShowShare()` | The tickets missed among those served or missed, from 0 to 1; null when there are none. |
| `averageWait`, `medianWait` | The seconds from joining to the call, or to the service without a call; null when none was measured. |

A ticket put back or that stepped back is left out of the waits: part of its wait is its visitor's own.

Many missed calls and few missed tickets say that visitors come, but late: a longer return window suits them. Many
missed tickets say that they gave up: a shorter wait, or more reminders.

## The export

`DailyFigures::csv($figures)` gives the figures as CSV, one line per day under a header:

```text
day,joined,served,missed,left,missed_calls,steps_back,no_show_percent,average_wait_seconds,median_wait_seconds
2026-12-26,412,344,47,18,61,23,12.0,905,840
```

A figure that was not measured is empty. The application serves the text as `text/csv; charset=UTF-8`, to the staff
only.

## Privacy

The figures hold no identifier, no code and no time of day. On a day with one or two tickets, a wait is still that of a
person someone may have seen in line: publish such days grouped, or not at all. The figures may be kept after the lines
they come from are erased.
