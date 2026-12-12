<!-- phil-dev source-sha256=55cfe8fa53390cd8325c1d650c520bcb00a2095b47706145e3e5d973281c6bcb -->
# Vie privée

Une demande est un renseignement personnel : un nom, le média pour lequel une personne travaille, ses travaux publiés.
La bibliothèque ne recueille que ce dont l'accréditation a besoin, ne montre à chaque lecteur que sa part, et ne la
garde pas plus longtemps que l'événement l'exige (Loi 25, art. 5 et 23).

## Ce qui est demandé

Une personne montre des liens vers des travaux déjà publics, autant que l'`AccreditationPolicy` en demande : jamais
une pièce d'identité, la copie d'une carte de presse ou une date de naissance. La bibliothèque n'a aucun texte libre :
les rôles, les médias et les motifs sont des listes fermées. Une personne et un réviseur sont nommés par les
identifiants opaques de l'application, jamais par une adresse courriel.

Les liens sont lus par le réviseur et retirés à la décision : la piste garde qui a décidé, quand et pourquoi, pas les
preuves. Un recours les montre de nouveau.

## Qui lit quoi

| Vue | Méthode | Qui la lit | Ce qu'elle montre |
|---|---|---|---|
| File de révision | `PressDesk::reviewQueue()` | Les réviseurs | Chaque demande en attente, avec ses liens. |
| Badges | `PressDesk::badges()` | L'impression des badges, l'entrée | Numéro, nom, média et rôle de chaque personne accréditée. |
| Accès | `PressDesk::hasAccess()` | La trousse de presse, les zones de presse | Oui ou non. |
| Comptes | `PressDesk::counts()` | L'organisateur | Les demandes à chaque statut. |
| Retombées | `PressDesk::$coverage` | L'organisateur, le public | Média, lien et support de chaque retombée. |

Quel lecteur reçoit quelle vue relève de l'application, avec ses propres règles d'accès.

## La purge après l'événement

`isDueForPurge()` dit si un jour tombe le nombre de jours fixé après le dernier jour de l'événement, ou plus tard — 30
par défaut ; le jour est lu là où il a été donné. `purged()` rend le bureau sans aucune demande : la politique, les
retombées et le compte des badges remis restent. L'application lance les deux selon son horaire et range le résultat.

## Export et effacement

`request()` donne la demande d'une personne et sa piste, pour la lui montrer ou l'exporter à sa demande.
`withoutRequest()` la retire ; une personne qui n'en a pas laisse le bureau tel quel, pour qu'un effacement se relance
sans danger. Les retombées de son média restent : elles sont publiques et ne nomment personne.
