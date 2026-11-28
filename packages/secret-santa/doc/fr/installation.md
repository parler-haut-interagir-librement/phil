<!-- phil-dev source-sha256=7d59d9ebe4be2c4289bae251d27de48f270cb85a57269565c2e34ceac7ac4265 -->
# Installation

```sh
composer require phil/secret-santa
```

Le paquet exige PHP 8.5 ou une version plus récente, et rien d'autre.

## Un premier tirage

L'application garde les personnes — noms, adresses, listes de souhaits — sous ses propres identifiants ; la
bibliothèque ne voit que ces identifiants, de 1 à 255 octets d'UTF-8 sans caractère de contrôle. Deux personnes de même
prénom ne se confondent jamais, puisque l'application leur donne deux identifiants.

```php
use Phil\SecretSanta\Constraints;
use Phil\SecretSanta\CyclePolicy;
use Phil\SecretSanta\Drawer;

$rules = Constraints::none()
    ->keepApartAll($store->households($exchangeId))   // each household in one rule
    ->forbid('member-12', 'member-40');               // one direction only

$draw = new Drawer()->draw($store->participantIds($exchangeId), $rules, CyclePolicy::PreferSingleCycle);

foreach ($draw->pairs() as $pair) {
    $notifier->tellGiver($pair->giver, $pair->receiver);   // each giver learns one name
}
```

`Drawer::draw()` lance `Exception\NoValidDraw` quand les règles ne laissent aucun tirage ; sa propriété `participant`
nomme la personne à examiner quand une seule personne en est la cause. [Tirage](drawing.md) dit comment un tirage se
trouve.

`Drawer`, `Repairer` et `JsonCodec` ne gardent aucun état entre deux appels : une instance de chacun sert toutes les
requêtes d'un *worker* de longue durée. `Constraints` et `Draw` sont des valeurs ; chaque méthode de `Constraints`
donne de nouvelles règles.

## Après le tirage

Quand quelqu'un se retire ou arrive en retard, rapiécez le tirage au lieu de tirer de nouveau, et ne prévenez que les
donneurs que la réparation nomme :

```php
use Phil\SecretSanta\Repairer;

$repair = new Repairer()->withdraw($draw, 'member-7', $rules);

foreach ($repair->changedGivers as $giver) {
    $notifier->tellGiver($giver, $repair->draw->receiverOf($giver));
}
```

[Réparations](repairs.md) dit ce que chaque réparation change ; les [tirages vérifiables](verifiable-draws.md) disent
comment les participants peuvent vérifier que l'organisateur a tiré une seule fois.
