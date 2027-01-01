<!-- phil-dev source-sha256=b86f376516e45ad3ba4b07ba86ace481a37c8ddf3a1341d676cd8bfdd24e8bd7 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/api-keys-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.6.0-alpha.

**À la mise à niveau :** si l'application avait enregistré son propre exportateur ou effaceur sous le nom de module
`api_keys`, retirez-le : phil/privacy-bundle refuse deux modules du même nom.

### Sécurité

- Avec `phil/privacy-bundle` 0.6.4 ou plus récent, les jetons d'un membre font partie de ses demandes d'accès et
  d'effacement ; ils manquaient aux deux, et un effacement déclaré fait laissait leurs noms, leur dernière adresse et
  des jetons qui ouvraient encore l'API. L'effacement les supprime. Voir [Données
  personnelles](doc/fr/tokens.md#données-personnelles).

### Ajouté

- Le port `OwnerTokens`, qui lit et supprime tous les jetons d'un propriétaire ; les deux stockages du bundle
  l'implémentent.
- `ScopeVoter` donne la raison de son vote, que montre le profileur : la portée qui manque, ou une requête qu'aucun jeton
  d'API n'authentifie.

### Corrigé

- Sur la page des membres, deux jetons de même nom n'ont plus le même bouton « Révoquer » pour un lecteur d'écran : il
  lit aussi la date de création et l'identifiant. Une copie de `_tokens.html.twig` reprend le nouveau texte du bouton.

### Modifié

- Les dépendances de développement acceptent `phil/api-contract-bundle` 0.4, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.3.

## 0.5.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne. Voir [De 0.4 à 0.5](doc/fr/upgrading.md#de-04-à-05). Sur
PostgreSQL, il n'y a rien à exécuter.

### Modifié

- Les dépendances de développement prennent `phil/rate-limit-bundle` à partir de la 0.3.3, sa dernière version de
  sécurité, et aucune plus ancienne.

### Sécurité

- Sur MySQL et MariaDB, les jetons d'`Ann` ne sont plus listés pour `ann`, avec leurs noms, leurs portées et leur
  dernier usage : `owner` ne fixait aucune collation, si bien qu'elle ignorait la casse et les accents.
  `BinaryKeysListener` lui donne `utf8mb4_bin`. Le stockage compare aussi la longueur du propriétaire, car cette
  collation ignore les espaces finales.

### Corrigé

- Sur un site qui connecte ses membres par adresse courriel sans nommer de `current_member`, créer un jeton sur la page
  des membres donnait une erreur 500. La page dit maintenant que le site ne peut pas le créer, avec le code `422`, et la
  raison est inscrite au journal comme une erreur. Un gabarit à vous lit `unavailable` : voir
  [Mise à niveau](doc/fr/upgrading.md). Le bundle exige maintenant `psr/log`.

## 0.4.0-alpha - 2026-12-26

### Sécurité

- Un jeton suivait l'identifiant de connexion de son membre : quand une adresse courriel passait à quelqu'un d'autre, le
  jeton de l'ancien titulaire ouvrait le compte du nouveau. `ApiTokens::create()` et `rotate()` refusent maintenant un
  membre dont l'identifiant contient `@`, et `current_member` nomme le service qui en donne un stable à la page des
  membres.
- La page des membres refuse une requête authentifiée par un jeton d'accès, qui pouvait se créer un jeton plus durable
  avec toutes les portées.
- `rotate()` ne redonne plus une portée que la configuration a retirée : elle lève `InvalidTokenValue` et laisse le
  jeton tel quel.
- `revokeAll()` révoque chaque jeton actif d'un propriétaire ; elle s'arrêtait aux 10 000 lignes les plus récentes,
  celles déjà révoquées comprises, même relancée.
- La page des membres montre toujours les jetons actifs : cent lignes plus récentes, même révoquées, les cachaient. Elle
  dit quand la liste est coupée.
- Une recherche échouée des clés de GitHub ne jette plus les clés valides déjà gardées, ce que toute requête non signée
  pouvait provoquer.
- Refuse `phil/usage-meter-bundle` avant la 0.1.5-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

### Ajouté

- `Application\Contract\CurrentMember` et l'option `current_member` ; `ApiTokens::listing()` et son `TokenListing` ;
  l'attribut du jeton de sécurité `_api_token_owner` ; la variable de gabarit `partial`.

### Modifié

- **Rupture** : `ApiTokenRepository` gagne `active()`, les jetons d'un propriétaire ni révoqués ni expirés. Le stockage
  d'une application l'implémente. Voir [Mise à niveau](doc/fr/upgrading.md).
- **Rupture** : `ApiTokens::REVOKE_ALL_LIMIT` est retirée.
- Les dépendances de développement acceptent `phil/rate-limit-bundle` 0.4, la version mineure qu'ouvre sa branche
  principale, en plus de la 0.2 et de la 0.3.
- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

## 0.3.0-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/api-contract` 0.2, la version mineure qui sort avec lui, et aucune
  plus ancienne.
- Un test tient la liste des jetons à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne.
  Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.
- `ApiTokenRepository` a une nouvelle méthode, `replace()`, l'écriture conditionnelle d'un renouvellement : une
  application qui a son propre stockage l'ajoute (voir [Points d'extension](doc/fr/extension-points.md)).
- Un jeton renouvelé avec un délai de grâce plus long que ce qui lui reste à vivre expire une seconde plus tôt qu'il ne
  l'aurait fait.

### Corrigé

- La durée de vie d'un jeton renouvelé et le délai de grâce de celui qu'il remplace durent le temps prévu autour d'un
  changement d'heure, quand l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Deux renouvellements d'un jeton au même moment ne donnent plus deux successeurs valides. Le renouvellement met fin au
  jeton par une seule écriture conditionnelle et enregistre le successeur dans la même transaction ; celui qui arrive
  en second lève `InvalidTokenValue` et ne donne rien. Un renouvellement qui échoue à mi-chemin ne laisse plus les deux
  jetons valides.
- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.7-alpha - 2026-12-18

### Modifié

- Les dépendances de développement acceptent `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.2.

### Sécurité

- Refuse `symfony/form`, `symfony/routing` et `symfony/validator` avant la 8.2.2 quand ils sont installés : le paquet
  s'en sert à l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/form` `CVE-2026-151734` et
  `CVE-2026-149616` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/validator`
  `CVE-2026-151738` (élevé).

## 0.2.6-alpha - 2026-12-16

### Modifié

- Les dépendances de développement prennent `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel`, `symfony/security-core` et `symfony/security-http` en 8.2.2 :
  les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`,
  `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/security-http`
  `CVE-2026-149632` (élevé), `CVE-2026-149629`, `CVE-2026-151728` et `CVE-2026-151739`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.2.5-alpha - 2026-12-15

### Ajouté

- `ScopeCatalogue::role()` et `ScopeCatalogue::ROLE_PREFIX` : le rôle d'une portée, que
  `ApiTokenHandler::scopeRole()` donne désormais.

### Sécurité

- Deux noms de portée pouvaient donner le même rôle : `projects.write`, `projects:write`, `projects_write` et
  `projects-write` donnent tous `ROLE_API_SCOPE_PROJECTS_WRITE`, de sorte qu'un jeton qui tenait l'une passait les
  vérifications `is_granted()` de l'autre. La configuration et `ScopeCatalogue` refusent désormais deux noms de portée
  du même rôle.
- Exige `phil/safe-http` 0.5.0-alpha, publiée en même temps que cette version avec ses correctifs de sécurité
  (identifiants gardés sur la première origine d'une redirection, résolution du nom bornée par le délai) ; les versions
  antérieures ne sont plus acceptées.

## 0.2.4-alpha - 2026-12-11

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.2.3-alpha - 2026-12-08

### Modifié

- Les dépendances de développement exigent `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les
  versions antérieures ne sont plus acceptées.

### Sécurité

- `GitHubSecretScanningController` lit un rapport avec `RequestBody::read()` de phil/safe-http : un `Content-Length` qui
  déclare plus que `LeakReport::MAX_BYTES` reçoit `413` avant qu'un octet soit lu et avant que la signature soit
  vérifiée, là où le corps était d'abord lu jusqu'à un octet au-delà de la limite ; un corps sans longueur, ou plus long
  que ce que dit sa longueur, est encore lu jusqu'à un octet au-delà, et pas plus loin. Exige `phil/safe-http`
  0.3.0-alpha.

## 0.2.2-alpha - 2026-12-01

### Modifié

- Suggère `ext-intl`, avec laquelle le traducteur met en forme les messages ICU des libellés qui suivent un nombre.

### Corrigé

- Les libellés qui suivent un nombre (`api_keys.form.days`) sont des messages ICU du catalogue
  `phil_api_keys+intl-icu`, qui reçoivent `{count}` : un nombre de 0 ne fait plus lever au traducteur une
  `InvalidArgumentException`, qui répondait 500, et le français met 0 et une fraction au singulier, comme le demandent
  ses règles de pluriel. Un nombre est affiché dans le format de la locale (`1,000,000`, `1 000 000`). Une application
  qui redéfinit l'une de ces clés la déplace dans son propre catalogue `phil_api_keys+intl-icu`, en ICU MessageFormat.

## 0.2.1-alpha - 2026-11-29

### Sécurité

- `GitHubSecretScanningController` lisait le corps entier avant de comparer sa longueur à `LeakReport::MAX_BYTES` et de
  vérifier sa signature, si bien qu'une requête sans signature valide pouvait lui faire retenir n'importe quel corps
  que le serveur frontal laissait passer. Il lit le flux jusqu'à un octet au-delà de 1 Mio et pas plus loin, répond
  `413` au-delà, et vérifie la signature sur les octets reçus.

### Modifié

- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.
- Les dépendances de développement exigent `phil/rate-limit-bundle` 0.2, et la documentation limite un contrôleur avec
  le `#[RateLimit]` de Symfony, qui nomme les limiteurs de ce bundle.

## 0.2.0-alpha - 2026-11-24

Les instants sont écrits et lus en UTC, quel que soit le fuseau horaire du processus.

### Modifié

- `doctrine/dbal` est exigé, et plus seulement pour le développement : le magasin Doctrine nomme les types de ses
  paramètres.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `symfony/service-contracts` 3.8) et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4,
  `twig/twig` 3.31, `symfony/cache-contracts` 3.8, `symfony/dom-crawler` 8.2, …).

### Sécurité

- Les instants de `phil_api_token` — création, expiration, dernière utilisation, révocation — sont écrits et lus en UTC,
  quel que soit le fuseau horaire du processus PHP, comme `datetime_utc_immutable`, et la dernière utilisation et la
  purge passent leurs instants avec le même type : un serveur web, une commande et un *worker* dans des fuseaux
  différents lisent le même instant, et un jeton expiré ne peut plus être accepté pendant quelques heures. Le type SQL ne
  change pas ; une base écrite hors UTC est convertie une fois
  ([Migrer depuis 0.1](doc/fr/installation.md#migrer-depuis-01)).

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `Domain\Token\TokenFormat` : des jetons écrits `<prefix>_<id>_<secret><checksum>` — un préfixe configurable pour les
  détecteurs de secrets, un identifiant de 12 caractères, un secret de 32 caractères tiré sans biais par `random_int()`
  de la source sûre de `random_bytes()`, une somme de contrôle CRC-32 de 6 caractères qui refuse hors ligne un jeton mal
  tapé —, relus strictement par longueur, préfixe, séparateurs, caractères et somme de contrôle ; `PresentedToken`, qui
  s'affiche comme son identifiant et refuse la sérialisation ; `MalformedToken`, dont le message ne répète jamais le
  texte ; une cible de fuzz du lecteur.
- `Domain\Token\TokenOwner`, celui pour qui un jeton agit : un type — `user` pour un membre, ou un autre que déclare la
  configuration, comme `organization` ou `application` — et un identifiant.
- `Domain\Model\ApiToken`, la ligne de la table `phil_api_token` : type de propriétaire et propriétaire, nom, portées,
  le hachage à clé du secret, création, expiration obligatoire, dernière utilisation avec une adresse anonymisée,
  révocation ; `InvalidTokenValue`.
  `Domain\Contract\ApiTokenRepository`, avec un magasin Doctrine — la dernière utilisation et la purge écrites par des
  instructions uniques qui ne *flushent* rien d'autre — et un magasin en mémoire, vidé entre les requêtes par
  `kernel.reset`.
- `Application\TokenHasher`, le HMAC-SHA-256 de l'identifiant et du secret sous une clé d'au moins 32 octets, écrit
  `$hmac-sha256$v=1$<Base64>` pour qu'il nomme son algorithme et sa version, comparé en temps constant ; la clé
  tourne, `hash_key` étant une liste ordonnée dont la première clé hache les nouveaux jetons et dont les autres, jusqu'à
  sept, vérifient encore les jetons émis sous elles, chaque clé calculée quelle que soit celle qui correspond ;
  `Application\OwnerTypes`, les types de propriétaires de `owner_types` et les portées que chacun peut détenir ;
  `Application\ScopeCatalogue` et `ScopeDefinition`, les portées déclarées dans la configuration avec leurs
  descriptions et leurs libellés traduisibles ; `UnknownScope`.
- `Application\ApiTokens` : créer un jeton pour un membre ou un propriétaire typé, dans les portées de son type, montré
  une fois comme `IssuedToken`, trouver, obtenir par propriétaire, révoquer, révoquer chaque jeton actif d'un
  propriétaire, faire tourner avec un délai de grâce facultatif, purger au-delà d'une rétention, vérifier un jeton
  présenté — son utilisation écrite au plus une fois par intervalle d'étranglement, l'adresse du client gardée
  seulement à travers un `ClientAddressAnonymizer` —, et révoquer un jeton signalé comme ayant fui ;
  `InvalidCredentials` avec son `CredentialFailure`, `TokenNotFound`. Les événements `TokenCreated`, `TokenRevoked`,
  `TokenUsed` et `TokenLeaked` portent l'identifiant du jeton seulement.
- `Infrastructure\Security\ApiTokenHandler`, le *handler* de jetons de l'authentificateur `access_token` de Symfony, qui
  donne le point d'entrée, le défi de la RFC 6750 et le `401` en texte brut ; un propriétaire typé chargé par le
  fournisseur d'utilisateurs de son type, par `phil_api_keys.owner_providers` ; `phil_api_keys.token_extractor` pour
  `Authorization: Bearer` ou un autre en-tête ; `TokenAuthenticationListener`, les portées comme rôles
  `ROLE_API_SCOPE_*`, l'identifiant du jeton et son type de propriétaire sur le jeton de sécurité et la requête ;
  `ProblemErrorResponder`, le `401` en détails de problème avec `phil/api-contract-bundle`, un point d'entrée et un
  *handler* d'échec. `ScopeVoter` (`API_SCOPE`) et `#[RequiresScope]`, qui répondent `401` sans authentification et
  `403` avec le défi `insufficient_scope`.
- `Infrastructure\SecretScanning\GitHub` : le point d'accès du programme de partenaires de l'analyse de secrets de
  GitHub, désactivé par défaut, `GitHubSecretScanningController` et sa route — la signature ECDSA vérifiée avant que le
  corps soit lu, chaque jeton de l'application révoqué, les correspondances étiquetées par le SHA-256 de leur jeton — ;
  `GitHubPublicKeys`, les clés de GitHub dans un bassin de cache, récupérées de nouveau au plus une fois par
  intervalle ; `LeakReport` et `UnreadableReport` ; deux cibles de fuzz.
- `Infrastructure\RateLimit\TokenKey`, la stratégie de clé de `phil/rate-limit-bundle` par jeton, pour ses limiteurs
  et ceux qui comptent sur un compteur de `phil/usage-meter-bundle` ;
  `Infrastructure\IpAnonymizer\AnonymizedClientAddress`, l'adresse de la dernière utilisation par `phil/ip-anonymizer`.
- Les commandes `phil:api-keys:create`, `phil:api-keys:list`, `phil:api-keys:revoke` et `phil:api-keys:purge-expired`,
  avec `--owner-type` pour les propriétaires typés et `--owner` pour révoquer chaque jeton d'un propriétaire.
- La page des membres, et la page des jetons d'un autre propriétaire pour ceux à qui les voteurs de l'application
  accordent `PHIL_API_KEYS_MANAGE` sur ce propriétaire : `CreateTokenType`, qui offre les portées du type de
  propriétaire, `TokenPageController` avec ses routes, les gabarits `tokens.html.twig` et
  `_tokens.html.twig` en HTML sans classes pour phil-ux, le CSRF à la création et à la révocation,
  `Cache-Control: no-store` ; les traductions en anglais et en français.
- La configuration `phil_api_keys` et son câblage, le mappage Doctrine ajouté en tête ; un banc d'essai de
  l'authentificateur.
- La recette Flex dans `recipe/0.1` : le bundle enregistré, `config/packages/phil_api_keys.yaml` avec le préfixe et la
  clé des hachages lue dans `API_KEYS_HASH_KEY`, cette variable ajoutée à `.env`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
