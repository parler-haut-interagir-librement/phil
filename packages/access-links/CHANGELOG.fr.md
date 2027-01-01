<!-- phil-dev source-sha256=b24880958b1d86db1ea8f05131274afe3083b380c00633242df4f2ccb143957c -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/access-links` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Corrigé

- Un lien personnel porte son paramètre une seule fois, même si l'adresse de la page l'avait déjà.

## 0.3.0-alpha - 2026-12-26

### Ajouté

- `Contract\ErasableInvitations`, qu'implémentent les deux magasins : les invitations d'un destinataire lues ou
  supprimées, celles auxquelles un enregistrement a répondu supprimées, et les expirées supprimées un lot à la fois, dans
  les campagnes dont le nom commence par un préfixe. `InvitationStore` garde ses méthodes, et les tables ne changent pas.

### Corrigé

- Sur MySQL et MariaDB, la même réponse envoyée deux fois dans la même seconde est enregistrée les deux fois : la seconde
  levait `InvitationClosed` alors que la réponse était gardée.

## 0.2.4-alpha - 2026-12-22

### Corrigé

- Un moment avec une fraction de seconde est arrondi à la seconde suivante autour d'un changement d'heure, quand
  l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

## 0.2.3-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.2.2-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Un lien ne s'ouvre plus jusqu'à une seconde avant son `validFrom` : le magasin DBAL garde des secondes entières et
  coupait la fraction, si bien qu'un début à `10:00:00.5` s'ouvrait à `10:00:00`. `invite()` arrondit désormais un
  `validFrom` fractionnaire à la seconde suivante, et fait commencer celui par défaut à la seconde de maintenant ;
  `DbalInvitationStore` arrondit aussi vers le haut le début de toute invitation qu'on lui remet. La clôture et
  l'expiration, arrondies vers le bas, ne peuvent que finir plus tôt.

## 0.2.1-alpha - 2026-12-01

### Modifié

- Les dépendances de développement demandent la dernière mineure de chaque dépendance (`doctrine/dbal` 4.6).

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.2.0-alpha - 2026-11-18

Les campagnes, les destinataires et les autres identifiants du magasin DBAL se comparent octet
par octet sur MySQL et MariaDB. Voir [Mise à niveau depuis 0.1](doc/fr/storage.md#mise-à-niveau-depuis-01).

### Modifié

- Sur MySQL et MariaDB, `DbalInvitationStore::configureSchema()` donne à `id`, `campaign` et `recipient` des
  invitations et à `hash` et `invitation_id` des liens le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`,
  selon la plateforme de la connexion. PostgreSQL et SQLite gardent leur valeur par défaut, qui compare déjà les
  octets.

### Corrigé

- Un destinataire était refusé comme déjà invité quand un destinataire de la même campagne ne différait de lui que par
  la casse ou les accents, `Member-7` après `member-7`, sous la collation par défaut insensible à la casse de MySQL et
  MariaDB ; et `counts()` additionnait des campagnes qui ne différaient que par la casse.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `LinkToken` : des jetons de 32 octets tirés d'un `Random\Randomizer` en Base64 sûr pour les URL sans remplissage, et
  leur lecteur strict.
- `TokenHasher` : le HMAC-SHA-256 d'un jeton, `$hmac-sha256$v=1$` et 64 chiffres hexadécimaux, sous une liste ordonnée
  d'au plus huit clés de 32 octets ou plus : la première hache, chaque clé retrouve ; `candidates()` et `matches()`
  avec `hash_equals()`.
- `Invitation` : un destinataire nommé par un identifiant stable, qui ne contient jamais `@`, invité à une campagne,
  avec son ouverture, sa clôture et son échéance, sa réponse d'au plus 4096 octets, sa première et sa dernière réponse,
  ses rappels et sa révocation ; `opensAt()` et `isEditableAt()`.
- `AccessLinks` : `invite()`, une invitation par destinataire et par campagne ; `reissue()`, jusqu'à seize liens par
  invitation ; `open()` sans effet de bord, qui donne un `InvitationAccess` ; `respond()` jusqu'à la clôture ;
  `revoke()`, `invitation()` et `counts()`, qui donne `CampaignCounts` ; `dueReminders()` et `remind()`, qui réclame
  le rappel avant d'émettre un nouveau lien vers le `ReminderSender` de l'application.
- `IssuedLink` : l'invitation, le jeton et l'adresse, jamais sérialisés ni montrés par `var_dump()`.
- `LinkFormat` : l'adresse de la page d'invitation avec le jeton dans un paramètre de requête, sur `phil/url`.
- `ReminderSchedule` : jusqu'à dix délais ISO 8601 après l'invitation, aucun à la clôture ni après.
- `Contract\InvitationStore` et `Contract\ReminderSender` ; `InMemoryInvitationStore` ; `Dbal\DbalInvitationStore` sur
  PostgreSQL, MySQL, MariaDB et SQLite : son schéma, un destinataire unique par campagne, les liens comptés en un seul
  `UPDATE` conditionnel, les réponses et les réclamations de rappel en un `UPDATE` conditionnel chacune, testé sur
  MySQL 8.4 et PostgreSQL 17.
- `Messenger\ReminderDispatcher`, `Messenger\SendInvitationReminder`, un message qui ne porte que l'identifiant de
  l'invitation, et `Messenger\SendInvitationReminderHandler`.
- Les exceptions sous `AccessLinksException` : `InvalidConfiguration`, `InvalidToken`, `LinkNotUsable`,
  `InvitationClosed`, `AlreadyInvited`, `UnknownInvitation`.
- La cible de fuzz `link-token`.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
