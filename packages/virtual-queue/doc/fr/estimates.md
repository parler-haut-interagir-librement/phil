<!-- phil-dev source-sha256=4c656b803da86ff32600583018889e005e6df3ea6b8bbb00d7f16a02b920f9c0 -->
# Estimations et rappels

## L'attente estimée

`Line::estimate($id, $now)` donne une `Estimate` pour un billet en attente :

- `partiesAhead` : les groupes en attente appelés avant lui, quel que soit leur groupe d'embarquement. Les groupes
  appelés ne comptent pas : leur tour est venu.
- `seconds` : `partiesAhead` multiplié par le rythme, arrondi à la seconde supérieure ; `minutes()` l'arrondit à la
  minute supérieure.
- `basis` : `EstimateBasis::Measured` ou `EstimateBasis::Configured`.

Le rythme se mesure sur les groupes servis pendant la fenêtre de mesure du débit, les `throughputWindow` dernières
secondes jusqu'à maintenant : le temps du plus ancien d'entre eux jusqu'à maintenant, divisé par leur nombre. Compter
jusqu'à maintenant, plutôt que jusqu'au dernier groupe servi, allonge l'estimation quand le service s'arrête un moment.
Tant que moins de `minSamples` groupes ont été servis pendant la fenêtre — à l'ouverture, après une pause —, le rythme
est le `serviceSeconds` de la politique.

```php
$estimate = $line->estimate($ticket->id, $now);

printf('%d parties ahead, about %d minutes', $estimate->partiesAhead, $estimate->minutes());
```

L'attente d'un groupe d'embarquement pas encore ouvert dépend aussi du moment où le personnel l'ouvre : l'estimation
compte les groupes devant, pas le temps jusqu'à l'ouverture.

## Les rappels

`Line::dueReminders($now)` liste les billets en attente dont le tour approche et dont le visiteur n'a pas encore reçu
de rappel, dans un groupe ouvert :

- moins de groupes devant que `reminderPositions`, ou
- une attente estimée d'au plus `reminderSeconds`.

Chaque règle est désactivée à 0. L'application avise chaque visiteur — une notification poussée, un courriel, un
texto, comme elle veut —, puis appelle `markReminded($id)`, pour que l'exécution suivante ne liste plus le billet. Un
billet remis en file ou qui a reculé peut recevoir un nouveau rappel.

```php
foreach ($line->dueReminders($now) as $ticket) {
    $bus->dispatch(new RemindVisitor($ticket->id));
    $line->markReminded($ticket->id);
}
```

Le message porte seulement l'identifiant : le gestionnaire charge ce dont il a besoin.
