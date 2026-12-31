<!-- phil-dev source-sha256=713995502eaa8ccc2d173d2eddf33d7a1ab3ec9965fec9bffa3463f3df4d634c -->
# Vie privée

Le motif d'une absence peut toucher à la santé de quelqu'un. Le formulaire dit que rien n'oblige à le donner, et « Non
précisé » est la valeur par défaut.

## Qui lit quoi

| | Visiteur | Responsable | La personne en absence |
|---|---|---|---|
| Les dates | Oui, quand une demande est refusée | Oui | Oui |
| Le motif, « montrer » non cochée | Non | Non : la page dit « Non montré » | Oui |
| Le motif, « montrer » cochée | Oui | Oui | Oui |
| La note publique | Oui | Oui | Oui |
| La note privée | Non | Oui | Oui |
| Le nom du remplaçant | Oui, quand il est libre | Oui | Oui |

Un responsable qui change une absence dont le motif est caché laisse le motif tel quel ; donnée à une
autre ressource, l'absence le perd. Qui inscrit une absence pour quelqu'un
d'autre choisit son motif à ce moment-là, et ne le lit plus ensuite.

Les événements portent des identifiants seulement : ni motif ni note. Les vues de `phil/calendar-bundle` montrent le nom de la
ressource seulement. Chaque page est envoyée avec `Cache-Control: no-store`.

## Combien de temps

Une absence est effacée 90 jours après sa fin, ou après `retention_days`. Une date à part aussi, 90 jours après son jour. Il
faut pour cela l'horaire ou la tâche cron de [Installation](installation.md).

## L'export et l'effacement

Avec `phil/privacy-bundle`, l'export d'une personne contient les absences et les dates à part des ressources liées à son
compte. L'effacement supprime les absences, retire la personne comme remplaçante, et coupe le lien avec le compte. Les dates à
part restent : ce sont les heures de la ressource. La ressource elle-même, avec son nom, appartient à
`phil/reservation-bundle`.

Le sujet est l'identifiant d'utilisateur écrit sur la page de la ressource.
