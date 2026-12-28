<!-- phil-dev source-sha256=b80a7e94ddd3a5ee055395393853efe7b1a2e2c30ce3a2d7bc18605cc6d9049e -->
# Adhésions

## Niveaux et durées

Un niveau est un genre d'adhésion qu'offre l'organisme, configuré sous `phil_membership.levels`. Sa durée dit où
finit chaque période :

| Durée | Une période du 10 juin 2026, de 12 mois, finit |
|---|---|
| `anniversary` | le 10 juin 2027, à la même heure. Un mois à partir du 31 janvier finit le 28 ou le 29 février, jamais en mars. |
| `fixed`, ancrage `01-01` | le 1er janvier 2027 à minuit, dans le fuseau horaire de l'organisme. |
| `fixed`, ancrage `09-01` | le 1er septembre 2026 à minuit. |
| `lifetime` | jamais. |

Ce qu'ouvre un niveau — ses quotas, ses produits — se lit dans la configuration au moment de la question, sans jamais
être copié dans les adhésions : un produit ajouté à un niveau s'ouvre aussi à ses membres actuels.

## Statuts

`Membership::statusAt()` calcule le statut à tout instant à partir des dates de l'adhésion :

| Statut | Quand | En règle |
|---|---|---|
| `pending` | Avant le début de l'adhésion. | Non |
| `new` | Dans la première période que le membre ait jamais eue. | Oui |
| `current` | Dans une période suivante. | Oui |
| `grace` | Après sa fin, dans la période de grâce du niveau. | Oui |
| `expired` | Après sa période de grâce. | Non |
| `cancelled` | À partir de son annulation. | Non |

Un membre qui détient plusieurs adhésions se tient par la meilleure, et un membre rattaché se tient comme l'adhésion à
laquelle il est rattaché : `Standing::statusOf()` et `Standing::isMember()` lisent les deux.

Les statuts d'avant la suite en cours ne sont pas gardés : une date antérieure au dernier nouveau départ d'une
adhésion se lit comme `expired`.

## Ancienneté

Chaque adhésion garde deux dates, comme un registre des membres en a besoin :

- `memberSince` : le jour où le membre a adhéré pour la première fois, par cette adhésion ou une précédente de
  n'importe quelle provenance ;
- `continuousSince()` : le début de la suite jamais interrompue au-delà d'une période de grâce.

`Memberships::renew()` ajoute une période de la durée du niveau à une adhésion accordée à la main, achetée ou
importée. Pendant la période de grâce — ou avant la fin —, la nouvelle période commence où la précédente finissait, et
la suite continue. Après la période de grâce, une nouvelle suite commence le jour du renouvellement ; `memberSince` ne
bouge jamais.

## Provenances

Une adhésion vient d'une provenance, `Source` : un abonnement, un achat, un octroi à la main ou un import, avec la
référence de l'abonnement, de la commande ou de l'enregistrement. Un membre peut en détenir plusieurs côte à côte.

- `Memberships::extendFromSource()` accorde l'adhésion de la provenance, ou déplace sa fin : ce que fait chaque période
  payée d'un abonnement. Une période déjà comptée ne change rien, pour qu'un fait reçu deux fois compte une fois.
- `Memberships::endFromSource()` n'annule que les adhésions de cette provenance. Quand un abonnement prend fin,
  l'adhésion honoraire que détient aussi son membre reste.

Une adhésion payée par un abonnement le suit, et `renew()` la refuse.

### Cotisations payées par un abonnement

Avec phil/commerce-subscription-bundle, le bundle écoute ses événements :

- `SubscriptionRenewed`, pour une offre qu'un niveau nomme dans `offers` : l'adhésion de l'abonné par cet abonnement
  est accordée ou prolongée jusqu'à la fin de la période payée, au niveau que paie l'offre. Un changement de palier
  prend effet avec la période payée suivante, comme celui de l'abonnement.
- `SubscriptionEnded` : l'adhésion de cet abonnement est annulée.

Les événements partent avant que l'application ne fasse son `flush` ; l'application enregistre les adhésions avec
eux.

## Membres rattachés

Un niveau avec `attached_members` permet à son détenteur de rattacher autant de membres : `Memberships::attach()` et
`detach()`. Un membre rattaché se tient comme l'adhésion, dans la liste des membres, pour les produits et les quotas du
niveau, et peut s'en servir.

Avec `organizations: true`, phil/commerce-subscription-bundle lit ses organisations dans les adhésions : un membre
rattaché à une adhésion en règle appartient à son détenteur, et les fonctionnalités des abonnements du détenteur
s'ouvrent à lui.

## Usages

`Memberships::recordUse()` consigne un usage d'une adhésion — un billet, une réservation, une ligne de commande, comme
l'application le nomme — pour un bénéficiaire, avec une plage de temps facultative. Elle refuse :

- une adhésion qui n'est pas en règle ;
- un usage au-delà des `uses` du niveau ;
- un bénéficiaire autre que le détenteur et les membres rattachés, sauf si le niveau est `transferable` ;
- un usage dont la plage chevauche celle d'un autre usage, sauf si le niveau permet `parallel_use` ;
- un usage déjà consigné sous le même nom.

`Memberships::releaseUse()` rend un usage, une seule fois, après un remboursement ou une annulation.

## Quotas

`Standing::quota()` donne le quota d'une clé pour un membre à une date, et d'où il vient : le plus grand qu'accorde un
niveau en règle, avec ce niveau et cette adhésion, sinon les `default_quotas` de l'application, sinon zéro.
L'application l'annonce au membre, par exemple : « 2 billets d'invités, accordés par votre adhésion familiale ».

## Produits réservés aux membres

`Standing::mayBuy()` dit si un membre peut acheter un produit : n'importe qui, quand aucun niveau ne l'ouvre ; sinon
un membre en règle à l'un des niveaux qui l'ouvrent. L'application la consulte avant d'ajouter le produit à un panier.

## Cartes de membre

Chaque adhésion porte un code de carte : 128 bits aléatoires en hexadécimal, qui ne disent rien du membre. Le code QR
de la carte contient l'adresse de la route `phil_membership_card`, qui répond en JSON :

```json
{"status": "current", "in_good_standing": true, "level": "family", "valid_until": "2027-01-01T00:00:00-05:00"}
```

Un code inconnu répond 404 avec `{"status": "unknown"}`, comme un code mal formé. Les deux réponses partent avec
`Cache-Control: no-store`, `X-Robots-Tag: noindex` et `Referrer-Policy: no-referrer` : l'adresse est un jeton au
porteur.

## Rappels de renouvellement

`RenewalReminders::send()` émet `MembershipExpiring` pour chaque adhésion qui finit dans les
`reminders.days_before` jours, une fois par échéance : une adhésion renouvelée qui arrive de nouveau à échéance a de
nouveau son rappel. Les adhésions payées par un abonnement sont laissées de côté, puisque l'abonnement se renouvelle
de lui-même. La commande la lance, une fois par jour, par cron ou Symfony Scheduler :

```sh
bin/console phil:membership:remind-renewals
```

La commande écrit qui a eu son rappel, jusqu'à celui sur lequel un écouteur échoue, que le passage suivant prévient. Une
application qui appelle `send()` elle-même écrit ensuite, avec `flush()`, sinon les mêmes membres sont prévenus de nouveau.

L'écouteur de l'application envoie le message, par phil/notifications-bundle ou son propre envoi de courriel.

## La liste des membres

`Standing::roster()` liste les membres en règle à une date, détenteurs et membres rattachés, chacun une fois, une page
à la fois ; `Standing::countMembers()` les compte. Une assemblée les lit pour son corps électoral et son quorum.

## Événements

| Événement | Quand |
|---|---|
| `MembershipGranted` | Une adhésion est accordée. |
| `MembershipExtended` | Une adhésion est renouvelée ou prolongée ; il porte la nouvelle fin. |
| `MembershipCancelled` | Une adhésion est annulée, à la main ou avec son abonnement. |
| `MembershipExpiring` | Une adhésion finit bientôt ; il porte la fin. |

Chacun ne porte que des identifiants : l'adhésion, le membre, le niveau.
