<!-- phil-dev source-sha256=d73b29b228b3a73c7c68b3d10cebfcf96b5dcd9287cd251c2eb06a781ea85336 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/waitlist-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

**À la mise à niveau :** si l'application avait enregistré son propre exportateur ou effaceur sous le nom de module
`waitlist`, retirez-le : phil/privacy-bundle refuse deux modules du même nom.

### Sécurité

- Avec `phil/privacy-bundle` 0.6.4 ou plus récent, les entrées d'un participant font partie de ses demandes d'accès et
  d'effacement ; elles manquaient aux deux, et un effacement déclaré fait laissait son identifiant dans la table et sa
  place dans la file. L'effacement retire le participant des listes, dont les places sont offertes au suivant, et
  supprime ses entrées. Voir [Données personnelles](doc/fr/waitlists.md#données-personnelles).

### Ajouté

- Le port `ParticipantEntries`, qui lit et supprime toutes les entrées d'un participant.

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.

## 0.3.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.2](doc/fr/installation.md#mise-à-niveau-depuis-02). Sur PostgreSQL, il n'y a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, `ann` ne reçoit plus l'inscription d'`Ann`, ni la liste du sujet `S-1` pour `s-1` : les
  participants et les sujets ne fixaient aucune collation, si bien qu'ils ignoraient la casse. `BinaryKeysListener` leur
  donne `utf8mb4_bin`.
- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.

### Modifié

- `doctrine/dbal` passe des dépendances de développement aux dépendances : l'écouteur des clés lit ses plateformes. L'ORM
  l'installe déjà.
- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.

## 0.2.2-alpha - 2026-12-26

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.8, la version mineure qui sort avec lui, et
  aucune plus ancienne.

### Sécurité

- Refuse `phil/notifications-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.7, la version mineure publiée le 2026-12-16,
  et aucune plus ancienne.

### Corrigé

- Une offre dure le temps prévu autour d'un changement d'heure, quand l'horloge est dans un fuseau qui en a un : l'écart
  était d'une heure.

## 0.2.0-alpha - 2026-12-15

### Ajouté

- `Waitlists::extend()` garde une offre jusqu'à une échéance plus tardive, sous le verrou de la liste : l'entrée garde
  ses places, et l'offre n'expire qu'à la nouvelle échéance, jamais à l'ancienne. Une entrée sans offre est refusée avec
  `RefusalReason::NoOffer`, une offre dont l'échéance est venue avec `RefusalReason::OfferExpired`, une échéance qui
  n'est pas plus tardive avec `InvalidWaitlist`. L'événement `OfferExtended` suit, et l'option
  `notifications.extended` nomme son type de notification, nul par défaut ; chaque prolongation est une notification à
  part.

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.5, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

## 0.1.0-alpha - 2026-11-27

### Ajouté

- `Waitlist` et `Entry`, mappés dans Doctrine par des attributs de façon autonome, leurs moments en UTC ; une liste par
  sujet, une sorte et un identifiant ; chaque valeur bornée, un participant étant un identifiant et jamais une adresse
  courriel.
- `Waitlists` : ouvre la liste d'un sujet ; inscrit sous le verrou de la liste, s'inscrire deux fois rendant la même
  entrée ; donne la position d'une entrée avec `Standing` et les places d'une liste avec `ListCount` ; énumère les
  entrées par rang.
- Les places libérées par l'application et offertes aux entrées suivantes, chacune gardant son offre jusqu'à une
  échéance tirée de la fenêtre d'offre de la liste ; les places qui ne conviennent à personne retenues jusqu'à ce que
  quelqu'un convienne, ou reprises.
- Les offres acceptées avant leur échéance, déclinées, rendues par une entrée qui part, ou échues par
  `Waitlists::lapseExpired()` et la commande `phil:waitlist:lapse`, liste par liste ; les places rendues vont aussitôt
  aux entrées suivantes.
- Le port `OfferPolicy`, `FirstInLine` par défaut et `FirstThatFits` ; le choix de la politique est vérifié.
- Le mode tirage : rien n'est offert avant le tirage, puis les entrées sont classées par le SHA-256 d'un germe publié et
  de leur identifiant, celles qui s'inscrivent ensuite derrière elles.
- Les refus, `WaitlistRefused` avec sa `RefusalReason`, et `NotFound`.
- Les événements `EntryJoined`, `PlaceOffered`, `OfferAccepted`, `OfferDeclined`, `OfferLapsed`, `EntryLeft` et
  `WaitlistDrawn`, avec des identifiants seulement.
- Les notifications des participants par phil/notifications-bundle, une intégration facultative : un type par
  événement, envoyé seulement quand il est déclaré à ce bundle.
- Les options `offer_window`, `max_places`, `policy`, `batch` et `notifications`, et la recette Flex.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
