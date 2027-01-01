<!-- phil-dev source-sha256=3a2b74bd90029fe7ebc9afe6833c5252d90b50051add5dd6de732fa363589623 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/access-codes` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Corrigé

- `AccessCodes::create()` garde la création et l'expiration à la seconde, comme le magasin DBAL. Pendant une fraction de
  seconde, un magasin acceptait un code que l'autre refusait, et un lot créé et expiré dans la même seconde ne se
  relisait plus : il est maintenant refusé.
- Un lien d'échange porte son paramètre une seule fois, même si l'adresse de la page l'avait déjà.

## 0.3.0-alpha - 2026-12-26

### Ajouté

- `Redemption::$redeemedByCaller`, vrai quand le code avait déjà été échangé par la même personne : un déblocage qui a
  échoué peut reprendre. La documentation montre `redeem()` et le déblocage dans une seule transaction.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- `CreatedBatch::writeCsv()` lève `CodesNotWritten` quand le fichier ne prend pas chaque ligne, sur un disque plein par
  exemple, et garde les codes à écrire de nouveau. La méthode annonçait chaque code et les oubliait tous.

### Sécurité

- **Rupture.** `AccessCodes::create()` tire 100 000 codes au plus, au lieu d'un million : ils sont tous gardés en mémoire,
  avec leurs empreintes. Le dernier argument d'`AccessCodes`, `maxBatchSize`, relève cette borne jusqu'à `Batch::MAX_SIZE`,
  un million. Les lots déjà gardés se lisent, s'utilisent et se révoquent quelle que soit leur taille.

## 0.2.3-alpha - 2026-12-22

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.2.2-alpha - 2026-12-01

### Modifié

- Les dépendances de développement demandent la dernière mineure de chaque dépendance (`doctrine/dbal` 4.6).

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-11-20

Écrire un lot en CSV ne lève aucun avis d'obsolescence sur PHP 8.6.

### Corrigé

- `CreatedBatch::writeCsv()` formate lui-même chaque ligne et l'écrit avec `SplFileObject::fwrite()`, comme le fait
  `fputcsv()` sans caractère d'échappement, au lieu d'appeler `SplFileObject::fputcsv()`, marqué obsolète sur PHP 8.6.

## 0.2.0-alpha - 2026-11-18

Les identifiants des lots et les hachages des codes se comparent octet par octet sur MySQL et MariaDB. Voir
[Mise à niveau depuis 0.1](doc/fr/storage.md#mise-à-niveau-depuis-01).

### Modifié

- Sur MySQL et MariaDB, `DbalCodeStore::configureSchema()` donne à `id` des lots et à `hash` et `batch_id` des codes
  le jeu de caractères `utf8mb4` et la collation `utf8mb4_bin`, selon la plateforme de la connexion. PostgreSQL et
  SQLite gardent leur valeur par défaut, qui compare déjà les octets.

### Sécurité

- Sous la collation par défaut insensible à la casse de MySQL et MariaDB, révoquer le lot `Spring` révoquait aussi les
  codes non échangés du lot `spring`, ses compteurs additionnaient les deux, et ajouter `spring` après `Spring`
  échouait sur la clé primaire.

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `CodeAlphabet` : de 16 à 36 chiffres et lettres majuscules distincts, la Base32 de Crockford par défaut, le texte lu
  en majuscules sans traits d'union ni espaces, `O`, `I` et `L` pris pour `0` et `1` quand l'alphabet ne les a pas.
- `CodeFormat` : de 1 à 64 symboles aléatoires portant au moins 40 bits, `withEntropy()`, un symbole de contrôle Luhn
  mod N, des groupes de symboles à l'affichage ; `generate()` sur un `Random\Randomizer`, `parse()` de ce qu'une
  personne a tapé, borné à 256 caractères, et `display()`.
- `CodeHasher` : le HMAC-SHA-256 d'un code, `$hmac-sha256$v=1$` et 64 chiffres hexadécimaux, sous une liste ordonnée
  d'au plus huit clés de 32 octets ou plus : la première hache, chaque clé retrouve ; `candidates()` et `matches()`
  avec `hash_equals()`.
- `Batch` et `BatchCounts` : un lot nommé de 1 à 1 000 000 de codes avec une échéance facultative et sa révocation ;
  les codes au total, échangés, révoqués et inutilisés.
- `AccessCodes` : `create()` d'un lot de codes distincts tirés du générateur sûr, `redeem()` qui consomme une tentative
  d'un limiteur de débit de Symfony avant toute recherche et refuse un bénéficiaire qui contient `@`, `revoke()`,
  `batch()` et `counts()` ; `Redemption` et `RedemptionOutcome` : échangé, inconnu, déjà échangé, échu, révoqué, trop
  de tentatives.
- `CreatedBatch` : les codes en clair pour un seul usage, `writeCsv()` vers un `SplFileObject` avec des liens préremplis
  ou `takeCodes()`, jamais
  sérialisés, clonés ou montrés par `var_dump()`.
- `RedemptionLinks` : l'adresse de la page d'échange avec un code dans un paramètre de requête, sur `phil/url`.
- `Contract\CodeStore` et `CodeState` ; `InMemoryCodeStore` ; `Dbal\DbalCodeStore` sur PostgreSQL, MySQL, MariaDB et
  SQLite : son schéma, un lot ajouté en une seule transaction par 500 lignes par instruction, un échange en un seul
  `UPDATE` conditionnel, une révocation en une seule transaction, testé sur MySQL 8.4 et PostgreSQL 17 avec huit
  processus en course.
- Les exceptions sous `AccessCodesException` : `InvalidCode`, `InvalidConfiguration`, `CodesAlreadyTaken`,
  `UnknownBatch`.
- La cible de fuzz `code-format` et le banc d'essai d'un lot de 100 000 codes.
- La documentation dans `doc/`, un fichier par sujet, indexé par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
