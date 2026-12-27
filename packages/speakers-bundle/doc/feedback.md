# Feedback

With `feedback.key`, an attendee rates a published talk from 1 to 5 and may leave a comment, from the end of the talk
until `feedback.window` later. Each person has one feedback per talk, which they may change meanwhile.

```php
$feedbacks->give($talk->id, $attendeeId, 5, 'Clear and lively.');
$feedbacks->give($talk->id, $attendeeId, 4, 'Clear and lively.', signature: 'Zoé'); // takes its place, signed
```

The page `phil_speakers_feedback` does the same for the user signed in; an `AttendeeIdentity` of yours recognises them
otherwise, by a ticket for instance. With an `AttendeeDirectory`, only those registered to the talk are heard.

Each person sends so many forms in a while, `rate_limit.feedback`; past it, the page asks to wait.

## What stays anonymous

The speakers read the mean, the comments, and a name only when the attendee typed one. They see neither when each
feedback came nor its author, and the order says nothing of it. In a small room, a comment may still give its author
away.

The table keeps no identifier: the author is a hash under `feedback.key`, different for each talk. Whoever holds the key
and the list of the attendees can still find who wrote what: this is what lets a person change, export or erase their
own feedback.

An erasure of `phil/privacy-bundle` finds the feedback of a person by the value of its data subject: have your
`AttendeeIdentity` give that same value. The user signed in is known by `getUserIdentifier()`, often an address, which
is not the account's identifier.
