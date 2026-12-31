<!-- phil-dev source-sha256=7062ff9e71a912f911668ae89c0c8b0491f2acdde11603c49492e4ad6483a08c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/donations-bundle` seront consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/fr/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- Accepte `phil/commerce-bundle` 0.9, la version mineure qu'ouvre sa branche principale, ainsi que 0.8.

## 0.1.1-alpha - 2026-12-29

### Sécurité

- Demande `phil/commerce-bundle` 0.8, et n'accepte plus les versions antérieures, où MySQL et MariaDB prenaient l'une pour
  l'autre deux commandes dont les numéros diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.
- Refuse `phil/commerce-subscription-bundle` avant la 0.6 : sur MySQL et MariaDB, l'abonnement de `Ann` était trouvé
  pour `ann`. Exécutez sa migration sur MySQL et MariaDB.

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.1.0-alpha - 2026-12-26

### Ajouté

- `Fund` et `ConfiguredFunds` : les fonds de `phil_donations.funds`, leurs bornes dans une seule devise, jusqu'à huit
  montants suggérés, les dons mensuels, et `TipPolicy`, un pourboire à la plateforme suggéré après zéro, jamais
  présélectionné.
- `FundingGoal`, `GoalBasis` et `GoalStanding` : un solde ou le budget d'une année, un montant de départ recueilli
  ailleurs et des paliers qui sont les jalons d'un objectif de `phil/milestones` ; recueilli, cible, pourcentage,
  reste, et l'objectif rappelé dans un message. `ProgressBar` : logarithmique sous 30 %, puis linéaire. `Goals` les
  compte d'après les magasins.
- `DonationSellables` : un don est une ligne de commerce de type `donation`, vendue à zéro, son montant au choix du
  donateur dans les bornes du fonds, avec un hommage, un message privé par défaut et l'anonymat en options ; un
  pourboire est une ligne de type `donation_tip` sous sa propre catégorie de taxe. `DonationLine` lit et écrit leurs
  identifiants.
- `DonationPurchases` : les dons d'une commande enregistrés une fois payée, une seule fois, et `DonationReceived`
  diffusé ; le premier don mensuel ouvre son `Pledge`, un prélèvement suivant le fait avancer. `DonationRefunds` : un
  remboursement retiré de chaque don de sa commande au prorata, pourboire compris, et `DonationRefunded` diffusé.
- `Pledge` et `Pledges` : des engagements mensuels dus à leur jour, le dernier jour d'un mois plus court à sa place,
  dans le fuseau horaire de leur début ; les engagements dus, la pause sans rattrapage, la reprise et l'annulation.
- `DbalDonations`, `DbalPledges`, `DonationTables` et `SchemaListener` : les tables `phil_donation` et
  `phil_donation_pledge` par DBAL, ajoutées au schéma que génère l'ORM. `InMemoryDonations` et `InMemoryPledges`.
- `PledgeBilling` et `SubscriptionBilling` : les mois d'un engagement prélevés par `phil/commerce-subscription-bundle`
  quand il est inscrit. Les engagements ouverts continuent quand leur fonds ferme aux dons mensuels.
- Les courriels qui suivent un don, envoyés par un processus de Messenger : le remerciement, avec l'objectif rappelé, et
  l'avis d'un don fait au nom de quelqu'un, sans le montant, son adresse effacée une fois envoyé. `DonorDirectory` dit
  qui sont les donateurs.
- Les reçus fiscaux officiels d'un organisme de bienfaisance enregistré par `phil/receipt-email` : un par don, ou un
  seul pour les dons d'une année, `tax_receipts.period`, demandé par `phil:donations:tax-receipts`.
- `DonationPaymentReceipts` : les reçus de paiement envoyés par courriel omettent le message, le nom au nom duquel un
  don est fait et l'adresse à aviser.
- Une adresse web est refusée dans le nom au nom duquel un don est fait, qui part à un tiers.
- Sur MySQL et MariaDB, les identifiants se comparent octet par octet : les commandes `A-1` et `a-1` font deux dons.
- Les demandes d'accès et d'effacement de `phil/privacy-bundle`, et la conservation des adresses à aviser d'un don.
- Les mots des lignes, de leurs options et des courriels dans le domaine de traduction `phil_donations`, en anglais et
  en français.
- `DonationRefused`, chaque refus avec sa raison.
- La cible de fuzz `donation-line`.
- La recette Flex, qui inscrit le bundle.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
- Exige `phil/ddd-bundle` 0.5 et `phil/ddd` 0.1, le vocabulaire commun des bundles qui ont une couche Domain :
  `DonationRefused` implémente `Phil\Ddd\Exception\DomainError`, et `DonationReceived` implémente
  `Phil\Ddd\Event\DomainEvent`, avec l'heure du don, `$receivedAt`.
