# Mentorships

`Phil\MentoringBundle\Application\Mentoring` is the one service an application calls. Each method takes identifiers
— of a program, a profile, a mentorship, and of the person who acts — and returns the entity it read or changed.

## Programs and profiles

A program is the circle in which people are matched: a cohort, a department, a community. What it adds — a
description, dates, who may join — stays in the application's tables, by the program's identifier.

```php
$program = $mentoring->createProgram('Newcomers 2027');

$mentoring->declare($program->id, 'account-17', Role::Mentor, ['php', 'public-speaking'], ['en', 'fr'], capacity: 2);
$mentoring->declare($program->id, 'account-42', Role::Mentee, ['public-speaking'], ['fr']);
```

A person declares a profile per role and per program, and may hold one of each role. Declaring again replaces the
criteria of the same profile. The person is an identifier the application gives — an account, a member —, never a name:
one that looks like an e-mail address is refused.

| Criterion | Form | Bounds |
|---|---|---|
| Topics | Lowercase keys of letters, digits and hyphens: `php`, `public-speaking` | At most 20, each at most 64 characters |
| Languages | ISO 639 codes of two or three letters: `en`, `fr` | At most 10 |
| Capacity | The mentorships a mentor holds at once | 1 to `max_mentees`; always 1 for a mentee |

Topics and languages are trimmed, lowercased, kept once each and sorted. `open($profileId, false)` closes a profile:
it is no longer suggested nor proposed, and its mentorships go on.

## Suggestions

`suggest($programId, $mentee, $limit)` ranks the program's open mentors for a mentee who declared a mentee profile.
A mentor is suggested when:

- they are someone other than the mentee, and have a place left;
- they share a language with the mentee, when both declared languages;
- they share a topic with the mentee, when the mentee declared topics;
- they hold no proposed or active mentorship with the mentee already.

The mentors who share the most topics come first; then those who hold the fewest mentorships; then by identifier, so
that the order is the same from one call to the next. Each `Suggestion` carries the mentor's profile, the topics and
the languages they share with the mentee, the mentorships they hold and `freePlaces()`. The reasons are there to show:
the bundle never ranks on anything a person did not declare.

## Proposals and acceptance

```php
$mentorship = $mentoring->propose($program->id, 'account-17', 'account-42', proposedBy: 'account-42');
$mentoring->accept($mentorship->id, 'account-17');
```

A proposal needs the mentor's and the mentee's profiles in the program. It runs under the lock of the mentee's
profile, then the mentor's: it reads the mentorships each holds, decides and saves before another proposal on either
reads anything. It is refused, with a `MentoringRefused` whose `reason` says why, when:

| `RefusalReason` | When |
|---|---|
| `NoMenteeProfile` | The mentee declared no mentee profile in the program |
| `NoMentorProfile` | The mentor declared no mentor profile in the program |
| `MenteeTaken` | The mentee holds a proposed or active mentorship with another mentor in the program |
| `MentorClosed` | The mentor's profile is closed |
| `MentorFull` | The mentor holds as many proposed and active mentorships as their capacity |

Proposing a pair that holds a proposed or active mentorship gives it back, unchanged. A proposal made by one of the
two people counts as their acceptance; the application proposing for them passes no `proposedBy`. The mentorship
starts with the second acceptance; until then either person may `decline()` it, which frees the mentor's place.

## The agreement

```php
$mentoring->agree($mentorship->id, 'account-42', ['Give a lightning talk', 'Ship a package'], frequencyDays: 14, endsOn: new DateTimeImmutable('2027-06-30'));
$mentoring->reachGoal($mentorship->id, 'account-42', 0);
```

The agreement of a proposed or active mentorship holds its goals in order, how often the two people meet (1 to 365
days) and when it ends, in the future. Setting it again keeps the moment each goal kept under the same title was
reached. `reachGoal()` marks a goal of an active mentorship reached, at a moment kept in UTC; a goal reached already
is left as it was.

## Meetings

```php
$mentoring->recordMeeting($mentorship->id, 'account-17', $startsAt, $endsAt);
$mentoring->nextMeetingDue($mentorship->id); // the end of the last meeting plus the agreed days
```

A meeting of an active mentorship is recorded once it is over, and lasts at most 24 hours. `nextMeetingDue()` gives
the agreed number of days after the end of the last meeting, or after the start when none was held; null when the
mentorship is not active or sets no frequency. Booking the meeting beforehand, in a calendar or a reservation system,
is the application's part. `meetings()` lists them, the most recent first.

## Notes

```php
$mentoring->addNote($mentorship->id, 'account-17', 'Outline by Friday.', Visibility::Shared);
$mentoring->addNote($mentorship->id, 'account-42', 'Practise in front of a mirror.'); // private
$mentoring->notes($mentorship->id, 'account-42');
```

Either person writes notes of 1 to 10,000 characters on a mentorship, open or closed. A note is private by default:
its author alone reads it. A shared note is read by both. `notes()` returns what the given person reads — their notes
and the other's shared ones —, the most recent first; the query itself leaves out the other's private notes.

## Closing a mentorship

`complete()` ends an active mentorship; `MentorshipCompleted` is the moment to ask both people for their review, by
a survey or a form of the application. `withdraw()` takes a proposal back or stops an active mentorship early. A
closed mentorship keeps its agreement, meetings and notes.

## Who may act

Every method on a mentorship takes the person who acts, and refuses anyone but its mentor or mentee with
`MentoringRefused` and the reason `NotAParticipant`. Whether a person may act for another — a coordinator, an
administrator — is the application's decision, made before it calls the service.

Two changes to one mentorship at the same moment are caught by its version: the second fails with Doctrine's
`OptimisticLockException`, to be tried again.

## Forgetting a person

`forget($participant)` withdraws all the person's proposed and active mentorships, removes the notes they wrote and their
profiles. Their closed mentorships stay, under the identifier the application gave, for its records.

`export($participant)` gives their profiles, all their mentorships — the role, the status, the goals, the time between
two meetings and the dates, without the other person's name —, the meetings of these, and the notes they wrote, never
those of the other person. A meeting and a note name their mentorship by its `id`.

With phil/privacy-bundle installed, `MentoringPrivacy` does both in a person's access and erasure requests, as the
module `mentoring`, with nothing to configure. The report says that the mentorships and their meetings survive: the
privacy policy of the site says so too.

## Events

| Event | When | Carries |
|---|---|---|
| `MentorshipProposed` | A mentorship is proposed | `mentorshipId`, `programId` |
| `MentorshipStarted` | The second person accepts | `mentorshipId` |
| `MentorshipDeclined` | A proposal is declined | `mentorshipId` |
| `GoalReached` | A goal is marked reached | `mentorshipId`, `goal` |
| `MeetingRecorded` | A meeting is recorded | `meetingId`, `mentorshipId` |
| `SharedNoteAdded` | A shared note is written; a private one sends nothing | `noteId`, `mentorshipId` |
| `MentorshipCompleted` | A mentorship is completed | `mentorshipId` |
| `MentorshipWithdrawn` | A mentorship is withdrawn | `mentorshipId` |

Each goes out once the change is saved, through the `event_dispatcher` service, and carries identifiers only: a
listener reads the rest from the service.
