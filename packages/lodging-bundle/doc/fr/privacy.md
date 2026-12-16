<!-- phil-dev source-sha256=0a1d17bb62bba988d742c5ccc8a6e66d0c10a6ba1a36dc41adc2ca214b4bcd84 -->
# Vie privée

Un séjour est un renseignement personnel, et ses besoins peuvent révéler un état de santé. Le bundle ne recueille que
ce que demande la politique de saisie ([Séjours](stays.md#la-politique-de-saisie)), ne montre à chaque lecteur que sa
part, et ne le garde pas plus longtemps que l'événement ne l'exige.

## Deux vues

| Vue | Méthode | Qui la lit | Ce qu'elle montre |
|---|---|---|---|
| Liste d'hébergement | `Lodging::roomingList()` | Les hôtes, l'hôtel, l'accueil | `RoomingRow` : chambre, son libellé, lit, invité, arrivée, départ. |
| Liste du responsable | `Lodging::coordinatorList()` | Le responsable de l'hébergement | `CoordinatorRow` : la ligne d'hébergement, les besoins auxquels la chambre doit répondre, si les invités qui se sont demandés dorment dans la même chambre. |

Aucune ne dit pourquoi un besoin est là, ni qui a demandé qui : `together` vaut `true` ou `false` seulement pour un
invité qui s'est demandé mutuellement avec un autre, `null` sinon. Les deux listent les lits dans l'ordre des chambres,
puis de leurs lits, puis des arrivées. Quel lecteur reçoit quelle vue relève de l'application, avec ses propres règles
d'accès.

## La purge après l'événement

`Lodging::purgeEnded()` supprime, pour chaque événement terminé depuis `purge.after_days` jours ou plus — 30 par
défaut —, l'événement, les séjours de ses invités et leurs lits, et rend les événements purgés. Le jour est lu dans le
fuseau horaire de l'horloge. Les chambres restent : elles appartiennent à l'application et ne portent aucun
renseignement personnel.

Trois façons la lancent :

- l'horaire `phil_lodging`, une fois `purge.schedule.enabled` activé, envoie `PurgeEndedEvents` à chaque période à
  partir de l'heure UTC configurée ; `messenger:consume scheduler_phil_lodging` l'exécute ;
- le message `PurgeEndedEvents`, envoyé par l'application, est traité par `PurgeEndedEventsHandler` ;
- la commande `phil:lodging:purge`, depuis une tâche cron.

## Export et effacement

Avec phil/privacy-bundle installé et le stockage `doctrine`, `LodgingPrivacy` répond comme module `lodging`. La
personne concernée est l'identifiant de l'invité.

- L'export donne, sous `stays`, chaque séjour de l'invité — événement, arrivée, départ, besoins, les colocataires
  demandés, les chambres préférées — et le lit donné, ou `null`. Il ne dit jamais qui a demandé l'invité.
- L'effacement supprime les séjours et les lits de l'invité dans chaque événement, et rapporte `deleted` pour les
  tables des séjours et des lits. Le relancer ne trouve rien de plus et rapporte la même chose.
