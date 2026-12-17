<!-- phil-dev source-sha256=1b24a4fa26dafb3a6faaf58c46f60800248f9a2e6064138b2c8fca038c6cf89c -->
# Points d'extension

Le bundle est dans ses versions `0.x` : ses services, ses routes et ses gabarits peuvent changer dans une version
mineure, ce que dit le journal des modifications. Ils sont destinés à être stables dès la `1.0`.

| Pour | Faites |
|---|---|
| Donner la personne connectée et ses rôles | Implémentez `Application\Contract\CurrentPerson`, et nommez le service dans `phil_shifts.person`. |
| Attribuer les places autrement | Implémentez `Phil\Shifts\Allocation\InterestAllocator`, et nommez le service dans `phil_shifts.allocator`. |
| Réagir à un changement | Écoutez les événements de phil/shifts sur le répartiteur d'événements. |
| Attribuer dans un *worker* | Acheminez `Application\Message\AllocateInterest` vers un transport Messenger. |
| Donner les dates de naissance des bénévoles | Implémentez `Application\Contract\BirthDates`, et nommez le service dans `phil_shifts.minors.birth_dates`. |
| Stocker ailleurs | Implémentez `Domain\Repository\RosterRepository`, `SwapRepository`, `GuardianRepository`, `AbsenceRepository` et `ClearanceRepository`, et créez-leur des alias. |
| Changer une page | Remplacez un gabarit sous `templates/bundles/PhilShiftsBundle/`. |
| Changer un texte | Remplacez une clé du domaine `phil_shifts` dans les traductions de l'application. |
| Changer un texte qui suit un nombre | Remplacez la clé dans le catalogue `phil_shifts+intl-icu`, en ICU MessageFormat, où `{count}` choisit la forme du pluriel : `shift.minutes`, `shift.places_left`, `mine.served`, `manage.interested`. |
| Utiliser les services des pages | Injectez `Application\Rosters`, `Application\SwapBoard`, `Application\Minors`, `Application\Absences` et `Application\Attestations`. |

## La personne connectée

```php
use Phil\ShiftsBundle\Application\Contract\CurrentPerson;

final readonly class MemberPerson implements CurrentPerson
{
    public function __construct(private Members $members, private Security $security) {}

    public function current(): ?string
    {
        return $this->security->getUser()?->getUserIdentifier();
    }

    public function roles(): array
    {
        // The trainings of the member, read from the application: FIRST_AID, CASH…
        return $this->members->trainingsOf($this->current());
    }
}
```

```yaml
phil_shifts:
    person: App\Shifts\MemberPerson
```

## Le stockage

Un stockage à soi implémente les dépôts et tient leurs promesses : une écriture sur la révision lue qui retourne
`false` quand une autre est passée avant, les places interrogeables par bénévole, un tuteur par bénévole, une absence
par bénévole et par quart, une attestation par bénévole et par type et une vérification par bénévole, les listes
bornées. `Rosters` et `SwapBoard` prennent les dépôts par leurs interfaces :

```yaml
services:
    Phil\ShiftsBundle\Domain\Repository\RosterRepository: '@App\Shifts\RedisRosterRepository'
```

## Les gabarits

Chaque page produit le rendu d'un gabarit de `@PhilShifts`, avec les variables que son commentaire énumère :
`board.html.twig`, `shift.html.twig`, `mine.html.twig`, `swaps.html.twig`, `manage/index.html.twig`,
`manage/roster.html.twig`, `manage/form.html.twig`, et les parties `_shift.html.twig`, `_actions.html.twig` et
`_refused.html.twig`. Une application les enveloppe dans sa mise en page en les remplaçant.
