<!-- phil-dev source-sha256=1f48b2d9126873a422ea65c1e831183b052f51bfd068af6ad8bf432f52504e8a -->
# Rappels et vie privée

## Les rappels datés

```php
$bookmarks->remind($memberId, $bookmarkId, new DateTimeImmutable('2027-01-10 08:00'));
$bookmarks->remind($memberId, $bookmarkId, null); // takes the reminder away
```

Un rappel est fixé dans le futur, dix ans à l'avance au plus. `Reminders::sendDue()` envoie les rappels dus, les plus
anciens d'abord, par lot de 1 à 1 000 ; la commande fait de même :

```sh
php bin/console phil:bookmarks:remind --limit=100
```

Chaque lot est sauvé comme envoyé dans une transaction, puis un `BookmarkReminderDue` est envoyé par rappel.
L'application prévient son membre dans un écouteur, par `phil/notifications-bundle` ou son propre canal :

```php
#[AsEventListener]
public function __invoke(BookmarkReminderDue $due): void
{
    $this->notifier->send($due->member, 'bookmark_reminder', ['target' => $due->targetType.':'.$due->targetId]);
}
```

Lancez une commande à la fois : deux lancées ensemble pourraient lire le même lot avant que l'une ou l'autre le sauve, et
rappeler deux fois la même chose à un membre. Une ligne cron sous `flock`, ou une planification de symfony/scheduler
avec un verrou, la garde à une seule.

## Les cibles retirées et renommées

`BookmarkMaintenance` entend ce que l'application dit de ses cibles :

```php
$maintenance->targetRemoved(new Target('lesson', '42'));                       // the bookmarks stay, marked removed
$maintenance->targetRelabelled(new Target('lesson', '42'), 'Linear algebra, 2nd part');
```

Un signet dont la cible a été retirée garde son libellé, et `isTargetRemoved()` laisse la page dire « contenu retiré »
au lieu de l'enlever sans trace ; la première date est gardée. Les deux appels répondent combien de signets ont changé.

## Export et effacement

```php
$data = $maintenance->export($memberId); // lists and bookmarks, for an access request
$maintenance->forget($memberId);         // erases every bookmark and every list of the member
```

L'export contient les listes du membre, avec la date de leur partage, et ses signets — cible, libellé, note, liste,
dates du rappel, de son envoi, du retrait et de la création —, sans les liens partagés, qui n'existent que sous forme
d'empreintes. Le bundle ne garde aucune adresse courriel : un membre est l'identifiant que donne l'application.

Quand phil/privacy-bundle est installé, `BookmarksPrivacy` fait les deux dans les demandes d'accès et d'effacement d'une
personne, comme module `bookmarks`, sans rien configurer.
