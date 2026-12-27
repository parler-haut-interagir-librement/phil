# Reference

Every public type of the package, with its role. The names are under `Phil\SpeakersBundle`.

| Type | Role |
|---|---|
| `PhilSpeakersBundle` | The bundle: its configuration `phil_speakers`, its services and its Doctrine mapping. |
| `Application\Speakers` | Creates, finds, changes, publishes and erases speakers. |
| `Application\SpeakerEvents` | The events, their removal, the speakers invited, their availability and their biography for one event. |
| `Application\Talks` | The talks, their speakers, time, room, publication, and the notes of the rooms. |
| `Application\TalkSlides` | Adds, reads and removes slides. |
| `Application\SlidesType` | The files of slides accepted: PDF, PowerPoint, OpenDocument. |
| `Application\AvailabilityPlanner` | The common times of the speakers of a talk, and the conflicts of an event. |
| `Application\SpeakerLinks` | Issues, mails, opens and revokes the personal links. |
| `Application\SpeakerSpace` | What a speaker does by their link. |
| `Application\Feedbacks` | Takes, finds and forgets the feedback of a person. |
| `Application\AttendeeMessages` | Sends the message of a speaker to the attendees; removes old ones. |
| `Application\SpeakerPages` | The public page of a speaker, and the speakers of a programme. |
| `Application\Attendee` | Someone registered to a talk. |
| `Application\Contract\AttendeeDirectory` | Port: who registered to a talk. |
| `Application\Contract\AttendeeIdentity` | Port: who gives feedback. |
| `Application\Contract\MemberProfiles` | Port: the public profile of an account. |
| `Application\Contract\SlideStorage` | Port: where the files of the slides are kept. |
| `Application\Contract\SlideInspector` | Port: whether a file is accepted. |
| `Application\Message\SendSpeakerLink` | Messenger message: mail a personal link. |
| `Application\Message\SendRequestedLinks` | Messenger message: mail again the links of an address, if it is a speaker's. |
| `Application\Message\AnnounceToAttendees` | Messenger message: hand a message to its attendees. |
| `Application\Message\SendToAttendee` | Messenger message: mail it to one attendee. |
| `Application\View\SpaceView` | The space of a speaker at an event. |
| `Application\View\SpaceTalk` | A talk in that space. |
| `Application\View\SpeakerPage` | The public page of a speaker. |
| `Application\View\PublicTalk` | A published talk on that page. |
| `Application\View\ProgrammeSpeaker` | A speaker as a programme names them. |
| `Application\View\CommonAvailability` | The common times, and who has not answered. |
| `Application\View\ScheduleConflict` | A talk at a time that does not suit a speaker. |
| `Domain\Model\Speaker` | A speaker, in `phil_speakers_speaker`. |
| `Domain\Model\SpeakerEvent` | An event, in `phil_speakers_event`. |
| `Domain\Model\Participation` | A speaker at an event, in `phil_speakers_participation`. |
| `Domain\Model\Talk` | A talk, in `phil_speakers_talk`. |
| `Domain\Model\TalkSpeaker` | A speaker of a talk, in `phil_speakers_talk_speaker`. |
| `Domain\Model\Slides` | Slides, in `phil_speakers_slides`. |
| `Domain\Model\RoomNote` | The note of a room, in `phil_speakers_room_note`. |
| `Domain\Model\Feedback` | A feedback, in `phil_speakers_feedback`. |
| `Domain\Model\AttendeeMessage` | A message to the attendees, in `phil_speakers_message`. |
| `Domain\Model\MessageDelivery` | To whom a message went, in `phil_speakers_delivery`. |
| `Domain\ValueObject\EventRemains` | What an event leaves to clean up once its rows are gone. |
| `Domain\ValueObject\SpeakerProfile` | What a speaker says of themselves. |
| `Domain\ValueObject\ProfileLink` | A web address with its label. |
| `Domain\ValueObject\AvailabilityWindows` | Spans of availability: joined, intersected, taken out. |
| `Domain\Enum\SlidesAudience` | Who opens the slides: the speakers or everyone. |
| `Domain\Enum\Refusal` | Why a value or a request is refused, and its translation key. |
| `Domain\Exception\SpeakersException` | Every exception of the package. |
| `Domain\Exception\InputRefused` | A refusal, with its `Refusal`. |
| `Domain\Exception\NotFound` | What was asked for does not exist, or is not open to who asks. |
| `Domain\Contract\SpeakerRepository` | Port: where the speakers are kept; Doctrine by default. |
| `Domain\Contract\SpeakerEventRepository` | Port: where the events are kept; Doctrine by default. |
| `Domain\Contract\ParticipationRepository` | Port: where the speakers of each event are kept; Doctrine by default. |
| `Domain\Contract\TalkRepository` | Port: where the talks, their speakers, slides and room notes are kept; Doctrine by default. |
| `Domain\Contract\FeedbackRepository` | Port: where the feedback is kept; Doctrine by default. |
| `Domain\Contract\MessageRepository` | Port: where the messages and their deliveries are kept; Doctrine by default. |
| `Infrastructure\Storage\FilesystemSlideStorage` | Keeps the files of slides in a directory. |
| `Infrastructure\Scan\UploadScanInspector` | Scans them with `phil/upload-scan`. |
| `Infrastructure\Profiles\PublicProfiles` | The public profile of a member in `phil/profiles-bundle`. |
| `Infrastructure\Doctrine\BinaryKeysListener` | Gives the keys a binary collation on MySQL and MariaDB. |
| `Infrastructure\Security\SignedInAttendee` | The user signed in, as the author of a feedback. |
| `Infrastructure\Privacy\SpeakersPrivacy` | Export and erasure for `phil/privacy-bundle`, module `speakers`. |

The events of `Domain\Event` are listed in [Extension points](extension-points.md).

## Services

| Service | There |
|---|---|
| `Speakers` | Always |
| `SpeakerEvents` | Always |
| `Talks` | Always |
| `TalkSlides` | Always |
| `AvailabilityPlanner` | Always |
| `SpeakerPages` | Always |
| `AttendeeMessages` | Always |
| `SpeakerLinks`, `SpeakerSpace` | With `links.keys` |
| `Feedbacks` | With `feedback.key` |

All are public, under `Phil\SpeakersBundle\Application`.
