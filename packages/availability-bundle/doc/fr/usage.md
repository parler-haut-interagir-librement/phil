<!-- phil-dev source-sha256=22fa4b4f720776b0a8f8fc46506ef387e053c001f5c65225984e5d77f144d1cf -->
# Utilisation

## Une absence

Le formulaire demande qui ou quoi s'absente, de quel jour à quel jour, le dernier compris. L'heure est facultative : sans
elle, le jour compte en entier. Les heures sont à l'horloge de la ressource, que la page nomme.

Dans le code :

```php
use Phil\Availability\AbsenceReason;
use Phil\Availability\CalendarDays;
use Phil\AvailabilityBundle\Application\AbsenceDraft;
use Phil\AvailabilityBundle\Application\Absences;

$recorded = $absences->record(new AbsenceDraft(
    $resource->id,
    CalendarDays::interval('2027-07-19', '2027-07-30', $resource->timezone()),
    AbsenceReason::Vacation,
    publicNote: 'Back on August 2.',
    forwardTo: $replacement->id,
));

$recorded->alert?->bookingIds();
$recorded->leadsNowhere();
```

`record()` attend les réservations de la même ressource qui se font à cet instant. Aucune ne se glisse entre l'absence et la
liste de celles à déplacer.

Ce que fait une absence :

- **Toute nouvelle réservation qui la touche est refusée**, d'une page, d'une API ou d'une commande, puisque
  `phil/reservation-bundle` lui-même le demande. Ses créneaux libres l'évitent aussi.
- **Les réservations déjà faites restent.** La page de l'absence les liste, et `ReservationsOverlapped` les nomme une fois.
  À vous de les déplacer ou de les annuler. Une retenue encore valide peut être confirmée.
- **Elle ferme la ressource en entier**, peu importe sa capacité. Une absence de 2 des 5 tentes n'est pas dans cette version.
- Changer la quantité ou l'heure d'une réservation acceptée repose la question, et c'est refusé si elle reste dans l'absence.
  L'annuler marche toujours.

Deux personnes qui changent la même absence en même temps : la seconde est prévenue, et voit l'absence telle qu'elle est.

## Le remplaçant

Le remplaçant est une autre ressource. Son nom est donné au visiteur quand il peut prendre la même demande : même moment, même
quantité. S'il est aussi en absence, le remplaçant du remplaçant est essayé. Quand personne ne peut prendre la demande, aucun
nom n'est donné, et la page de l'absence en avertit.

Le visiteur apprend un nom ; **aucune réservation n'est transférée**.

## Les dates à part

Elles remplacent les heures de la semaine, et ouvrent un jour férié. Une liste vide ferme le jour.

```php
$specialDates->set($resource->id, '2027-12-24', '2027-12-24', [[9 * 60, 12 * 60]]);
$specialDates->set($resource->id, '2027-12-27', '2027-12-31', []);
$specialDates->remove($resource->id, '2027-12-24');
```

Au plus 366 jours se règlent à la fois. Une plage comme 20:00-02:00 finit le lendemain.

## Les jours fériés

Sur la page de chaque ressource, choisissez les calendriers qu'elle suit, et écrivez les jours fériés qu'elle travaille, un
par ligne.

Un flux est lu une fois par jour. Quand il échoue, ses derniers jours fériés sont gardés, la page dit depuis quand, et il est
relu une heure plus tard. Quand ce qui était gardé est abîmé, la page le dit en gras, les autres calendriers continuent, et
celui-là repart de zéro à sa prochaine lecture. Seuls les événements d'une journée entière sont des jours fériés.

Une heure avant l'an 1001 ou après 9997 n'est jamais ouverte, quelles que soient les heures : c'est une erreur dans un
formulaire.

## Ce que lit un visiteur

Sur les pages de `phil/booking-bundle`, la note, le remplaçant et les jours fériés apparaissent d'eux-mêmes. Quand la note
publique et la phrase sur le remplaçant font ensemble plus de 500 caractères, seule la note est montrée.

Sur votre propre page, après un refus :

```twig
{% set notice = availability_notice(resource.id, from, until) %}
{% if notice is not null %}
    {{ include('@PhilAvailability/_notice.html.twig', {notice: notice, zone: resource.timezone}, with_context: false) }}
{% endif %}
```
