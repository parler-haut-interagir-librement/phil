<!-- phil-dev source-sha256=49498682982ea5d706bf864cae5e7a5ca1a4e3cd9dcb9bc61b8966e502415d18 -->
# Vie privée

L'endroit où une personne habite, le moment où elle est absente et les gens avec qui elle voyage sont personnels. Le
bundle demande ce qu'il faut pour un trajet, montre à chaque lecteur sa part, et supprime tout après l'événement
avec [la purge](#la-purge-après-lévénement).

## Qui lit quoi

| | Participant | Passager accepté | Au volant | Équipe |
|---|---|---|---|---|
| Endroit, départ, places, frais, nom de la personne au volant | Oui | Oui | Oui | Oui |
| Point de rencontre | Non | Oui | Oui | Non |
| Qui demande une place, qui est accepté | Non | Non, seulement combien de places sont prises | Oui | Non |
| Qui attend un trajet | Non | Non | Non, seulement combien dans le même sens | Oui |

Les coordonnées d'un endroit, quand un géocodeur les trouve, sont arrondies à deux décimales, un kilomètre environ, avant
d'être gardées. Elles ne s'affichent jamais : seule une distance en kilomètres entiers s'affiche.

Aucun besoin n'est demandé. La personne au volant coche ce que la voiture offre — un siège d'enfant, la place d'un
fauteuil roulant plié —, et le passager le lit : un besoin peut révéler un état de santé, et personne n'a à en déclarer
un pour trouver un trajet.

Le point de rencontre est gardé tel qu'il est tapé, sans chiffrement. Les pages partent avec
`Cache-Control: private, no-store` et `X-Robots-Tag: noindex`.

## Les membres qui se sont bloqués

Avec `phil/user-blocks-bundle`, une personne ne voit pas les trajets d'un membre qu'elle a bloqué ou qui l'a bloquée, ni
ceux où un tel membre a une place. En demander un est refusé comme si le trajet n'existait pas, et rien ne dit qu'un
blocage existe. La personne au volant ne peut pas accepter quelqu'un tenu à l'écart d'une personne déjà dans la voiture,
elle comprise ; la page ne dit pas pourquoi. Une acceptation faite avant le blocage reste : la personne au volant
reprend les places, ou le passager les rend.

Les membres sont alors nommés par un identifiant stable, jamais par une adresse courriel : `phil/user-blocks` la refuse,
et `phil/notifications-bundle` aussi, qui n'admet que les lettres ASCII, les chiffres, `_`, `.`, `:` et `-`. Quand
l'identifiant d'utilisateur de votre application est une adresse, écrivez un
[`MemberIdentity`](extension-points.md#les-ports).

## La purge après l'événement

`CarpoolEvents::purgeEnded()` supprime, pour chaque événement fini depuis `purge.after_days` jours ou plus — 14 par
défaut —, l'événement, ses trajets, leurs demandes et sa liste d'attente. Trois façons de l'exécuter :

- l'horaire `phil_carpool`, que la recette Flex active avec `purge.schedule.enabled`, exécuté chaque jour par un worker,
  `messenger:consume scheduler_phil_carpool` ;
- le message `PurgeEndedEvents`, envoyé par l'application ;
- la commande `phil:carpool:purge`, depuis une tâche cron.

**Sans worker sur l'horaire, rien n'est supprimé** : gardez-le en marche, ou choisissez une autre façon. `CarpoolEvents::remove()` supprime tout de suite le covoiturage d'un
événement.

## Export et effacement

Avec `phil/privacy-bundle`, `CarpoolPrivacy` répond sous le module `carpool`. La personne concernée est le membre, par
l'identifiant que connaît le covoiturage.

- L'export donne les trajets qu'elle a offerts, les places qu'elle a demandées et où elle attend. Il ne nomme aucun autre
  membre, ni le point de rencontre du trajet de quelqu'un d'autre.
- L'effacement annule ses trajets, rend ses places et la retire des listes d'attente. Les personnes qui comptaient sur
  elle sont prévenues, comme pour toute annulation. Le refaire ne trouve plus rien.
