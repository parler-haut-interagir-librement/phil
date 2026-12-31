# Privacy

The reason of an absence can be about someone's health. The form says that nothing requires to give it, and "Not specified" is
the default.

## Who reads what

| | Visitor | Manager | The person away |
|---|---|---|---|
| The dates | Yes, once a request is refused | Yes | Yes |
| The reason, "show" unchecked | No | No: the page says "Not shown" | Yes |
| The reason, "show" checked | Yes | Yes | Yes |
| The public note | Yes | Yes | Yes |
| The private note | No | Yes | Yes |
| The name of the replacement | Yes, when it is free | Yes | Yes |

A manager who changes an absence whose reason is hidden leaves the reason as it is; given to another
resource, the absence loses it. Whoever records an absence for someone
else chooses its reason at that moment, and does not read it afterwards.

The events hold identifiers only: no reason and no note. The views of `phil/calendar-bundle` show the name of the resource
alone. Every page is sent with `Cache-Control: no-store`.

## How long

An absence is deleted 90 days after its end, or after `retention_days`. A special date too, 90 days after its day. This needs
the schedule or the cron job of [Installation](installation.md).

## The export and the erasure

With `phil/privacy-bundle`, the export of a person holds the absences and the special dates of the resources linked to their
account. The erasure deletes the absences, takes the person off as a replacement, and cuts the link to the account. The
special dates stay: they are the hours of the resource. The resource itself, with its name, belongs to
`phil/reservation-bundle`.

The subject is the user identifier written on the page of the resource.
