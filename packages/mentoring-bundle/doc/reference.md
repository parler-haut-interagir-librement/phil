# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Phil\MentoringBundle\PhilMentoringBundle` | The bundle: its configuration `phil_mentoring`, its services and its Doctrine mapping. |
| `Application\Mentoring` | The service: programs, profiles, suggestions, proposals, agreements, meetings, notes, closing and forgetting. |
| `Application\Matcher` | Ranks mentors for a mentee by their declared criteria. |
| `Application\Suggestion` | A mentor suggested, with the topics and languages shared, the load and the places left. |
| `Application\Exception\MentoringRefused` | A request the rules refuse, with its `RefusalReason`. |
| `Application\Exception\NotFound` | A program, a profile or a mentorship that does not exist. |
| `Domain\Model\Program` | A mentoring program. |
| `Domain\Model\Profile` | A person's declared criteria in a program, as mentor or mentee. |
| `Domain\Model\Mentorship` | A mentor and a mentee: proposal, acceptance, agreement, closing. |
| `Domain\Model\Meeting` | A meeting held. |
| `Domain\Model\Note` | A note, shared or private. |
| `Domain\Model\Participant` | The checks of a person's identifier. |
| `Domain\Status\Role` | Mentor or mentee. |
| `Domain\Status\MentorshipStatus` | Proposed, active, completed, withdrawn or declined. |
| `Domain\Status\Visibility` | Shared or private. |
| `Domain\Status\RefusalReason` | Why a request is refused. |
| `Domain\Exception\InvalidMentoring` | A value out of bounds, or a change the state does not allow. |
| `Domain\Contract\*RepositoryInterface` | The ports where the entities are kept. |
| `Domain\Event\*` | The events: `MentorshipProposed`, `MentorshipStarted`, `MentorshipDeclined`, `GoalReached`, `MeetingRecorded`, `SharedNoteAdded`, `MentorshipCompleted`, `MentorshipWithdrawn`. |
| `Infrastructure\Doctrine\Doctrine*Repository` | The Doctrine adapters of the ports. |
| `Infrastructure\Doctrine\BinaryKeysListener` | The identifiers in `utf8mb4_bin` on MySQL and MariaDB, at the ORM's `loadClassMetadata`. |
| `Infrastructure\Privacy\MentoringPrivacy` | With `phil/privacy-bundle`: the export and the erasure of a participant, module `mentoring`. |
