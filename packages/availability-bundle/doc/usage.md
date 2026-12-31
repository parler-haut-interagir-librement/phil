# Usage

## An absence

The form asks who or what is away, from which day to which day, the last one included. A time is optional: without one, the
day counts whole. The times are on the clock of the resource, which the page names.

From the code:

```php
use Phil\Availability\AbsenceReason;
use Phil\Availability\CalendarDays;
use Phil\AvailabilityBundle\Application\AbsenceDraft;
use Phil\AvailabilityBundle\Application\Absences;

$recorded = $absences->record(new AbsenceDraft(
    $resource->id,
    CalendarDays::interval('2027-07-19', '2027-07-30', $resource->timezone()),
    AbsenceReason::Vacation,
    publicNote: 'Back on August 2.',
    forwardTo: $replacement->id,
));

$recorded->alert?->bookingIds();
$recorded->leadsNowhere();
```

`record()` waits for the reservations of the same resource being made at that moment. None slips between the absence and the
list of those to move.

What an absence does:

- **Every new reservation that touches it is refused**, from a page, an API or a command, since `phil/reservation-bundle`
  itself asks. Its free slots leave it out too.
- **The reservations already made stay.** The page of the absence lists them, and `ReservationsOverlapped` names them once.
  Move or cancel them yourself. A hold that is still valid can be confirmed.
- **It closes the whole resource**, whatever its capacity. An absence of 2 of the 5 tents is not in this version.
- Changing the quantity or the time of an accepted reservation asks again, and is refused if it stays within the absence.
  Cancelling it always works.

Two people who change the same absence at once: the second is told, and sees the absence as it now stands.

## The replacement

The replacement is another resource. Its name is given to the visitor when it can take the same request: same time, same
quantity. When it is away too, the replacement of the replacement is tried. When nobody can take the request, no name is
given, and the page of the absence warns about it.

The visitor is told a name; **no reservation is transferred**.

## The special dates

They replace the hours of the week, and open a holiday. An empty list closes the day.

```php
$specialDates->set($resource->id, '2027-12-24', '2027-12-24', [[9 * 60, 12 * 60]]);
$specialDates->set($resource->id, '2027-12-27', '2027-12-31', []);
$specialDates->remove($resource->id, '2027-12-24');
```

At most 366 days are set at once. A range such as 20:00-02:00 ends the next day.

## The holidays

On the page of each resource, choose the calendars it follows, and write the holidays it works on, one a line.

A feed is read once a day. When it fails, its last holidays are kept, the page says since when, and it is read again an hour
later. When what was kept is damaged, the page says so in bold, the other calendars go on, and this one starts again at its
next reading. Only whole-day events are holidays.

A time before the year 1001 or after 9997 is never open, whatever the hours: it is a mistake in a form.

## What a visitor reads

On the pages of `phil/booking-bundle`, the note, the replacement and the holidays appear on their own. When the public note
and the sentence about the replacement make more than 500 characters together, only the note is shown.

On your own page, after a refusal:

```twig
{% set notice = availability_notice(resource.id, from, until) %}
{% if notice is not null %}
    {{ include('@PhilAvailability/_notice.html.twig', {notice: notice, zone: resource.timezone}, with_context: false) }}
{% endif %}
```
