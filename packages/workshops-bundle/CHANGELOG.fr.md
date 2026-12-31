<!-- phil-dev source-sha256=83931da12ad7811b2e48c439dee27a892bdaffed7f8b3a32f84908a96af57cb5 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/workshops-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

**À la mise à niveau :** si l'application avait enregistré son propre exportateur ou effaceur sous le nom de module
`workshops`, retirez-le : phil/privacy-bundle refuse deux modules du même nom.

### Sécurité

- Avec `phil/privacy-bundle` 0.6.4 ou plus récent, les inscriptions d'un participant font partie de ses demandes d'accès
  et d'effacement ; elles manquaient aux deux, et un effacement déclaré fait laissait son identifiant dans la table.
  L'effacement annule les inscriptions aux séances à venir, dont les places redeviennent libres, et remplace le
  participant par un pseudonyme aléatoire sur les autres. Voir [Données
  personnelles](doc/fr/registrations.md#données-personnelles).

### Ajouté

- Le port `ParticipantRegistrations`, qui lit toutes les inscriptions d'un participant.

### Modifié

- Les dépendances de développement prennent `phil/waitlist-bundle` 0.4, sa dernière version de sécurité, et aucune
  antérieure.
- Refuse `phil/waitlist-bundle` avant la 0.4, sa dernière version de sécurité, quand il est installé.

## 0.2.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.1](doc/fr/installation.md#mise-à-niveau-depuis-01). Sur PostgreSQL, il n'y a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, `ann` qui s'inscrit après `Ann` a sa propre inscription, et ne lit ni n'annule plus celle
  d'`Ann` : la colonne des participants ne fixait aucune collation, si bien qu'elle ignorait la casse et les accents.
  `BinaryKeysListener` lui donne `utf8mb4_bin`.
- Une inscription n'est jamais donnée à un participant qui ne diffère que par des espaces finales, que `utf8mb4_bin`
  ignore.
- Refuse `phil/waitlist-bundle` avant la 0.3.0-alpha quand il est installé, où MySQL donnait à un participant
  l'inscription d'un autre ; les versions antérieures ne sont plus acceptées.

### Modifié

- Les dépendances de développement prennent `phil/waitlist-bundle` 0.3, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `Workshop`, `WorkshopSession` et `Registration`, mappés dans Doctrine de façon autonome, leurs moments en UTC et
  rendus sur l'horloge de la séance ; chaque valeur bornée, un participant étant un identifiant et jamais une adresse
  courriel.
- `Workshops` : crée des ateliers ; planifie, déplace, redimensionne et annule des séances ; inscrit et annule sous le
  verrou de la séance ; compte les places avec `SeatCount`. S'inscrire deux fois rend la même inscription ; une
  inscription ne prend que les places libres que personne ne réclame, et la capacité ne descend jamais sous les places
  prises et offertes.
- Le port `SeatClaims` : les places libres que réclame une liste d'attente, offertes ou demandées par ceux qui
  attendent.
- L'intégration facultative de `phil/waitlist-bundle`, dans `Integration\Waitlist` : une liste d'attente par séance,
  `SessionWaitlists` pour s'y joindre et accepter ses offres en inscriptions confirmées, `WaitlistSeatClaims`, et
  l'écouteur qui équilibre la liste quand des places se libèrent ou qu'une entrée la quitte, et la ferme quand la séance
  est annulée.
- Les refus, `RefusalReason`, et les statuts en anglais et en français par `RefusalMessages`.
- Les événements `RegistrationConfirmed`, `RegistrationCancelled`, `SessionResized`, `SessionRescheduled` et
  `SessionCancelled`, avec des identifiants seulement.
- Les options `max_seats` et `waitlist`, et la recette Flex.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
