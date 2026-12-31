<!-- phil-dev source-sha256=c39acbc33182b0f8ac18e7b3da068ffdbf547b11aa3cb8e4aa6c5d1e564365d4 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/scheduling-poll-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.1-alpha.

### Modifié

- Exige `phil/poll-bundle` 0.6, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.5.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [Mise à niveau depuis
0.4](doc/fr/installation.md#mise-à-niveau-depuis-04). Sur PostgreSQL, il n'y a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, l'export et l'effacement du compte `ann` ne prennent plus les réponses, le nom et l'adresse
  d'`Ann` : la colonne des comptes ne fixait aucune collation, si bien qu'elle ignorait la casse et les accents.
  `BinaryKeysListener` lui donne `utf8mb4_bin`, ainsi qu'à celle des organisateurs.
- Ni l'un ni l'autre ne prend ce qui est à un compte qui ne diffère que par des espaces finales, que `utf8mb4_bin`
  ignore.

## 0.4.0-alpha - 2026-12-26

### Ajouté

- `rate_limit`, la limite de la page publique d'un sondage : 30 personnes par 10 minutes se joignent à un sondage depuis
  un réseau, activée par défaut. Au-delà, la page répond 429 avec `Retry-After` et garde ce qui a été saisi.
- La recette de la 0.4, dans `recipe/0.4`.

### Modifié

- Accepte `phil/access-links` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.
- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.11, la version mineure publiée avec elle, et aucune
  plus ancienne.
- **Rupture.** `Domain\Contract\RespondentRepository::add()` prend le plus grand nombre de répondants que son sondage peut
  avoir, et dit si le répondant a été ajouté : un dépôt de l'application compte et écrit d'un seul geste atomique.
- **Rupture.** Dans l'environnement `prod`, le conteneur d'une application qui sert les pages ne se construit pas tant que
  la limite compte dans une réserve de cache propre à chaque serveur, ce qu'est `cache.app` par défaut. Nommez une réserve
  sur un stockage partagé dans `rate_limit.cache_pool`, ou réglez `rate_limit.single_server: true` quand l'application
  tourne sur un seul serveur.
- Exige `phil/rate-limit` 0.2, la version mineure qu'ouvre sa branche principale, et aucune plus ancienne.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Sécurité

- La page publique d'un sondage est limitée : quiconque avait son adresse pouvait s'y joindre sans fin, et prendre toutes
  les places.
- Des personnes qui se joignent à un sondage au même moment ne dépassent plus `max_respondents` : les places sont comptées
  de nouveau à l'écriture du répondant, sous un verrou de la ligne du sondage. Qui n'y trouve plus de place est refusé
  comme avant, et l'invitation créée pour lui est révoquée.
- Exige au moins `phil/calendar-sync` 0.1.8-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.0-alpha - 2026-12-22

### Modifié

- **Rupture.** Les pages dessinent la recette `Select` de `phil/ux-kit-bundle` là où elles dessinaient
  `NativeSelect`, que le kit y a fondue : installer `select` au lieu de `native-select`. Le contrôle est le même
  `select`, sous le `data-slot` `select`, ses options sous `select-option`.
- Les dépendances de développement prennent `phil/ux-kit-bundle` 0.10, la version mineure qui sort avec lui, et aucune
  plus ancienne.

### Corrigé

- Un créneau qui finit à minuit reste sur son jour autour d'un changement d'heure, quand l'horloge est dans un fuseau
  qui en a un : l'écart était d'une heure.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.
- Exige `phil/poll-bundle` 0.5.0-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.3-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/poll-bundle` 0.4.4-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.2-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/privacy-bundle` 0.6 et `phil/ux-kit` 0.9, les versions mineures
  publiées le 2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/mailer` et `symfony/mime` en 8.2.2 : les versions de
  sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les
  avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726`
  (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/mailer` `CVE-2026-149610` et
  `CVE-2026-151733` ; `symfony/mime` `CVE-2026-149604` (élevé), `CVE-2026-149605` (élevé), `CVE-2026-149606` (élevé),
  `CVE-2026-149607` et `CVE-2026-149608`.
- Exige `phil/access-links` 0.2.2-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/calendar-sync` 0.1.5-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.
- Exige `phil/email-address` 0.1.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.1-alpha - 2026-12-11

### Sécurité

- Exige `phil/poll-bundle` 0.4.3-alpha, publiée en même temps que cette version, qui exige Symfony UX 3.9 ; les versions
  antérieures ne sont plus acceptées.
- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

## 0.2.0-alpha - 2026-12-01

### Ajouté

- Le *handler* de `SendChosenDate` gère un transport Mailer qui dépasse la limite de son propre `rate_limiter` : il rend
  l'avis et lève une `RecoverableMessageHandlingException` dont le délai est celui du limiteur, aussi quand le propre
  *handler* de Mailer pour `SendEmailMessage`, laissé sans acheminement, l'a enveloppée, pour que Messenger renvoie le
  courriel dès que le limiteur le permet. Voir [La clôture](doc/fr/closing.md#le-courriel-et-son-fichier-icalendar).

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- L'horaire `phil_scheduling_poll` est avec état par défaut : le bundle ajoute au début `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_scheduling_poll` de Symfony 8.2, pour qu'un *worker*
  qui redémarre reprenne là où le précédent s'est arrêté, envoie une seule fois une exécution manquée, et s'exécute sous
  le verrou `scheduler_phil_scheduling_poll` de `lock.factory` quand ce service existe. Le propre
  `scheduler.schedules.phil_scheduling_poll` de l'application l'emporte sur ces options ; la documentation explique
  comment partager le bassin et le verrou entre les hôtes.

### Retiré

- `schedule.cache` et `schedule.lock_factory`, et les arguments correspondants de `SchedulingPollSchedule` :
  `scheduler.schedules.phil_scheduling_poll` fixe le bassin et le verrou de l'horaire. Le paquet n'exige plus
  `symfony/lock` ni `symfony/cache-contracts` ; `symfony/lock` est suggéré pour le verrou.

### Sécurité

- Exige `phil/access-links` 0.2.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/calendar-sync` 0.1.3-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.1-alpha - 2026-11-25

### Modifié

- Les dépendances de développement acceptent `phil/ux-kit` 0.6, la version mineure de sa branche principale et aucune
  plus ancienne, pour que le paquet s'installe seul à côté de ce paquet.

### Corrigé

- La passe de compilation qui retire des *handlers* Messenger s'exécute avant celle de
  `symfony/messenger`, que Symfony 8.2 enregistre dans son propre bundle à la priorité par défaut : la construction du
  conteneur n'échoue plus avec un localisateur de *handlers* qui nomme un service retiré.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `SchedulingPolls` : des sondages de deux à cent dates, gardées en UTC avec un fuseau horaire pour les afficher, une
  échéance, une description et un lieu ; des répondants par leur seul nom, une adresse, un compte et une langue
  facultatifs, invités par l'organisateur ou se joignant depuis la page du sondage, jusqu'à `max_respondents`.
- Des liens personnels de `phil/access-links` vers la campagne `scheduling-poll:<poll>` : un jeton gardé sous forme de
  son empreinte à clé, ouvert sans effet de bord, émis de nouveau, révoqué, ouvrant pendant `link_lifetime` après
  l'échéance.
- Des réponses oui, au besoin ou non, une date omise répondue non, écrites en un seul `UPDATE` conditionnel tant que le
  répondant n'est pas révoqué et que le sondage est ouvert ; le fuseau horaire de chaque répondant.
- `AvailabilityCount` : les réponses comptées par le compte des choix de `phil/poll`, ordonnées par le plus de oui,
  puis le plus de au besoin, puis la date la plus proche, les égalités partageant leur rang.
- La clôture par l'organisateur sur une date, ou par l'horaire à l'échéance sur la meilleure date, sans date quand
  personne ne peut venir ; une seule écriture conditionnelle, la clôture qui l'emporte mettant en file
  `AnnounceChosenDate` et distribuant `DateChosen` ou `ClosedWithoutDate`.
- Le courriel de la date choisie, par des messages Messenger d'identifiants seulement : un `SendChosenDate` par
  répondant qui a répondu, chaque avis réclamé une seule fois et rendu quand le courriel échoue, dans la langue et le
  fuseau horaire du répondant, avec `event.ics` écrit par `phil/calendar-sync` ; `RespondentAddresses` pour les
  répondants qui ont un compte.
- `SchedulingPollViews` : la fiche du répondant et le tableau de l'organisateur ; l'organisateur voit les réponses avant
  la clôture quand le sondage le prévoit, les répondants selon sa `ResultsVisibility` de `phil/poll-bundle`.
- L'horaire `phil_scheduling_poll`, avec état dans un bassin de cache et verrouillé quand une fabrique de verrous est
  présente : les sondages dont l'échéance est passée clôturés, les noms, les adresses et les fuseaux horaires effacés
  `link_lifetime` après la clôture.
- `SchedulingPollPrivacy` : l'exportation et l'effacement d'une personne, par compte ou par adresse, par les contrats de
  `phil/privacy-bundle`.
- Le mappage Doctrine de `phil_scheduling_poll`, `phil_scheduling_poll_slot` et `phil_scheduling_poll_respondent`, les
  stockages sur Doctrine et en mémoire, et les tables des liens ajoutées au schéma généré.
- Les pages d'un répondant, `phil_scheduling_poll_join` et `phil_scheduling_poll_answer`, avec `no-referrer`,
  `private, no-store` et `noindex`, et un jeton CSRF facultatif ; les gabarits `answer`, `join` et `results`, un tableau
  de boutons radio utilisable au clavier et sans JavaScript, dessiné avec les recettes de la trousse PHIL UX, en anglais
  et en français.
- Les contrôleurs Stimulus `timezone`, les dates dans le fuseau que choisit le répondant, et `chosen`, l'événement DOM
  `scheduling-poll:chosen` qui joue la célébration de la trousse.
- La configuration `phil_scheduling_poll` : stockage, liens, durée de vie, répondants, horaire, courrielleur, vie privée
  et trousse.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- La recette Flex, dans `recipe/0.1`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
