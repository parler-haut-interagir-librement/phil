# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| Point | How |
|---|---|
| Where programs, profiles, mentorships, meetings and notes are kept | Implement `Domain\Contract\ProgramRepositoryInterface`, `ProfileRepositoryInterface`, `MentorshipRepositoryInterface`, `MeetingRepositoryInterface` and `NoteRepositoryInterface` and alias them; `ProfileRepositoryInterface::exclusively()` must make the requests on one profile run one at a time, with the profile read again |
| Reacting to a change | Listen to the events of `Domain\Event`: book the meetings, send the reminders and the notifications, ask for the review on `MentorshipCompleted` |
| Who may act for whom | Check it before calling `Mentoring`: the service only checks that the person who acts is the mentor or the mentee |
| Rules of the application's own | Check them before `Mentoring::propose()`: a level, a department, a membership |
| What a program or a profile adds | The application's own tables, by the identifiers of the program and the profile |
| The words of the refusals | Translate `RefusalReason` by its value in the application's translations; `message()` gives the English |
| The capacity and the suggestions | The `max_mentees` and `max_suggestions` options |
| The clock | The `clock` service: the bundle never reads the time itself |
