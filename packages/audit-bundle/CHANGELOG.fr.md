<!-- phil-dev source-sha256=72944e80dd289601e0c97cf279ecb91476e6b9168edb91a33c2eeb98ed32c7a8 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/audit-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.0-alpha.

**À la mise à niveau :** si l'application avait enregistré son propre exportateur ou effaceur sous le nom de module
`audit`, retirez-le, ou réglez `phil_audit.privacy: false` : phil/privacy-bundle refuse deux modules du même nom. Relisez
un premier export avant de le remettre.

### Ajouté

- Avec `phil/privacy-bundle` 0.6.4 ou plus récent, ce qu'une personne a fait et ce qui a touché son compte sont dans
  l'export de ses données. Son effacement appelle votre `PersonalValueEraser`, nommé par
  `sources.doctrine.personal_values_eraser` ; les lignes et l'identifiant du compte restent, et le rapport le dit. Voir
  [La demande d'une personne](doc/fr/commitments-and-erasure.md#la-demande-dune-personne).

### Modifié

- N'exige plus que `phil/ddd`, et non `phil/ddd-bundle`, dont il ne se servait pas. Une application qui emploie
  elle-même `phil/ddd-bundle` l'exige dans son propre `composer.json`.
- Les dépendances de développement acceptent `phil/tenancy-bundle` 0.5, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.4.

### Corrigé

- `OtlpLogExporter` lit la réponse du collecteur : les faits qu'il refuse en répondant `200` sont inscrits au journal
  comme une erreur, avec leur nombre, leur segment et la raison donnée. Ils manquaient au tableau de bord sans que rien
  ne le dise. Le bundle exige maintenant `psr/log` et `ext-mbstring`.
- `DashboardFeed::feed()` partage sa limite entre les segments. Les premiers, quand ils la remplissaient toujours,
  empêchaient les autres d'être envoyés.

## 0.4.3-alpha - 2026-12-29

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.4.2-alpha - 2026-12-26

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Une ancre illisible est signalée : `JsonLinesAnchorStore::anchors()` lève `UnreadableAnchors`, avec le fichier et le
  numéro de la ligne, pour une ligne abîmée, un fichier qui ne peut pas être lu ou un stockage qui n'est pas monté.
  Une ligne abîmée était sautée et un fichier illisible était lu comme vide : une piste réécrite avec son fichier
  d'ancres passait pour bonne. `phil:audit:verify` échoue alors, avec la raison dans `error` de son JSON, et
  `phil:audit:purge` ne supprime rien. Un fichier dont les lignes abîmées étaient sautées jusqu'ici fait échouer la
  vérification : restaurez-le depuis son stockage.
- Refuse `phil/tenancy-bundle` avant la 0.4.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.4.1-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/tenancy-bundle` 0.3, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.4.0-alpha - 2026-12-18

### Ajouté

- `phil:audit:verify --format=json` écrit chaque segment avec son état et ses ruptures, puis le nombre d'alarmes et de
  ruptures expliquées et si la piste tient ; jamais les faits d'une ligne. Le code de sortie est inchangé.
- Une extension de Symfony AI Mate, par l'`extra.ai-mate` de `composer.json` : l'outil `phil-audit-verify` donne ce
  rapport à un agent de code, exécuté par la console de l'application. `symfony/ai-mate` est suggéré, 1.0 bêta ou plus
  récente. Voir `doc/hash-chain.md`.
- `AuditQuery::inTransaction()` lit toutes les lignes d'une unité de travail. La transaction reste dans la charge, et
  le hachage de la ligne ne change pas : MySQL et MariaDB tirent de la charge une colonne virtuelle `transaction_id`,
  PostgreSQL une colonne stockée, chacune indexée ; SQLite est lu sur la charge elle-même. Une ligne nomme une
  transaction quand sa charge est un objet JSON dont `transaction_id` est un identifiant de 1 à 64 caractères
  (`Domain\Chain\Transaction`). Une table créée avant reçoit la colonne à la prochaine différence de schéma ; sur
  PostgreSQL, l'ajouter réécrit la table.
- Avec `transaction_id`, un message envoyé à un transport porte l'unité de travail qui l'a envoyé dans un
  `TransactionStamp`, et le worker qui le traite rouvre cette unité : la requête et ce que ses messages ont fait
  partagent un même `transaction_id`. Un tampon qui n'est pas un identifiant ouvre une unité à lui.
- Chaque événement enregistré sous un compte emprunté par le changement d'utilisateur de Symfony porte
  `impersonator_identifier`, l'identifiant `AuditActor` du compte qui a emprunté, par le nouveau port
  `ImpersonatorResolver` et son adaptateur `SecurityImpersonatorResolver`, inscrit avec SecurityBundle.

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Les dépendances de développement acceptent `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.2.

### Sécurité

- Refuse `symfony/http-foundation`, `symfony/http-kernel`, `symfony/security-core`, `symfony/security-http` et
  `symfony/workflow` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à l'exécution quand l'application les
  a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/security-http`
  `CVE-2026-149632` (élevé), `CVE-2026-149629`, `CVE-2026-151728` et `CVE-2026-151739` ; `symfony/workflow`
  `CVE-2026-151742`.

## 0.3.1-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.

### Sécurité

- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.3.0-alpha - 2026-12-15

### Sécurité

- Le fichier JSON Lines de l'alimentation (`feed.json_lines`) est créé avec un mode à lui, quel que soit l'umask du
  processus : `feed.json_lines_mode`, `'0600'` par défaut, `'0640'` ou `'0660'` pour un collecteur qui le lit par son
  groupe. Un fichier trouvé ouvert à plus que ce mode, comme une rotation peut le recréer, ne reçoit rien : le lot
  échoue et est renvoyé une fois le mode corrigé. Sous un umask de `0022`, le fichier était lisible par tous les
  comptes locaux, avec les acteurs, les enregistrements, les locataires et les actions qu'il contient (audit P-95).
  `JsonLinesFactExporter` prend le mode en deuxième argument.

### Ajouté

- La purge (`phil_audit.purge`, `phil:audit:purge`) : les segments dont la dernière ligne est plus vieille qu'une durée
  de conservation sont retirés en entier une fois qu'une ancre tient leur première ligne et leur tête, la purge
  consignée d'abord dans un segment de service (`audit.purges`) dans l'encodage propre au bundle (`Purge`, type
  `purge`) ; les ancres restent, et la vérification retire du contrôle celles des lignes retirées d'après cette
  consignation. `SegmentPurger` est le port qui supprime, `DbalSegmentPurger` son adaptateur, sur une connexion à lui
  au besoin.
- Un panneau **Audit trail** dans le profileur de Symfony, en débogage : les lignes enregistrées pendant la requête,
  leurs faits et leurs hashes, jamais leur charge (`AuditDataCollector`).

### Modifié

- Accepte `phil/ddd-bundle` 0.4, la version mineure qu'ouvre sa branche principale, ainsi que 0.3.

## 0.2.0-alpha - 2026-12-11

### Ajouté

- Des sources automatiques, chacune derrière sa clé sous `phil_audit.sources` et éteinte par défaut : les changements
  des entités Doctrine `Auditable` (champs `#[AuditPersonal]` en engagements salés, leurs sels confiés à un
  `PersonalValueKeeper` ou jetés ; champs `#[AuditIgnore]` et liste `ignore` laissés de côté), les événements de
  Security (connexion, échec, déconnexion, changement d'utilisateur), la fin des commandes console avec leur code de
  sortie, et les messages Messenger envoyés, traités et en échec.
- `transaction_id: true` : la charge de chaque événement porte l'identifiant aléatoire de la requête, de la commande ou
  du message de worker auquel il appartient (`TransactionScope`, `TransactionIds`).
- Demande `ext-sodium` et `symfony/service-contracts`.
- Le guide de lecture montre les événements récents d'un compte : une requête par acteur, segment et préfixe d'action
  sur une période, lue avec `each()` et arrêtée tôt, comme `phil/identity-provider-bundle` lit sa page d'activité
  récente.

## 0.1.3-alpha - 2026-12-08

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.
- Les dépendances de développement exigent `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les
  versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.

## 0.1.1-alpha - 2026-11-24

### Ajouté

- Les lectures de données sensibles : `Facts::read($what, $subject, $actor, $tenant)` construit les faits d'une
  lecture, l'action `read.` suivie de ce qui a été lu, en nommant toujours l'enregistrement lu ; `Facts::READ_PREFIX` et
  `Facts::isRead()` ; `AuditTrail::recordRead()` en consigne une ; `AuditQuery::reads()` ne garde que les lectures. Le
  [guide de lecture](doc/fr/reading.md#lectures-de-données-sensibles) dit quand consigner une lecture et quel volume
  attendre.
- La [correspondance avec l'ASVS 5.0](doc/fr/asvs.md).
- Des tests d'une horloge dans un autre fuseau horaire, à travers le stockage et la vérification, et de la fin de
  l'heure avancée ; de faits contenant un retour de chariot, un octet NUL, une séquence d'échappement de terminal ou un
  autre caractère de contrôle, refusés à l'écriture et non intacts une fois stockés.

### Modifié

- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8,
  `doctrine/dbal` 4.6, `symfony/http-client-contracts` 3.8).

## 0.1.0-alpha - 2026-11-14

### Ajouté

- La chaîne d'empreintes : `AuditRow`, `RowKind`, `Anchor`, `Domain\Contract\AuditRowRepository` (avec
  `first($segment)` et `rowsAfter($segment, $sequence, $limit)`), `Domain\Exception\ChainConflict`, `ChainVerifier`,
  `ChainBreak` ; les faits par lesquels chaque ligne est indexée et que couvre son empreinte, `Facts` et `Subject`
  (action, acteur, sujet, locataire : des identifiants, un acteur jamais une adresse courriel), et une ligne dont le
  segment, la version ou les faits contiennent un saut de ligne n'est pas intacte ; les ports
  `Domain\Contract\CanonicalSerializer` (port seulement ; aucune implémentation fournie, volontairement (une porte à
  sens unique)), `Domain\Contract\AnchorWriter` (port seulement) et `Domain\Contract\AnchorReader`. La vérification
  calcule l'empreinte de la charge utile telle que stockée. `ChainVerifier` lit les lignes une seule fois et ne garde
  que les têtes ancrées qu'il trouve, la première empreinte et les lignes de discontinuité : la mémoire ne croît pas
  avec le segment, et chaque ancre est une recherche. Les ancres qui tiennent sont triées par période une seule fois,
  la suivante après une ancre perdue est trouvée par une recherche dichotomique, et la dernière tête trouvée répond de
  chaque discontinuité. Une tête ancrée perdue n'est acceptée que lorsqu'une ligne de discontinuité consignée après la
  période de cette ancre, et pas plus tard que l'ancre suivante qui tient encore, est couverte par cette ancre ; dès
  qu'un segment a des ancres, une ligne de discontinuité qu'aucune ancre ne couvre est une rupture. Une rupture qu'une
  discontinuité explique est quand même retournée, marquée `explained` (`ChainBreak::isAlarm()`).
- Une chaîne par site : `SiteSegment`, le segment d'un locataire (le segment nommé, `.t-` et 32 chiffres
  hexadécimaux, 128 bits, du SHA-256 du locataire, avec des vecteurs de test ; un nom de segment d'au plus
  29 caractères) ; avec `site_segments`, `AuditTrail` consigne les lignes de chaque locataire, et la discontinuité d'un
  site, dans son propre segment ; `ChainVerifier` refuse dans un segment de site une ligne d'un autre locataire, ou
  d'aucun, en calculant le condensé de chaque locataire une seule fois par segment ; `ChainStatus` ne montre à un
  locataire que ses propres segments ; `TrailVerification` et `phil:audit:verify --tenant` vérifient un seul site ;
  `SegmentStatus::site()` et `base()`.
- L'alimentation des tableaux de bord : `DashboardFeed`, qui envoie les faits consignés depuis sa position dans chaque
  segment, lus sur la clé un lot à la fois, au moins une fois, bornés par exécution, avec `lag()` ; `ExportedFact`, des
  identifiants seulement et jamais une charge utile ; les ports `FactExporter` et `FeedCheckpoints` ;
  `JsonLinesFactExporter`, `OtlpLogExporter` (des journaux OpenTelemetry par OTLP/HTTP et JSON, les redirections jamais
  suivies, le point de terminaison lu par `phil/url` à la compilation du conteneur), `DbalFeedCheckpoints` et la table
  `phil_audit_feed`, dont les positions ne font qu'avancer ; `ExportFailed` ; `phil:audit:feed`, et `FeedOnRecorded`,
  qui alimente après chaque message `AuditRecorded`.
- `Domain\Commitment\Salt`, `Domain\Commitment\Commitment`.
- `AuditTrail`, qui marque une ligne du locataire courant et avertit l'`AuditNotifier` une fois qu'elle est consignée,
  `Anchoring`, qui lit la première ligne et la ligne de tête de chaque segment, et `TrailVerification`.
- Le côté lecture : `AuditQuery` (acteur, action ou préfixe d'action, sujet ou type de sujet, segment, locataire,
  période semi-ouverte, ordre, taille de page), `Cursor`, `AuditPage`, le port `AuditLogReader` ; `AuditLog` (`page()`,
  `history()`, `row()`, `each()`), limité au locataire courant, qui vérifie chaque ligne qu'un lecteur répond à la
  requête avec `===` (`AuditQuery::matches()`) ; `ChainStatus`, `SegmentStatus` et `ChainState` pour un visualiseur.
- Les ports `TenantScope`, `ActorResolver`, `AuditNotifier` et `PayloadReader`, les interfaces `AuditActor` et
  `Auditable`, et le message `AuditRecorded`, qui ne porte que le segment et la séquence d'une ligne.
- `DbalAuditRowRepository`, sa table — les faits dans des colonnes qui leur sont propres, un index pour chaque façon de
  lire ; le locataire, l'acteur et l'identifiant de l'enregistrement dans la collation binaire de MySQL et MariaDB
  (`utf8mb4_bin`) ou la collation `C` de PostgreSQL, pour qu'un locataire ne lise jamais les lignes d'un autre — et son
  écouteur de schéma (`AuditTable::configure($schema, $platform)`, `AuditTable::binaryCollation()`) ;
  `DbalAuditLogReader`, qui pagine sur la clé et ne garde que les lignes qui passent la requête avec `===`, et
  `ScanningAuditLogReader` ; `JsonLinesAnchorStore`.
- `WorkflowAuditListener`, `MessengerAuditNotifier`, `TenancyTenantScope` et `SecurityActorResolver`, chacun
  enregistré quand son composant l'est, et `ContextPass`, qui retire un adaptateur dont le service manque.
- Les clés `connection`, `serializer`, `anchor_writer`, `anchor_reader`, `anchor_file`, `dispatch_bus`,
  `workflow_segment`, `site_segments` et `feed` (`name`, `batch`, `exporter`, `json_lines`, `otlp`, `checkpoints`).
  L'horloge est exigée : `AuditTrail` et `AnchorCommand` reçoivent une `ClockInterface` avant leurs arguments
  facultatifs, et le bundle câble le service `clock` du conteneur, sans se rabattre sur l'heure du système.
- `phil:audit:anchor` et `phil:audit:verify`, qui affiche les ruptures qu'une discontinuité explique, marquées
  `explained` ; un tel segment se lit `holds, with N explained break(s) to review`, et la commande échoue sur elles
  comme sur des alarmes tant que `--accept-explained` n'est pas donné, une fois qu'elles ont été examinées ; une alarme
  la fait échouer avec ou sans l'option.
- Les bancs d'essai du vérificateur, du lecteur et de l'alimentation, et les cibles de fuzz `cursor-token` et
  `site-segment`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
