<!-- phil-dev source-sha256=e8bf5eaa772378f7afbcb19ef7ab4824c8439e016c25134b3f72df27b9c6611e -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/user-secrets-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.4.0-alpha.

### Sécurité

- La documentation rangeait les secrets sous `getUserIdentifier()`, souvent une adresse courriel : un effacement par le
  bundle de vie privée les laissait en place, et le titulaire suivant de l'adresse les obtenait. Elle prend maintenant
  l'identifiant de `DataSubjectUser::dataSubjectIdentifier()`, et `UserSecrets::store()` refuse un propriétaire qui
  contient un `@` : l'[installation](doc/fr/installation.md#migrer-depuis-03) dit comment déplacer les secrets déjà
  rangés.
- Avec Doctrine, un secret supprimé pendant l'actualisation de son jeton était quand même remis à la tâche.
- Un jeton obtenu pendant que son secret était révoqué, supprimé ou effacé est aussi révoqué auprès de son service :
  seul l'ancien l'était, et l'autorisation pouvait y rester ouverte.
- `SecretValue` ne montre plus sa valeur dans `dump()` ni dans le profileur.

### Ajouté

- `RefreshInTransaction`, levée par `accessToken()` quand une actualisation est due dans une transaction, avant l'appel
  au service : une annulation ramenait un jeton d'actualisation que le service avait consommé.

- `phil:user-secrets:verify` ouvre chaque secret, quelle que soit sa clé, sans rien écrire, et liste par propriétaire, par
  nom et par clé maîtresse ceux qui ne s'ouvrent pas. Jusqu'ici, seule une rotation vers une nouvelle clé les donnait.
  Depuis le code, `SecretVerification::verify()` rend un `VerificationReport`.

### Modifié

- `StoredSecretRepository` gagne `inTransaction()`, qu'un stockage à vous implémente.
- Sur MySQL et MariaDB, `BinaryKeysListener` associe `owner` et `name` en `utf8mb4_0900_bin`, qui demande MySQL
  8.0.17, et en `utf8mb4_nopad_bin` sur MariaDB, et non plus en `utf8mb4_bin`, comme les autres clés de la famille.
  Lancez `doctrine:migrations:diff` ; aucune clé ne change, puisqu'aucune des deux colonnes n'a jamais contenu
  d'espace.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

## 0.3.0-alpha - 2026-12-15

### Modifié

- `ext-mbstring` n'est plus exigée.

### Sécurité

- Les propriétaires sont comparés octet par octet. Sur MySQL et MariaDB, dont les collations par défaut confondent la
  casse et les accents, le propriétaire `alice` trouvait, révélait, remplaçait, supprimait ou effaçait les secrets de
  `Alice` : `BinaryKeysListener` associe `owner` et `name` en `utf8mb4_bin`, et une ligne que le stockage rend pour un
  autre propriétaire ou un autre nom est traitée comme absente, quels que soient le stockage et sa collation (audit
  P-4). Lancez `doctrine:migrations:diff` ; l'[installation](doc/fr/installation.md#migrer-depuis-02) dit comment
  trouver un secret qu'un propriétaire a enregistré par-dessus la ligne d'un autre.
- Une révocation échouée journalise la classe de l'exception et son code entier dans `exception_code`, et non plus son
  message caviardé dans `reason` : le diagnostic d'un connecteur peut porter le jeton encodé, échappé ou tronqué, ce
  qu'aucun caviardage ne prévoit (audit P-69).
- Une actualisation ne ramène plus un justificatif que le propriétaire a remplacé entre-temps. Chaque enregistrement
  donne à la ligne un nouveau `consent`, que les actualisations gardent ; un jeton actualisé à partir d'un justificatif
  dont la ligne ne porte plus le consentement est abandonné, et le nouveau justificatif est utilisé, ou actualisé à son
  tour (audit P-77). `StoredSecret::renew()` prend une valeur actualisée sous le même consentement.

## 0.2.2-alpha - 2026-12-08

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.

### Sécurité

- Le motif que journalise une révocation échouée garde une URL par sa seule origine, `[redacted]` tenant lieu de son
  chemin comme de sa requête et de son fragment : un point de terminaison de révocation peut porter un compte ou un
  jeton dans son chemin.

## 0.2.1-alpha - 2026-11-29

### Sécurité

- Un révocateur qui échoue est journalisé avec un message fixe, le service, la classe de l'exception et son message
  caviardé, jamais avec l'exception elle-même : le diagnostic d'un connecteur qui portait le jeton qu'il envoyait, une
  URL signée ou un en-tête `Authorization` n'atteint plus le journal. Le caviardage retire les jetons du secret
  lui-même, les informations d'utilisateur, la requête et le fragment des URL, les valeurs des schémas d'identification
  et des champs nommés comme un identifiant, et les longues chaînes opaques, et garde une seule ligne d'au plus
  240 caractères. Une valeur scellée qui ne s'ouvre pas est journalisée de la même façon. `ext-mbstring` est exigée.

## 0.2.0-alpha - 2026-11-24

Les instants sont écrits et lus en UTC, quel que soit le fuseau horaire du processus.

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- `doctrine/dbal` est exigé, et non plus seulement pour le développement : le stockage Doctrine nomme les types de ses
  paramètres.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `symfony/polyfill-php86` 1.43) et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4).

### Sécurité

- Les instants de `phil_user_secret` — expiration, création, modification, dernière utilisation, révocation — sont
  écrits et lus en UTC, quel que soit le fuseau horaire du processus PHP, comme `datetime_utc_immutable`, et la
  comparaison et échange passe ses instants avec le même type : un serveur web, une commande et un *worker* dans des
  fuseaux horaires différents lisent le même instant, et une expiration ne peut plus se déplacer de quelques heures. Le
  type SQL ne change pas ; une base écrite hors de l'UTC est convertie une fois
  ([Migrer depuis 0.1](doc/fr/installation.md#migrer-depuis-01)).

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Domain\ValueObject\Owner`, `SecretName`, `ServiceName`, `SecretValue` — une chaîne secrète qui s'imprime comme
  `[redacted]`, est un paramètre sensible et refuse la sérialisation — et `SealedSecret`, dont le premier octet nomme
  son `Domain\Encryption\SealedFormat` : `Algorithm` (3), écrit, son deuxième octet étant le `SealedAlgorithm` —
  `KeyManagementAes256Gcm` (1) —, et `KeyManagement` (2), lu ; `InvalidSecret` pour une valeur mal formée.
- `Domain\Credential\ApiKey` et `OAuthToken` — jeton d'accès, jeton d'actualisation, expiration, portées ; l'expiration
  dans une tolérance ; un jeton actualisé gardant le jeton d'actualisation précédent — derrière `Credential` et
  `CredentialKind`.
- `Domain\Model\StoredSecret`, la ligne de la table `phil_user_secret` clé par propriétaire et nom, son octet de format
  répété dans une colonne : scellée, rescellée, changée de clé, révoquée avec sa valeur effacée, son utilisation datée ;
  `RevokedSecret`. `Domain\Contract\StoredSecretRepository`, le port du stockage, qui trouve les secrets d'une autre clé
  ou d'un autre format en une passe au-delà du dernier lu, les compte par clé, relit une ligne en contournant tout
  cache, et enregistre une ligne par une comparaison et échange sur sa valeur scellée.
- `Application\Contract\EnvelopeCipher`, le port du chiffrement d'enveloppe sous une clé maîtresse nommée, qui nomme son
  algorithme.
  `Infrastructure\KeyManagement\KeyManagementCipher`, sa seule implémentation : l'adaptateur vers le composant
  expérimental KeyManagement de Symfony (`symfony/key-management`, exigé), une clé de données par valeur enveloppée par
  un KMS, la ligne comme données authentifiées supplémentaires, chaque échec du KMS transformé en `UnreadableSecret` ou
  `SealingFailed` avec l'exception du KMS comme exception précédente. `Application\Encryption\Envelope` : le
  propriétaire, le nom, le service et la sorte scellés à côté de l'identifiant et vérifiés à son ouverture, un en-tête
  de format et d'algorithme authentifié avec la ligne, chaque valeur ouverte selon son en-tête, les valeurs du format
  antérieur toujours ouvertes, `key_id` la clé maîtresse telle que configurée ; `UnknownKey`, `UnreadableSecret`,
  `SealingFailed`.
- `Application\UserSecrets` : stocker, lister sans les valeurs, lire par un `SecretAccess` du propriétaire avec sa
  finalité, les lectures typées d'une clé d'API et d'un jeton OAuth actualisé par le `TokenRefresher` de l'application
  quand il expire dans la tolérance, révoquer, retirer, effacer un propriétaire ; `SecretNotFound`,
  `WrongCredentialKind`, `ExpiredToken`. Une actualisation s'exécute sous le `Application\Contract\RefreshLock` quand
  il y en a un, relit la ligne et n'actualise que si aucun autre processus ne l'a fait, et enregistre le jeton par une
  comparaison et échange, en quelques tentatives au plus ; `RefreshConflict`. Un jeton OAuth révoqué, retiré ou effacé
  est révoqué auprès de son service par le `Application\Contract\TokenRevoker` de l'application (RFC 7009) une fois
  disparu localement, un échec journalisé et audité, jamais levé.
- `Infrastructure\Lock\SymfonyRefreshLock`, le verrou d'actualisation sur le composant Lock de Symfony
  (`symfony/lock`, facultatif), un verrou par secret détenu un temps borné.
- `Application\KeyRotation` : chaque secret d'une autre clé maîtresse, ou d'un format antérieur, scellé de nouveau sous
  la clé courante dans le format courant, lot par lot, chaque valeur écrite par une comparaison et échange pour qu'une
  ligne stockée, actualisée ou révoquée entre-temps reste telle que l'autre processus l'a faite ; une valeur qui ne
  s'ouvre pas nommée par propriétaire et nom pendant que les autres changent de clé ; ce qui reste compté par clé.
  `Application\RotationReport`.
- Des points d'audit : `SecretEvent` et `SecretEventKind` — y compris la révocation auprès du service et son échec —
  remis par `AuditTrail` à chaque `SecretAuditor` ;
  `Infrastructure\Audit\LoggerAuditor` les écrit dans un journaliseur PSR-3.
- Des stockages Doctrine et en mémoire.
- La configuration `phil_user_secrets` : la clé maîtresse courante, le KMS — le client par défaut du composant ou un
  client nommé par son service —, le stockage, le gestionnaire d'entités, la tolérance d'actualisation, la fabrique de
  verrous et la durée pendant laquelle une actualisation détient son verrou, les événements journalisés ; les
  actualiseurs de jetons, les révocateurs de jetons et les auditeurs autoconfigurés ; le mappage Doctrine ajouté au
  début. `Infrastructure\DependencyInjection\KmsPass` arrête le conteneur, avec un message qui dit quoi changer, quand
  le KMS n'est pas défini ; `RefreshLockPass` donne à `UserSecrets` la fabrique de verrous de FrameworkBundle, ou celle
  qui est nommée, quand elle est définie.
- Les commandes `phil:user-secrets:generate-key`, qui imprime une clé maîtresse pour un DSN `sodium://` local, et
  `phil:user-secrets:rotate`, qui échoue quand une valeur ne s'est pas ouverte et compte ce qui reste avec
  `--dry-run`.
- `Infrastructure\Privacy\UserSecretsPrivacy` : le module `user_secrets` de `phil/privacy-bundle`, qui exporte la liste
  des secrets d'une personne sans les valeurs et les efface avec le compte.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README ; les écrans du propriétaire laissés à
  l'application, avec ce qu'ils appellent.
- La recette Flex dans `recipe/0.1` : les deux bundles enregistrés, le KMS local et la clé courante configurés, et un
  `USER_SECRETS_KEY_2026` vide dans `.env`.
