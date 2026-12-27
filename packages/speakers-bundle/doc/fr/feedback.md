<!-- phil-dev source-sha256=c4bfcb04d52ce5f5e70c755a6408158793992d6046623fb8955ea32786fb8fc0 -->
# Rétroaction

Avec `feedback.key`, une personne inscrite note une conférence publiée de 1 à 5 et peut laisser un commentaire, de la fin
de la conférence jusqu'à `feedback.window` plus tard. Chacun a un avis par conférence, qu'il peut changer d'ici là.

```php
$feedbacks->give($talk->id, $attendeeId, 5, 'Clear and lively.');
$feedbacks->give($talk->id, $attendeeId, 4, 'Clear and lively.', signature: 'Zoé'); // takes its place, signed
```

La page `phil_speakers_feedback` fait de même pour l'utilisateur connecté ; un `AttendeeIdentity` à vous le reconnaît
autrement, par un billet par exemple. Avec un `AttendeeDirectory`, seules les personnes inscrites à la conférence sont
entendues.

Chaque personne envoie un nombre limité de formulaires, `rate_limit.feedback` ; au-delà, la page demande d'attendre.

## Ce qui reste anonyme

Les personnes qui ont présenté lisent la moyenne, les commentaires, et un nom seulement si la personne en a écrit un.
Elles ne voient ni quand chaque avis est arrivé ni son auteur, et l'ordre n'en dit rien. Dans une petite salle, un
commentaire peut tout de même trahir son auteur.

La table ne garde aucun identifiant : l'auteur est un hachage sous `feedback.key`, différent pour chaque conférence. Qui
tient la clé et la liste des inscrits peut encore trouver qui a écrit quoi : c'est ce qui permet à une personne de
changer, d'exporter ou d'effacer son propre avis.

Un effacement de `phil/privacy-bundle` trouve les avis d'une personne par la valeur de son sujet de données : votre
`AttendeeIdentity` doit donner cette même valeur. L'utilisateur connecté est connu par `getUserIdentifier()`, souvent une
adresse, qui n'est pas l'identifiant du compte.
