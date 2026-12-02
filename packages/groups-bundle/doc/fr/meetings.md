<!-- phil-dev source-sha256=79d0b810017cbe0285ab675cdaf79bf2a9144ef300c9bf792629c9abdb10c959 -->
# Rencontres

`Phil\GroupsBundle\Application\Meetings` planifie les rencontres d'un groupe, donne leurs occurrences et consigne qui
est venu. Un groupe active le module `meetings` de son espace pour s'en servir : enregistrez `GroupModules::meetings()`
dans le `ModuleRegistry` de l'application, et listez `meetings` dans `default_modules` ou activez-le groupe par groupe.

## Permissions

| Permission | Permet | Détenue par défaut par |
|---|---|---|
| `meetings.manage` | Planifier, replanifier et annuler des rencontres | `organizer`, `co_organizer` |
| `meetings.attendance` | Consigner et lire les présences | `organizer` |

Un groupe les change par son espace, avec `Spaces::setRoles()` : un groupe qui fait confiance à ses coorganisateurs pour
les présences leur donne `meetings.attendance`. Avec le module désactivé, personne ne détient ni l'une ni l'autre.

## Planifier

```php
$meeting = $meetings->schedule(
    $groupId,
    $organizer,
    'Weekly game',
    new DateTimeImmutable('2026-12-08 19:00', new DateTimeZone('America/Toronto')),
    'FREQ=WEEKLY;BYDAY=TU', // null for a meeting held once
    150,                    // minutes, 1 to 1,440
    'Library, room 2',
);
```

| Champ | Règle |
|---|---|
| Titre | De 1 à 200 caractères sur une seule ligne. |
| Début | Dans un fuseau horaire nommé, comme `America/Toronto` ou `UTC` ; un décalage comme `-05:00` ou une abréviation comme `EST` est refusé. |
| Règle | Une `RRULE` RFC 5545, avec ou sans son préfixe `RRULE:`, jusqu'à 500 octets ; lue par `phil/recurrence`. |
| Durée | De 1 à 1 440 minutes. |
| Lieu | De 1 à 200 caractères, ou aucun. |

Le début est gardé à l'heure locale de son fuseau : une rencontre hebdomadaire à 19 h 00 reste à 19 h 00 au changement
d'heure, et son instant en UTC bouge. Un groupe planifie au plus 100 rencontres. `reschedule()` change tous les champs
sauf le groupe ; les présences déjà consignées restent sous les occurrences pour lesquelles elles l'ont été. `cancel()`
retire la rencontre et ses présences.

## Occurrences

```php
$meetings->occurrences($meetingId, $viewer, $from, $through, 100); // one meeting
$meetings->upcoming($groupId, $viewer, $from, $through, 20);       // every meeting of the group, by start
```

Chaque `Occurrence` donne sa rencontre, son début et sa fin dans le fuseau de la rencontre, et sa clé : le début en UTC,
`2026-12-09T00:00:00Z`. Les occurrences sont lues par quiconque voit le contenu du groupe ; pour toute autre personne,
la rencontre ou le groupe est introuvable. Un appel retourne de 1 à 500 occurrences.

## Présences

```php
$meetings->record($meetingId, $organizer, $occurrenceStart, $member, true);
$meetings->attendance($meetingId, $organizer, $occurrenceStart, 100, 0);
```

Une présence est consignée pour une occurrence que la règle donne, une fois commencée, et pour les membres actifs
seulement ; consigner de nouveau remplace la réponse et la personne qui l'a consignée. Elle se lit avec
`meetings.attendance` seulement : un membre ne voit jamais qui est venu. `AttendanceRecorded` porte la rencontre, la clé
de l'occurrence et le membre, pas la réponse.

`Groups::forgetMember()` retire les présences d'une personne dans toutes les rencontres.
