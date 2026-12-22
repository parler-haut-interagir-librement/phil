<!-- phil-dev source-sha256=900e7bff7c8dfc626ad00b1d51938b930f72669e0b1214823d98bbf0f6677bfe -->
# Heures et quarts accomplis

`Application\Hours` consigne les pointages des bénévoles, donne le relevé d'heures d'un bénévole et diffuse les
événements `ShiftCompleted`, sur les types `Hours` de phil/shifts ([la page de la bibliothèque](../../../shifts/doc/fr/hours.md)).
Les heures sont celles de l'horloge de `time_zone`.

## Consigner un pointage

Un coordonnateur consigne les heures où un bénévole a pointé à l'arrivée et au départ, une fois le pointage terminé,
pour un bénévole qui tenait une place :

```php
use Phil\Shifts\Hours\Occurrence;

// L'accueil de nuit, de 22 h à 2 h : la deuxième période, après minuit, appartient au même quart.
$hours->punch('night-desk', 'ada', '22:00', '00:15', $coordinator);
$hours->punch('night-desk', 'ada', '00:45', '02:00', $coordinator);

// Un relais pendant le recul de l'heure : 1 h 15 avant, 1 h 45 après.
$hours->punch('relay', 'bob', '01:15', '01:45', $coordinator, Occurrence::Earlier, Occurrence::Later);
```

Le pointage est refusé avec `shifts.unknown_shift`, avec `shift.not_on_roster` pour un bénévole qui ne tenait pas de
place, avec `shifts.not_started` avant l'heure de départ, et avec une `InvalidShift` pour une heure de la plage sautée
quand on avance l'heure. Un pointage consigné deux fois est gardé une fois — `punch()` rend null la seconde —, et
`forget()` supprime celui consigné par erreur, par l'instant d'arrivée. Le coordonnateur qui a consigné chacun est
gardé.

Le bundle n'a pas encore de page pour les consigner : une application appelle le service depuis son propre écran ou sa
propre commande.

## Le relevé

`report($volunteer, $from, $to)` donne le `HoursReport` du bénévole : les quarts terminés où il tenait une place, par
jour où chacun a commencé dans `time_zone`, avec les minutes prévues, pointées, servies et pondérées, et les totaux. Un
quart sans pointage compte ses propres minutes. Les pointages sur un quart où le bénévole ne tenait pas de place
figurent dans `unmatched`.

## Quarts accomplis

Lancez la commande régulièrement — tous les quarts d'heure, ou une fois par jour :

```shell
php bin/console phil:shifts:completions
```

Pour chaque quart terminé depuis le dernier passage, elle diffuse un `ShiftCompleted` pour chaque bénévole qui tenait
une place, avec les minutes servies et pondérées, une fois : la table `phil_shifts_completions` retient les quarts
faits, et de deux passages simultanés, celui qui marque un quart le diffuse. Elle remonte 30 jours, pour que le premier
passage après une installation ne récompense pas une saison passée, et prend 200 quarts par passage. Un pointage
consigné après l'événement change le relevé, pas l'événement diffusé.

Un écouteur de l'application, ou de Tilttek, accorde ce que valent les heures :

```php
#[AsEventListener]
final readonly class GrantPoints
{
    public function __invoke(ShiftCompleted $completed): void
    {
        // $completed->volunteerId a servi $completed->weightedMinutes sur $completed->shiftId.
    }
}
```

## Les données d'un bénévole

L'export de phil/privacy-bundle contient les pointages du bénévole — quart, arrivée, départ, minutes — ; l'effacement
les supprime, avec la table `phil_shifts_punches` dans son rapport.
