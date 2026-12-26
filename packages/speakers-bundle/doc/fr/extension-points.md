<!-- phil-dev source-sha256=4fcfcbee5f091a174d989d2170fa7d1094ce0e90936a959da4e991dbbbb52a40 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

## Les ports

Écrivez un service qui implémente le port, dans `Phil\SpeakersBundle\Application\Contract`, et nommez-le dans l'option
:

| Port | Option | Ce qu'il dit |
|---|---|---|
| `AttendeeDirectory` | `attendees` | Qui est inscrit à une conférence |
| `AttendeeIdentity` | `attendee_identity` | Qui donne son avis |
| `MemberProfiles` | `member_profiles` | Le profil public d'un compte, de ce site ou d'un autre qui partage ses comptes |
| `SlideInspector` | `slides.inspector` | Si un fichier de diapositives est accepté |

Remplacez le stockage des diapositives, ou un des dépôts de `Phil\SpeakersBundle\Domain\Contract`, par un alias de son
interface vers votre propre service. `SlideStorage` garde par défaut les fichiers dans un dossier du serveur : avec
plusieurs serveurs, donnez-lui un dossier partagé, ou écrivez le vôtre.

### Les inscrits

Un exemple sur les inscriptions d'une application, où `Registration` est une entité à vous :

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

### Le profil d'un membre

Avec `phil/profiles-bundle`, ce que lit un visiteur non connecté :

```php
namespace App\Speakers;

use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\ProfilesBundle\Application\ShownLink;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;
use Phil\Resource\ResourceReference;
use Phil\SpeakersBundle\Application\Contract\MemberProfiles;
use Phil\SpeakersBundle\Domain\ValueObject\ProfileLink;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;

final readonly class PublicProfiles implements MemberProfiles
{
    public function __construct(private ProfilePages $pages)
    {
    }

    public function publicProfile(ResourceReference $account): ?SpeakerProfile
    {
        $view = $this->pages->view($account->id, Viewer::visitor());

        return null === $view ? null : new SpeakerProfile(
            $view->displayName,
            $view->pronouns,
            biography: $view->bio,
            links: array_map(static fn (ShownLink $link): ProfileLink => new ProfileLink((string) parse_url($link->url, PHP_URL_HOST), $link->url), $view->links),
        );
    }
}
```

## Les événements

Émis par le répartiteur PSR-14, dans `Phil\SpeakersBundle\Domain\Event`. Ils ne portent que des identifiants.

| Événement | Identifiants |
|---|---|
| `SpeakerCreated`, `SpeakerUpdated`, `SpeakerErased` | `speaker` |
| `AvailabilityGiven` | `event`, `speaker` |
| `TalkUpdated`, `TalkRemoved` | `talk` |
| `SlidesChanged` | `talk` |
| `FeedbackGiven` | `talk` |
| `AttendeesMessaged` | `talk`, `message` |

## Les gabarits

Les pages étendent le gabarit que nomme `layout`, qui définit les blocs `title` et `content`. Pour changer une page,
copiez son gabarit dans `templates/bundles/PhilSpeakersBundle/` : chacun commence par la liste de ses variables.
`space.html.twig` a les blocs `profile`, `availability` et `talks`. Tout ce qu'écrit une personne est échappé : n'y
ajoutez jamais `|raw`.

Les phrases sont dans le domaine `phil_speakers`.
