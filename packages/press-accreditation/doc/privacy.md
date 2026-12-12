# Privacy

A request is personal data: a name, the outlet a person works for, their published work. The library collects only
what accreditation needs, shows each reader only their part, and keeps it no longer than the event needs (Loi 25,
art. 5 and 23).

## What is asked

A person shows links to work already public, as many as the `AccreditationPolicy` asks: never an identity document,
a press card scan or a date of birth. The library has no free text: the roles, the media and the reasons are closed
lists. A person and a reviewer are named by the application's opaque ids, never by an e-mail address.

The links are read by the reviewer and dropped at the decision: the trail keeps who decided, when and why, not the
evidence. An appeal shows them again.

## Who reads what

| View | Method | Who reads it | What it shows |
|---|---|---|---|
| Review queue | `PressDesk::reviewQueue()` | The reviewers | Each pending request, with its links. |
| Badges | `PressDesk::badges()` | The badge printer, the door | Number, name, outlet and role of each accredited person. |
| Access | `PressDesk::hasAccess()` | The press kit, the press areas | Yes or no. |
| Counts | `PressDesk::counts()` | The organiser | Requests at each status. |
| Coverage | `PressDesk::$coverage` | The organiser, the public | Outlet, link and medium of each piece. |

Which reader gets which view is the application's call, with its own access rules.

## The purge after the event

`isDueForPurge()` tells whether a day is the set number of days after the last day of the event, or later — 30 by
default; the day is read where it was given. `purged()` returns the desk without a single request: the policy, the
coverage and the count of badges issued stay. The application runs both on its schedule and stores the result.

## Export and erasure

`request()` gives a person's request and its trail, to show or export on their request. `withoutRequest()` removes
it; a person without one leaves the desk as it is, so that an erasure runs again safely. The coverage of their outlet
stays: it is public and names no one.
