<!-- phil-dev source-sha256=f84914cae29f7712d3697f194ac984035e10cc0de3bf20ac583814d8e8fb5af9 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/checkin-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.1-alpha.

### Sécurité

- Une règle d'admission n'appelle plus `constant()` ni `enum()` : quiconque écrit les règles, comme l'équipe d'un
  événement dont les règles sont gardées en base, pouvait interroger toute constante de l'application, un oui ou un non
  à la fois. `min()`, `max()` et `count()` restent. **Une règle qui appelle l'une des deux ne s'analyse plus** : dans la
  configuration, elle arrête la construction en nommant son point de contrôle ; venue d'un fournisseur, elle refuse
  toute entrée. Donnez plutôt la valeur par les `attributes` : voyez [Règles](doc/fr/configuration.md#règles).

## 0.6.0-alpha - 2026-12-29

### Ajouté

- Le poste avertit l'équipe quand une personne entre alors que sa présence était à vérifier, en ligne ou hors ligne, et
  ne retient personne : les cibles facultatives `toConfirm` et `confirm`, l'action `#confirm`, `data-to-confirm`,
  l'événement `confirmed` et le libellé `toConfirm`, en anglais et en français. Sans la cible, l'avertissement va avec le
  résultat. **Ajoutez les deux cibles à votre page** : voyez
  [Une présence à confirmer](doc/fr/javascript.md#une-présence-à-confirmer).
- `POST /scan` répond `toConfirm`, et l'événement `checked` le porte.

### Modifié

- Demande `phil/checkin` 0.4, qui dit quand une présence est à vérifier.

### Corrigé

- Le registre dit qu'une présence est à vérifier quand une sortie lue hors ligne est synchronisée après le retour de la
  personne, comptée comme sortie alors qu'elle était sur le site, ou quand une personne à l'intérieur s'est vu refuser sa
  sortie, son titre révoqué ou la porte n'étant pas la sienne. Les lectures déjà inscrites sont lues de la même
  façon : aucune migration.
- `POST /scan` répond `attendance.toVerify`, et le poste le garde : hors ligne comme en ligne, une personne dont la
  présence est à vérifier peut sortir.

## 0.5.0-alpha - 2026-12-26

### Ajouté

- `DeskConfig::for()` donne au contrôleur `batchLimit`, la valeur d'`offline.batch_limit`.
- Le poste compte les lectures hors ligne auxquelles le serveur répond `rejected` ou `collision`, qui quittent le
  journal sans être enregistrées : affichées dans la cible facultative `unrecorded`, une région dynamique, ou dans
  `state` sans elle, en anglais et en français, dans `data-unrecorded`, et dans l'événement
  `phil--checkin-bundle--checkin-desk:unrecorded`, qui ne porte que des nombres. Avant, le poste disait `En ligne` et
  personne ne savait qu'une entrée manquait.
- Les libellés `pendingOne`, `unrecorded` et `unrecordedOne`.
- `data-list-kept`, et `liste non gardée : ne fermez pas cette page` dans `state`, libellé `listNotKept`, quand
  l'appareil n'a pas pu garder le manifeste, ou ne le garde que dans la mémoire de la page. Avant, le poste disait
  `En ligne` et, ouvert de nouveau sans réseau, il n'avait plus de manifeste, ou un ancien.

### Corrigé

- Avec `offline.batch_limit` sous 500, un journal plus long que la limite ne quittait jamais l'appareil : le contrôleur
  envoyait jusqu'à 500 lectures, le serveur les refusait en entier, et le même envoi recommençait chaque minute jusqu'à
  ce que les lectures soient trop vieilles. Le contrôleur envoie maintenant autant de lectures que le serveur en prend.
- Dans `localStorage` ou en mémoire, une lecture décidée pendant l'écriture d'un autre changement du journal pouvait se
  perdre, ou une lecture déjà synchronisée revenir. Un changement est maintenant lu et écrit d'un coup, sous un verrou
  que les onglets partagent dans `localStorage`, et une valeur que le navigateur ne parvient pas à lire ne vide plus le
  journal.
- Le passage de `localStorage` à IndexedDB n'abandonne plus un journal que le navigateur n'a pas pu lire, ni une
  lecture qu'un autre onglet a écrite pendant le déplacement.
- Une lecture décidée hors ligne et la présence qu'elle modifie sont gardées ensemble ou pas du tout. Écrites l'une
  après l'autre, un magasin qui refusait la seconde laissait un titulaire déjà admis dont la lecture n'arrivait jamais
  au serveur, et un magasin qui refusait la première laissait le titre d'accès entrer de nouveau.
- Quand le serveur avait enregistré le journal mais que son rapport se perdait, le manifeste suivant comptait ces
  lectures et le poste les comptait encore : un billet à deux entrées, utilisé une fois, était refusé. Le poste garde
  maintenant son manifeste, tant qu'il est valide, jusqu'à l'arrivée du rapport.
- Un manifeste frais et les présences des lectures encore dans le journal sont écrits dans une même transaction : une
  page fermée entre les deux n'admet plus un titulaire de nouveau.
- Les lectures d'un titre d'accès répondu par `phil-checkin:lookup` ne sont plus comptées deux fois quand un manifeste
  frais arrive avant leur envoi.
- Une seule lecture en attente donne `1 scan à envoyer`, et non plus `1 scans à envoyer`.

## 0.4.0-alpha - 2026-12-18

### Ajouté

- `profiles` : le profil des appareils — `kiosk`, `scanner` ou `desk` de `phil/checkin` — par défaut et par point de
  contrôle, ou répondu par l'`Application\Contract\DeviceProfiles` de l'application nommé dans `profiles.provider` ; le
  service reçoit un alias pour que les écrans de l'application, comme une recherche par nom, l'interrogent.
- `DeskConfig::for()` donne au contrôleur le profil et ses `actions` ; le contrôleur s'y tient.

### Modifié

- `CheckInRecorded::synchronised()` prend le `CheckIn` que la synchronisation a écrit, au lieu de la lecture, du point
  de contrôle, de l'appareil et du conflit.
- Exige `phil/checkin` 0.2.1-alpha, pour `SyncReport::recorded()` et les profils d'appareil ; les versions antérieures
  ne sont plus acceptées.
- Le profil par défaut est `scanner` : entrées, sorties, hors ligne et libellés, comme avant.
- Accepte `phil/checkin` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.1.

### Sécurité

- Un journal qui répète un identifiant pour une autre lecture ne cache plus la lecture inscrite aux écouteurs de
  `CheckInRecorded`, et n'en transmet plus une jamais inscrite : le point d'entrée transmet les inscriptions que la
  synchronisation a écrites, jamais les lectures envoyées. Avant, les états étaient rapprochés des lectures par
  identifiant, le dernier l'emportant : une lecture inscrite, puis une collision sous son identifiant, ne transmettait
  rien, et une lecture rejetée, puis une inscrite sous son identifiant, transmettait les deux.
- Les points de terminaison s'en tiennent à la liste fermée d'actions du profil de l'appareil, d'après la
  CVE-2026-131166 de pretix, où une borne pouvait chercher les participants par nom : un `kiosk` fait entrer, en ligne,
  et reçoit 403 `not_allowed` pour une sortie, un manifeste ou un journal ; ses réponses ne portent aucun libellé, et le
  contrôleur n'en affiche aucun, n'envoie aucune sortie et ne garde rien hors ligne. Le bundle ne cherche personne par
  nom ; la recherche d'une application ne sert qu'un `desk`.
- Hors ligne, un titre d'accès que le manifeste révoque reste révoqué quand un écouteur de `phil-checkin:lookup` répond
  pour son code : un code signé survit à sa révocation, et la réponse d'un écouteur pouvait l'admettre. Testé d'après la
  CVE-2026-127138 de pretix : un billet révoqué, le réseau coupé, la lecture refusée et journalisée comme révoquée.
- La documentation ne prête plus à `phil/qr-attendance` un écouteur de `phil-checkin:lookup` : aucun paquet n'y répond
  encore, et hors ligne un code signé que le manifeste ne contient pas est refusé.
- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.3.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/expression-language`, `symfony/http-foundation` et `symfony/security-core` en 8.2.2 : les versions de
  sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les
  avis corrigés : `symfony/expression-language` `CVE-2026-149633` (élevé) ; `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.

## 0.3.0-alpha - 2026-12-15

### Ajouté

- `DoctrineCheckInLedger` implémente `Phil\Checkin\Contract\AdmissionHistory` : les admissions de titres d'accès
  relues dans l'ordre de leur lecture, pour le bilan des passes de plusieurs jours de `phil/checkin`. Avec
  `store: doctrine` ou `memory`, le registre est aussi l'alias d'`AdmissionHistory` ; le registre propre à une
  application en fait l'alias lui-même.

### Modifié

- Exige `phil/checkin` 0.2.0-alpha, publiée en même temps que cette version, pour `AdmissionHistory` ; les versions
  antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-12-08

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6) et de chaque dépendance de
  développement (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `symfony/event-dispatcher-contracts` 3.8).
- Un passage envoyé sans `id` est consigné sous un UUID v7 tiré par `phil/checkin` (36 caractères en minuscules) au lieu
  de 32 chiffres hexadécimaux ; les identifiants tirés par les appareils ne changent pas.

## 0.2.0-alpha - 2026-11-18

Les identifiants de la table des enregistrements d'arrivée se comparent octet par octet sur MySQL et MariaDB. Voir
[Mise à niveau depuis 0.1](doc/fr/installation.md#mise-à-niveau-depuis-01).

### Modifié

- Sur MySQL et MariaDB, `DoctrineCheckInLedger::configureSchema()` donne à `id`, `credential_id`, `checkpoint` et
  `device` de `phil_checkin_scan` le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`, selon la plateforme de
  la connexion. PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà les octets.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, la présence d'un titre d'accès était
  confondue avec les lignes d'un titre qui n'en différait que par la casse : les entrées et la dernière direction d'un
  détenteur décidaient de l'admission de l'autre, et la clé unique du titre et de la séquence refusait le premier
  passage de l'autre.

## 0.1.1-alpha - 2026-11-14

### Ajouté

- Les règles de `rules.checkpoints` sont listées au collecteur d'expressions de Symfony par le service
  `phil_checkin.expression_language`, étiqueté `expression_language.compiled` avec les quatre variables que lit une
  règle : `bin/console lint:expressions` les vérifie, et hors du mode débogage le préchauffeur de cache les compile.
- `CheckpointRules::check()` : une règle gardée par l'application, vérifiée à son enregistrement avec le langage
  d'expressions avec lequel les règles sont évaluées.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `PhilCheckinBundle` et la configuration `phil_checkin` : les points de terminaison activés, l'horloge, le stockage
  des enregistrements d'arrivée, la connexion Doctrine, le catalogue, la politique, les règles d'admission et les bornes
  des appareils hors ligne, parmi lesquelles la force qu'un code doit avoir pour être porté par un manifeste, 64 bits
  par défaut.
- `CheckinServices` : les services étiquetés `phil_checkin.credential_resolver` interrogés ensemble, un
  `CredentialResolver` de l'application étiqueté par autoconfiguration ; la politique ; les règles, chacune vérifiée à
  la compilation du conteneur ; les postes des points de contrôle ; la synchronisation sur le catalogue nommé, ou sur
  les services étiquetés `phil_checkin.credential_catalog`, que l'autoconfiguration étiquette ; le registre aliasé en
  `CheckInLedger`.
- `CredentialCatalogs`, les catalogues étiquetés interrogés ensemble dans leur ordre, et `CredentialCatalogPass`, qui
  désactive les services hors ligne quand aucun catalogue n'est nommé ni étiqueté : un module branche son admission —
  billets, inscriptions, adhésions — avec un seul service qui est à la fois un résolveur et un catalogue, configuré par
  personne.
- Des règles d'admission dans l'ExpressionLanguage de Symfony : `AdmissionRules` et `CredentialAttributes`, les
  contrats des règles et de ce qu'elles lisent ; `ConfiguredAdmissionRules`, `NoCredentialAttributes` ;
  `CheckpointRules`, qui évalue une règle sur `credential`, `attributes`, `checkpoint` et `now`, en refusant à la
  moindre erreur ; `RuledCredentials`, qui ferme le point de contrôle à un titre que sa règle refuse et l'exclut du
  manifeste ; `CheckpointDesks`, le poste et l'émetteur de manifeste d'un point de contrôle, la règle appliquée aux
  entrées seulement.
- `CheckInRecorded` : chaque passage que consignent les points de terminaison, en ligne ou depuis un journal,
  distribué au répartiteur d'événements de l'application avec ses identifiants, sa direction, son résultat et son
  conflit.
- `DoctrineCheckInLedger` : les enregistrements d'arrivée dans la table `phil_checkin_scan`, clés par passage et
  uniques par titre et séquence, la présence calculée par deux requêtes pour n'importe quel nombre de titres ;
  `CheckInSchemaListener` ajoute la table au schéma que génère l'ORM.
- `CheckinController` et `config/routes.php` : les points de terminaison de passage, de manifeste et de
  synchronisation sur les postes des points de contrôle, qui ne répondent que lorsqu'ils sont activés, au contrôleur de
  poste du site, sur un point de contrôle auquel la sécurité de l'application accorde `PHIL_CHECKIN_SCAN`, jamais mis
  en cache, avec leurs erreurs sous la forme `{"error"}`, `weak_codes` pour un manifeste de codes trop faibles pour
  voyager avec sa clé.
- `CheckinRequest` et `CsrfProtectionPass` : l'en-tête du contrôleur, les métadonnées de récupération et le jeton CSRF
  sans état `phil_checkin`, listé parmi ceux de FrameworkBundle ; un conteneur sans protection CSRF s'arrête en disant
  quoi changer.
- `DeskConfig` et `Routes` : la configuration du contrôleur de poste pour un point de contrôle.
- Le contrôleur Stimulus `checkin-desk` : les codes d'un champ ou de `phil-checkin:code`, le résultat annoncé et
  distribué comme `checked`, chaque appareil hors ligne de son côté sans relais sur le site, les décisions d'un
  manifeste trouvées par le HMAC-SHA256 du code avec WebCrypto, les codes qu'il ne détient pas proposés à la page par
  `phil-checkin:lookup`, la présence répondue en ligne gardée pour le hors-ligne, un journal envoyé une fois en ligne et
  appliqué de nouveau à un manifeste frais, les libellés en anglais et en français, chargé sur les pages qui
  l'utilisent (`"fetch": "lazy"`) ; sa feuille de style, les deux servis par AssetMapper par sa propre extension.
- Le stockage de l'appareil : IndexedDB, puis `localStorage`, puis la mémoire de la page ; le manifeste écrit une fois
  et chaque passage dans une transaction ; une écriture refusée signalée au personnel ; ce que `localStorage` gardait
  déplacé dans IndexedDB dès son ouverture, un journal fusionné passage par passage ; ses limites documentées.
- Le test du poste dans Chrome avec Panther : en ligne, hors ligne depuis IndexedDB, synchronisé une fois de retour ; le
  test DOM du contrôleur sous l'exécuteur de tests de Node.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
