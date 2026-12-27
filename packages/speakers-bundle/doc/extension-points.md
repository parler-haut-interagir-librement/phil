# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

## The ports

Write a service that implements the port, in `Phil\SpeakersBundle\Application\Contract`, and name it in the option:

| Port | Option | What it says |
|---|---|---|
| `AttendeeDirectory` | `attendees` | Who registered to a talk |
| `AttendeeIdentity` | `attendee_identity` | Who gives feedback |
| `MemberProfiles` | `member_profiles` | The public profile of an account, of this site or another that shares its accounts |
| `SlideInspector` | `slides.inspector` | Whether a file of slides is accepted |

Replace the storage of the slides, or one of the repositories of `Phil\SpeakersBundle\Domain\Contract`, by an alias of
its interface to your own service. `SlideStorage` keeps the files in a directory of the server by default: with
several servers, give it a shared one, or write your own.

### The attendees

An example over the registrations of an application, where `Registration` is an entity of yours:

```php
namespace App\Speakers;

use App\Entity\Registration;
use App\Repository\RegistrationRepository;
use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Application\Contract\AttendeeDirectory;
use Phil\SpeakersBundle\Domain\Model\Talk;

final readonly class Attendees implements AttendeeDirectory
{
    public function __construct(private RegistrationRepository $registrations)
    {
    }

    public function count(Talk $talk): int
    {
        return $this->registrations->countForSession((string) $talk->reference);
    }

    public function attendees(Talk $talk, int $limit, ?string $after = null): array
    {
        return array_map($this->attendee(...), $this->registrations->pageForSession((string) $talk->reference, $limit, $after));
    }

    public function find(Talk $talk, string $attendee): ?Attendee
    {
        $registration = $this->registrations->oneForSession((string) $talk->reference, $attendee);

        return null === $registration ? null : $this->attendee($registration);
    }

    private function attendee(Registration $registration): Attendee
    {
        return new Attendee($registration->userId, $registration->name, $registration->acceptsMail ? $registration->email : null, $registration->locale);
    }
}
```

### The profile of a member

By default, `Speakers::copyFromAccount()` reads the profile a member has in `phil/profiles-bundle`, as a visitor who is
not signed in reads it: what the member keeps for other members, or from everyone, never reaches a programme. The
accounts are the references of the kind `privacy.account_kind`.

Name a `MemberProfiles` of yours in `member_profiles` when the profiles are elsewhere. It answers `null` for an account
without a public profile, and the speaker keeps the profile they have.

## The events

Dispatched through the PSR-14 dispatcher, in `Phil\SpeakersBundle\Domain\Event`. They carry identifiers only, and come
once the change is written: a listener that fails undoes nothing.

| Event | Identifiers |
|---|---|
| `SpeakerCreated`, `SpeakerUpdated`, `SpeakerErased` | `speaker` |
| `AvailabilityGiven` | `event`, `speaker` |
| `EventRemoved` | `event` |
| `TalkUpdated`, `TalkRemoved` | `talk` |
| `SlidesChanged` | `talk` |
| `FeedbackGiven` | `talk` |
| `AttendeesMessaged` | `talk`, `message` |

## The templates

The pages extend the template named by `layout`, which defines the blocks `title` and `content`; by default, it is the
layout of `phil/ux-kit-bundle`. They are drawn with its recipes, which an application replaces by its own copies. To
change a page, copy its template to `templates/bundles/PhilSpeakersBundle/`: each begins with the list of its variables.
`space.html.twig` has the blocks `profile`, `availability` and `talks`. Everything written by a person is escaped: never
add `|raw` to it.

The sentences are in the domain `phil_speakers`.
