<!-- phil-dev source-sha256=d5cbf66e90d20492a7ebe4075e6ce7595ae1bbed37b8ea365059508ac9029aa6 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/lti-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.4-alpha.

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Sécurité

- Exige `phil/lti` 0.3.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- Les dépendances de développement prennent `web-token/jwt-library` 4.3.1, la version de sécurité que `phil/lti` exige
  déjà ; les versions 4.2 ne sont plus acceptées.

## 0.3.3-alpha - 2026-12-22

### Modifié

- Le bouton du formulaire posté prend la variante par défaut du nouveau `Button` de `phil/ux-kit-bundle`, `primary`.

### Corrigé

- L'écart de la commande qui répare les dates des notes dure le temps prévu autour d'un changement d'heure, quand
  l'horloge est dans un fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Exige `phil/lti` 0.3.3-alpha, publiée avec cette version, qui n'envoie le jeton d'accès d'une plateforme qu'aux
  origines données par le lancement ; les versions antérieures ne sont plus acceptées.
- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.3.2-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

## 0.3.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/routing`, `symfony/security-core` et `symfony/security-http` en 8.2.2 : les
  versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus
  acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé),
  `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et
  `CVE-2026-150267` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621` ;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/security-http`
  `CVE-2026-149632` (élevé), `CVE-2026-149629`, `CVE-2026-151728` et `CVE-2026-151739`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.
- Exige `phil/lti` 0.3.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.3.0-alpha - 2026-12-15

### Sécurité

- Un lancement est lié au navigateur qui a commencé sa connexion (audit P-11) : la route de connexion donne au
  navigateur la liaison de l'état dans un témoin `__Host-phil_lti_…` à lui — `Secure`, `HttpOnly`, `SameSite=None`,
  `Partitioned`, jusqu'à l'expiration de l'état —, et `LtiLaunchAuthenticator` la remet à `LaunchValidator`. Un
  lancement envoyé depuis un navigateur qui n'a pas commencé la connexion est refusé par 401 ; la route du lancement
  retire le témoin de l'état qu'elle a pris. Dans un cadre, un navigateur qui refuse même les témoins partitionnés voit
  ses lancements refusés : ouvrez-y l'outil dans une fenêtre. `DbalLoginStates` garde un état par le HMAC-SHA-256 de
  l'état sous sa liaison, dans la même colonne : les états enregistrés avant la mise à niveau ne sont plus trouvés, et
  expirent dans le délai de `tool.state_lifetime`.
- Les services de la plateforme refusent par 400 une note datée de plus de `platform.score_clock_skew` secondes après
  l'horloge de la plateforme, 300 par défaut (audit P-53). `phil:lti:clamp-scores` date de maintenant les notes de ce
  genre gardées avant la mise à niveau, pour que les outils puissent de nouveau les corriger : exécutez-la une fois.
- Les services de la plateforme lisent le corps d'un appel un octet au-delà de ses 64 Kio au plus, et refusent un corps
  plus long sans le garder en entier (audit P-61) ; le corps était lu en entier avant que sa longueur soit vérifiée.
- Exige `phil/safe-http` 0.5.0-alpha, publiée en même temps que cette version avec ses correctifs de sécurité
  (identifiants gardés sur la première origine d'une redirection, résolution du nom bornée par le délai) ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/lti` 0.3.0-alpha, publiée en même temps que cette version avec ses correctifs de sécurité (audits P-11,
  P-53, P-61) ; les versions antérieures ne sont plus acceptées.

### Ajouté

- `platform.score_clock_skew`, de 0 à 86 400 secondes, et la commande `phil:lti:clamp-scores`.

### Modifié

- Exige la liaison au navigateur et l'horloge des Assignment and Grade Services de `phil/lti` 0.3.0-alpha, publiée à
  côté de cette version.
- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.2.4-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.2.3-alpha - 2026-12-08

### Modifié

- `ScorePublisher::publish()` identifie une note en attente par un UUID v7 de `symfony/uid`, désormais exigé, sous la
  forme RFC 9562 en minuscules (36 caractères, ordonnés par moment de création) au lieu de 32 chiffres hexadécimaux
  aléatoires ; la colonne `id` des notes en attente en contient déjà 64.

- Exige `phil/safe-http` 0.3.0-alpha et `phil/url` 0.1.6-alpha, publiées en même temps que cette version ; les
  versions antérieures ne sont plus acceptées.

### Sécurité

- Exige `web-token/jwt-library` 4.2.10 ou plus récent dans la 4.2, ou 4.3.1 ou plus récent, qui corrigent trois avis :
  ECDH-SS ne lit plus une clé privée RSA d'un jeu de clés comme un scalaire de courbe elliptique, PS256, PS384, PS512,
  RSA-OAEP et RSA1_5 ne coûtent plus des secondes sans GMP, et les en-têtes partagés d'un JWE JSON ne sont plus traités
  de nouveau pour chaque destinataire ; les versions antérieures, et la 4.3.0, ne sont plus acceptées.
- Exige `phil/lti` 0.2.3-alpha, qui exige `web-token/jwt-library` 4.3.1 ou plus récent, la version qui corrige trois
  avis ; les versions antérieures ne sont plus acceptées.

## 0.2.2-alpha - 2026-12-01

### Sécurité

- Exige `phil/lti` 0.2.2-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.
- Exige `phil/safe-http` 0.2.5-alpha, qui refuse une redirection de HTTPS vers HTTP et garde les secrets d'une adresse
  hors de ses messages d'erreur, et n'accepte plus les versions vulnérables de ses propres dépendances ; les versions
  antérieures ne sont plus acceptées.

## 0.2.1-alpha - 2026-11-25

### Modifié

- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6, `twig/twig` 3.31,
  `symfony/service-contracts` 3.8) et de chaque dépendance de développement (`doctrine/orm` 3.8,
  `doctrine/doctrine-bundle` 3.4, `symfony/ux-twig-component` 3.8, `symfony/dom-crawler` 8.2).

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.2.0-alpha - 2026-11-17

Les ports `PendingScores` et `DeepLinkingReturns` changent ou apparaissent, le schéma gagne une
table et quatre colonnes, et il exige `phil/lti` 0.2.

### Ajouté

- `DeepLinkingHandler`, le port `DeepLinkingReturns` avec `DbalDeepLinkingReturns` et `InMemoryDeepLinkingReturns`, et
  `StoredDeepLinkingReturn` : une réponse de liaison profonde vérifiée est gardée, pendant
  `platform.deep_linking_retention` secondes, avant que `DeepLinkingReturned` l'annonce à l'application, puis marquée
  traitée ; `DeepLinkingHandler::resume()` et `phil:lti:resume-deep-linking` l'annoncent de nouveau à partir des
  revendications gardées, sans le jeton, dont le nonce reste utilisé une seule fois.
- `DeepLinkingReturned::$key`, la clé stable de la réponse, et `DeepLinkingReturned::$resumed`.
- `ScorePublisher::recover()` et `phil:lti:recover-scores` : les notes dont le bus n'a jamais pris le message — ou,
  sans bus, que la plateforme ne pouvait pas encore prendre — sont réclamées et envoyées de nouveau après un délai, de
  façon idempotente.
- L'événement `ScoreRefused` et la configuration `tool.refused_score_retention` : une note que la plateforme a refusée
  pour de bon est gardée comme refusée, avec sa raison, et `phil:lti:purge` la retire après la rétention, en écrivant
  son identifiant, sa plateforme, son client, son moment et sa raison comme dernière trace.
- `ScorePublisher::isFinal()`, les échecs que la plateforme répétera.
- La table `deep_linking` et les colonnes `dispatched_at`, `claimed_at`, `refused_at` et `refusal` de
  `pending_score`, avec deux index.

### Modifié

- `PendingScores` gagne `markDispatched()`, `markRefused()`, `claim()` et `refused()`, et `PendingScore` ses
  `dispatchedAt`, `refusedAt` et `refusal` ; un magasin propre à l'application les implémente.
- `ScorePublisher::publish()` consigne que le bus a pris le message, et donne l'identifiant de la note quand le
  transport le refuse, la laissant à la récupération ; une note d'une plateforme qui n'est plus enregistrée, ou
  refusée pour de bon, est marquée refusée au lieu d'être supprimée, et n'est jamais envoyée de nouveau.
- `PublishScoreHandler` lit les échecs définitifs dans `ScorePublisher::isFinal()`.
- `DbalScoreStore::record()` garde une note par une écriture gardée par le moment conservé, une insertion, et de
  nouveau l'écriture gardée quand une autre écriture a inséré en premier, pour qu'une note ne remplace jamais une note
  plus récente sur SQLite, MySQL, MariaDB et PostgreSQL ; il répond s'il a gardé la note, et une note périmée reçoit
  409.
- `AgsController::lineItems()` écrit toujours le lien `next` quand il y a une page suivante, à partir de la limite à
  laquelle la page a été coupée : aussi sans `limit`, et avec une `limit` au-delà de 1 000.
- `PlatformLaunchController` remet une réponse de liaison profonde vérifiée à `DeepLinkingHandler`.
- `phil:lti:schema` ajoute aux tables présentes les colonnes et index qui leur manquent, en plus de créer les tables
  manquantes ; `phil:lti:purge` retire aussi les réponses de liaison profonde expirées et les notes refusées au-delà de
  la rétention.
- Il exige `phil/lti` 0.2.
- `FormPostResponder` tire un nonce pour chaque réponse, le permet seul dans le `script-src` de la politique de la
  page, et le donne au gabarit comme `csp_nonce` ; `@PhilLti/form_post.html.twig` envoie son formulaire par un script
  en ligne de son nouveau bloc `auto_submit` sous ce nonce, sans l'importmap de l'application. Le contrôleur Stimulus
  `auto-submit` laisse tranquille un formulaire déjà envoyé, marqué `data-phil-lti-submitted`.

### Corrigé

- Une note envoyée avec un jeton de la seule portée `score`, comme le demande `AgsClient::publishScore()`, reçoit
  204 : la ligne d'évaluation de `ScoreReceived` est lue dans le magasin, là où `AgsController::scores()` demandait les
  portées des lignes d'évaluation, répondait par une erreur une fois la note gardée, et laissait l'outil garder la note
  comme en attente.
- La page qui envoie un lancement ou une réponse de liaison profonde se soumet d'elle-même sans les scripts de
  l'application : son contrôleur Stimulus ne démarrait jamais, puisque le gabarit ne charge aucune importmap, et la
  page restait sur son message.

## 0.1.0-alpha - 2026-11-15

### Ajouté

- `PhilLtiBundle` et sa configuration `phil_lti` : le magasin, `dbal` ou `memory`, la connexion, le préfixe des tables,
  l'horloge, le cache, le client HTTP sous les clients de `phil/safe-http`, le bus Messenger, les adresses de
  développement sur `localhost`, le sous-répertoire de la trousse, les clés, l'outil et ses plateformes, la plateforme,
  son émetteur, son point d'accès aux jetons et ses outils ; vérifiés à la construction du conteneur.
- L'outil : `ToolController` avec les routes de l'initiation de la connexion et du lancement,
  `LtiLaunchAuthenticator`, qui change un lancement vérifié en un `LtiToken` qui le porte, `LtiUser` et
  `LtiUserProvider` pour un utilisateur qui vit dans la session, le port `LaunchUsers` pour les comptes de
  l'application, l'événement `LaunchReceived`.
- Les notes de l'outil : `ScorePublisher`, le port `PendingScores` avec `DbalPendingScores` et
  `InMemoryPendingScores`, le message `PublishScore` qui porte un identifiant seulement, `PublishScoreHandler`, qui ne
  réessaie pas un refus que la plateforme répétera, et l'événement `ScorePublished`.
- La plateforme : `PlatformLaunchController` avec le point d'accès d'autorisation et le retour de Deep Linking, le port
  `LaunchMessages`, `TokenController`, `AgsController`, `NrpsController`, `ServiceResponses`, `PlatformUrls`, les
  événements `DeepLinkingReturned`, `LineItemSaved`, `LineItemDeleted` et `ScoreReceived`, et une liste de membres vide
  jusqu'à ce que l'application donne la sienne.
- `JwksController`, la route du jeu de clés, et `FormPostResponder`, la page dont le formulaire envoie un lancement ou
  une réponse de Deep Linking, jamais mise en cache, encadrée seulement par l'origine à laquelle elle envoie, sans
  référent.
- Les magasins sur Doctrine DBAL : `LtiTables`, `DbalNonces`, `DbalLoginStates`, `DbalAccessTokens`,
  `DbalLineItemStore`, `DbalScoreStore`, `DbalPendingScores` et `DbalKeyStore` ; `LtiSchemaListener`,
  `phil:lti:schema` et `phil:lti:purge`.
- Les clés : `DbalKeyStore`, qui crée une première clé, fait la rotation et élague, le port `KeySealer` et
  `KeyManagementSealer` sur le KeyManagement de Symfony, `phil:lti:rotate-keys` ; des clés venues de l'environnement
  par `Registrations::keys()` ; chaque clé ouverte est une JSON Web Key de `web-token/jwt-library`, de 2048 à 8192 bits.
- Les services `phil_lti.service_http_client` et `phil_lti.key_set_http_client`, le `SafeHttpClient` de
  `phil/safe-http` par lequel passe chaque requête sortante.
- Le gabarit `@PhilLti/form_post.html.twig` avec la recette `Button` de la trousse, `KitComponents`, `LtiExtension` et
  `phil_lti_kit()`, le contrôleur Stimulus `auto-submit` servi par AssetMapper, le gabarit
  `@PhilLti/deep_linking_returned.html.twig`, et les traductions `phil_lti` en anglais et en français.
- Les routes dans `config/routes/` : `tool.php`, `platform.php` et `jwks.php`.
- Des tests sur SQLite, MySQL 8.4 et PostgreSQL 17, une application de test qui se lance elle-même, et la recette Flex
  dans `recipe/0.1`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
