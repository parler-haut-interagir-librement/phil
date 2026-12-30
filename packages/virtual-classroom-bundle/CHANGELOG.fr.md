<!-- phil-dev source-sha256=9d9df3b30a28fea30cc2beeb156877a96792e7b62aede5586e75a90ea1a57b95 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/virtual-classroom-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.10-alpha.

### Modifié

- Les exigences de développement prennent `phil/courses-bundle` 0.11, la version mineure qu'ouvre sa branche principale,
  et aucune plus ancienne.

### Sécurité

- Refuse `phil/courses-bundle` avant la 0.11 : l'effacement d'une personne laissait ses inscriptions, sa progression et
  ses demandes de seconde chance. Exécutez sa migration, puis refaites les effacements.

## 0.1.9-alpha - 2026-12-29

### Modifié

- Les dépendances de développement prennent `phil/courses-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.

### Sécurité

- Refuse `phil/courses-bundle` avant la 0.10 : sur MySQL et MariaDB, ces versions prenaient l'un pour l'autre deux
  apprenants dont les identifiants diffèrent par la casse. Exécutez sa migration sur MySQL et MariaDB.

## 0.1.8-alpha - 2026-12-26

### Modifié

- La documentation demande BigBlueButton 3.0.41 ou 4.0.3 au moins, qui corrigent une fuite de présentations entre
  salles, et dit que ces versions n'envoient plus l'assiduité ni les enregistrements prêts à une adresse interne.
- Les dépendances de développement prennent `phil/courses-bundle` 0.9, la version mineure qu'ouvre sa branche
  principale, et aucune plus ancienne.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Sécurité

- Refuse `phil/courses-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.1.7-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Refuse `symfony/security-core` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand
  l'application l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions
  antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627`.

## 0.1.6-alpha - 2026-12-16

### Modifié

- Exige `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.
- Les dépendances de développement prennent `phil/courses-bundle` 0.7 et `phil/privacy-bundle` 0.6, les versions
  mineures publiées le 2026-12-11, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.5-alpha - 2026-12-11

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.4-alpha - 2026-12-08

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

### Sécurité

- `WebhookController` lit une notification avec `RequestBody::read()` de phil/safe-http : un `Content-Length` au-delà
  de `MAX_BYTES` est lu comme du texte, pour qu'une longueur trop grande pour un entier soit elle aussi refusée avant
  qu'un octet soit lu, et le corps est lu jusqu'à un octet au-delà du plafond, pas plus loin. Requiert
  `phil/safe-http` 0.3.0-alpha.

## 0.1.3-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/courses-bundle` 0.6 et `phil/privacy-bundle` 0.4, les versions
  mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de ces
  bundles.

### Sécurité

- Requiert `phil/virtual-classroom` 0.1.2-alpha, qui n'accepte plus les versions vulnérables de ses propres
  dépendances ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-29

### Sécurité

- `WebhookController` vérifiait son plafond de 1 Mio après avoir lu tout le corps quand aucun `Content-Length` n'était
  envoyé. Il lit le flux jusqu'à un octet au-delà du plafond, pas plus loin, et répond `413` au-delà.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Les dépendances de développement acceptent `phil/courses-bundle` 0.3 et `phil/privacy-bundle` 0.3, les versions
  mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de ces
  bundles.
- Requiert la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6, `symfony/service-contracts` 3.8), et
  de chaque dépendance de développement (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4).

### Sécurité

- La recette Flex écrivait dans `.env` une valeur d'exemple de `BBB_SECRET`. La recette écrit la variable vide, avec
  un commentaire sur l'endroit où trouver le secret du serveur, et le service d'un serveur BigBlueButton ou Jitsi
  auto-hébergé refuse à sa construction un secret qui commence par `change-me` ou `changeme`
  (`Infrastructure\DependencyInjection\ServerSecret`).
- Les preuves des adresses du webhook étaient le HMAC sous `webhook_secret` lui-même, `%kernel.secret%` par défaut,
  dont d'autres bundles tiraient leurs propres condensés. `WebhookSigner` dérive sa clé par HKDF-SHA256 sous
  `phil_virtual_classroom.webhook_address` (`WebhookSigner::USAGE`). Une adresse donnée à un serveur avant la mise à
  jour est refusée comme inconnue.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Domain\Model\Room` — identifiant, fournisseur, titre, enregistrement, plus longue durée, propriétaire, statut, clé
  de session, et quand elle a été planifiée, ouverte et terminée — et `Domain\Status\RoomStatus` (planifiée, ouverte,
  terminée) ; les exceptions `UnknownRoom`, `RoomClosed`, `UnknownProvider` et `InvalidRoom`, toutes
  `ClassroomException` ; les événements `ClassroomOpened`, `ClassroomEnded`, `ParticipantArrived`,
  `ParticipantDeparted`, `RecordingAvailable` et `AttendanceUpdated`, identifiants seulement.
- `Application\Classrooms` : `schedule()` sur un fournisseur, celui par défaut sinon, avec un propriétaire ;
  `joinUrl()`, la salle ouverte sur son serveur à la première entrée avec ses rappels ; `end()`, sur le serveur quand il
  le peut, la salle restant fermée ; `sync()`, les arrivées et les départs notés d'après les présences du serveur, une
  salle que le serveur ne connaît plus terminée, les enregistrements d'une salle enregistrée listés ; `receive()`, les
  événements d'une notification appliqués, ceux d'une autre salle que son adresse refusés, ceux de salles inconnues ou
  d'un autre fournisseur ignorés, un séjour signalé après la fin fermé avec la salle ; `attendance()`, un
  `AttendeeReport` par participant, de l'ouverture de la salle — ou de la première arrivée — à sa fin ; `recordings()`.
- `Application\Providers`, les serveurs de la configuration construits à la première demande ;
  `Application\WebhookSigner`, la preuve HMAC-SHA-256 de chaque adresse du webhook, par fournisseur, salle et canal ;
  les ports `Application\Contract\ClassroomStore`, `CurrentParticipant` et `CallbackUrls`.
- `Infrastructure\Dbal\DbalClassroomStore` et `ClassroomTables` : trois tables sous un préfixe configurable, les
  identifiants en `utf8mb4_bin` sur MySQL et MariaDB et dans la collation `C` sur PostgreSQL, les moments en
  horodatages Unix, une arrivée dans un séjour connu n'en commençant aucun ; `ClassroomSchemaListener` pour le schéma
  que génère l'ORM ; `InMemoryClassroomStore`, vidé entre les requêtes.
- `Infrastructure\Http\JoinController` : une redirection 303 vers le lien du participant, jamais mise en cache, sans
  référent ; 403, 404, 410 et 503 avec `Retry-After`. `WebhookController` : la preuve vérifiée, 1 Mio au plus, 401 pour
  une notification que le fournisseur refuse, 204 sinon. Les routes dans `config/routes.php`.
- `Infrastructure\Routing\RoutedCallbackUrls`, les adresses absolues de la fin et des événements signés d'une salle,
  aucune sur `localhost` à moins de la permettre ; `Infrastructure\Security\SecurityCurrentParticipant`, l'utilisateur
  authentifié par son identifiant, un modérateur par un rôle configurable, une adresse courriel ne nommant personne.
- `Infrastructure\Courses\VirtualClassroomActivity`, le type d'activité `virtual_classroom` de phil/courses-bundle,
  étiqueté `phil_courses.activity_type` — réglages `provider`, `record`, `duration`, `threshold` ; la salle de
  l'activité planifiée à son premier lancement et ouverte dans une fenêtre à elle —, et `CoursesCompletion`, l'activité
  terminée pour chaque apprenant inscrit dont la part d'une session terminée atteint son seuil, 75 % par défaut.
- `Infrastructure\Privacy\ClassroomPrivacy`, les séjours d'une personne dans les demandes d'accès et d'effacement de
  phil/privacy-bundle.
- Les commandes `phil:virtual-classroom:sync` et `phil:virtual-classroom:webhook-url` ; le message `SyncRoom`,
  identifiants seulement, et son gestionnaire.
- La configuration : des fournisseurs de type `bigbluebutton`, `jitsi`, `jaas` ou `service`, le magasin, la connexion,
  le préfixe des tables, l'horloge, le client HTTP, le secret du webhook, le rôle de modérateur, le service du
  participant, les modules de cours et de vie privée.
- Le banc d'essai `AttendanceBench` : une notification de 600 événements, le rapport de 300 participants.
- La recette Flex dans `recipe/0.1` : le bundle, sa configuration et ses routes sous `/virtual-classroom`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; `CONTRIBUTING.md`, `SECURITY.md` et
  `CODE_OF_CONDUCT.md`.
