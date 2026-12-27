<!-- phil-dev source-sha256=ed0de091d1ac45ec9f73d9c5a2805e0319c3c248373c2d2772c42c5872abaf8d -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

## Les ports

Écrivez un service qui implémente le port, dans `Phil\SpeakersBundle\Application\Contract`, et nommez-le dans
l'option :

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

Par défaut, `Speakers::copyFromAccount()` lit le profil qu'un membre a dans `phil/profiles-bundle`, tel que le lit un
visiteur non connecté : ce que le membre garde pour les autres membres, ou pour lui, n'atteint jamais un programme. Les
comptes sont les références du genre `privacy.account_kind`.

Nommez un `MemberProfiles` à vous dans `member_profiles` quand les profils sont ailleurs. Il répond `null` pour un compte
sans profil public, et la personne garde le profil qu'elle a.

## Les événements

Émis par le répartiteur PSR-14, dans `Phil\SpeakersBundle\Domain\Event`. Ils ne portent que des identifiants, et
viennent une fois le changement écrit : un écouteur qui échoue ne défait rien.

| Événement | Identifiants |
|---|---|
| `SpeakerCreated`, `SpeakerUpdated`, `SpeakerErased` | `speaker` |
| `AvailabilityGiven` | `event`, `speaker` |
| `EventRemoved` | `event` |
| `TalkUpdated`, `TalkRemoved` | `talk` |
| `SlidesChanged` | `talk` |
| `FeedbackGiven` | `talk` |
| `AttendeesMessaged` | `talk`, `message` |

## Les gabarits

Les pages étendent le gabarit que nomme `layout`, qui définit les blocs `title` et `content` ; par défaut, c'est la mise
en page de `phil/ux-kit-bundle`. Elles sont dessinées avec ses recettes, qu'une application remplace par ses copies.
Pour changer une page, copiez son gabarit dans `templates/bundles/PhilSpeakersBundle/` : chacun commence par la liste de
ses variables. `space.html.twig` a les blocs `profile`, `availability` et `talks`. Tout ce qu'écrit une personne est
échappé : n'y ajoutez jamais `|raw`.

Les phrases sont dans le domaine `phil_speakers`.
