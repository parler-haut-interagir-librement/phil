<!-- phil-dev source-sha256=afc773ece031304c089f6ee8545e09b2f4f1f3e733a895b45588297d6590147f -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/tenancy-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.0-alpha.

### Ajouté

- `TenantHosts`, `TenantScope` et `link_hosts` : l'hôte d'un locataire, pour les liens faits hors d'une requête.

### Modifié

- Accepte `phil/ddd-bundle` 0.7, la version mineure qu'ouvre sa branche principale, ainsi que 0.5 et 0.6.
- La documentation dit ce que garde le bundle : des références de locataires, et aucune donnée personnelle.

### Corrigé

- Un lien fait dans un worker, avec `--tenant` ou dans `within()`, pour un locataire qui a son propre hôte, porte cet
  hôte : il portait celui de `default_uri`, le même pour toutes les boutiques. Voyez la
  [mise à niveau](doc/fr/upgrading.md#de-la-04-à-la-05).
- Entrer dans un locataire et en sortir fonctionne de nouveau en mode débogage avec le profileur de Symfony, comme dans
  l'environnement `dev` : l'appel échouait avec « Call to undefined method
  Symfony\Component\Cache\Adapter\TraceableAdapter::activate() ». Le profileur suit chaque pool de cache par un service à
  lui, qui prenait aussi l'étiquette des activations de locataire. Le pool limité est maintenant le service
  `<pool>.phil_tenancy.scoped`, le seul à porter cette étiquette. La production n'était pas touchée.

## 0.4.1-alpha - 2026-12-29

### Corrigé

- Un compte qui doit choisir son locataire et donner un deuxième facteur de `phil/identity-provider-bundle`, ou accepter
  les conditions de `phil/terms-bundle`, se connecte de nouveau : le sélecteur et cette étape se le renvoyaient sans fin.
  Les routes de ces étapes, `ResolveActiveTenant::REQUIRED_STEPS`, n'attendent plus le choix, qui vient ensuite. Voir la
  [mise à niveau](doc/fr/upgrading.md#de-la-040-à-la-041).
- Demande `psr/container`, dont l'écouteur qui retient le locataire d'une connexion prend le `ContainerInterface` : il
  n'était installé que parce que Symfony le demande.

### Sécurité

- [Le mode *worker* de FrankenPHP](doc/fr/integrations.md#le-mode-worker-de-frankenphp) demande FrankenPHP 1.14.3 ou
  plus récent en mode *worker* : ses notes énumèrent six failles, trois moyennes et trois basses, dont une dans le mode
  *worker*, sur les systèmes de fichiers qui ignorent la casse. La page nomme les deux qui s'évitent à l'installation,
  sans correctif dans le code.

### Modifié

- Accepte `phil/ddd-bundle` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.

## 0.4.0-alpha - 2026-12-26

### Modifié

- Hors du mode debug, les colonnes chiffrées des entités limitées au locataire sont gardées dans `cache.system`, par
  compilation du conteneur. Avec les [clés de données par locataire](doc/fr/tenant-keys.md), chaque processus chargeait
  les métadonnées de toutes les entités à son premier flush : sous PHP-FPM, 2,5 ms par requête qui écrit, pour
  100 entités, et moins de 0,1 ms maintenant. Seul le mappage est gardé, jamais les données d'un locataire.
  `TenantEncryptedColumns` reçoit le cache et la compilation en arguments facultatifs.
- **Rupture.** Les sessions des fournisseurs que nomme `authentication.tenant_user_providers` sont limitées au locataire
  où leurs comptes se sont connectés. Un compte de `default` connecté hors de tout locataire, ou un fournisseur que deux
  locataires partagent, demande maintenant `shared_sessions`, `shared_tenants` ou un `AccountSharing`
  ([mise à niveau](doc/fr/upgrading.md#de-la-03-à-la-04)).
- **Rupture.** Le locataire d'une connexion est mémorisé pour chaque contexte de pare-feu :
  `RememberSignInTenant::SESSION_KEY` cède la place à `SESSION_KEY_PREFIX`, suivi du contexte, et les sessions ouvertes
  demandent une nouvelle connexion.
- **Rupture.** La limitation exige `symfony/security-bundle`, suggéré à la place de `symfony/security-http`.
- **Rupture.** Les témoins « se souvenir de moi » des pare-feu limités donnés avant cette version sont refusés : ces
  comptes se connectent de nouveau. Le secret de ces pare-feu ne peut pas être vide. Exige `ext-sodium`.
- **Rupture.** Entrer dans un autre locataire lance `UnwrittenTenantWork` quand une collection d'entités limitées au
  locataire sur une entité partagée a changé depuis le dernier vidage, ou quand une insertion attend derrière la
  `cascade` d'une entité limitée au locataire : videz d'abord ([mise à
  niveau](doc/fr/upgrading.md#un-changement-de-locataire-peut-être-refusé)).
- **Rupture.** Une entité limitée au locataire dans le cache de second niveau de Doctrine lance
  `MisconfiguredTenantScope`.
- Un locataire que refuse une `GuardedActivation`, un nouveau port, laisse l'unité de travail dans le locataire d'avant,
  avec ses entités et sa transaction ; `enter()` la laissait dans aucun.
- **Rupture.** `TenantScopedUserProvider` reçoit un `SignInReach` à la place du contexte, du partage et de
  l'indicateur ; `DoctrineTenantActivation` reçoit un journal facultatif.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Avec `authentication.tenant_user_providers`, la session d'un compte connecté sur un locataire, son témoin recopié sur
  l'hôte d'un autre que sert le même pare-feu, y était connectée : le pare-feu essayait les autres fournisseurs de
  `security.providers`, et celui du compte le rafraîchissait.
- Un fournisseur déclaré par `id` dans `security.providers` et listé sous `authentication.user_providers` n'était pas
  limité : le pare-feu gardait le service derrière lui.
- Se connecter à un pare-feu ne déplace plus la session d'un autre vers le locataire de cette connexion : une personne
  qui administre un locataire, connectée comme cliente sur un second, ouvrait l'administration du second.
- Le témoin « se souvenir de moi » d'un pare-feu limité nomme le locataire où il a été donné, et signe ce nom : recopié
  sur l'hôte d'un autre locataire, il y connectait le compte du même identifiant.
- Une collection d'entités limitées au locataire chargée sur une entité partagée est déchargée quand le locataire
  change : le locataire suivant y lisait les entités du précédent, et un vidage pouvait les y écrire ou les supprimer.
- Le cache de second niveau de Doctrine est refusé aux entités limitées au locataire : `find()` retournait l'entité d'un
  autre locataire.
- Avec la sécurité au niveau des lignes, une connexion PostgreSQL persistante qui s'ouvre hors de tout locataire voit sa
  variable vidée : elle gardait le locataire de la requête d'avant.

## 0.3.1-alpha - 2026-12-22

### Sécurité

- [Le mode *worker* de FrankenPHP](doc/fr/integrations.md#le-mode-worker-de-frankenphp) demande FrankenPHP 1.14.2 ou
  plus récent en mode *worker* : cette version corrige treize failles, dont une haute, pour un `root` bâti d'une valeur
  du client, et trois dans le mode *worker*.
- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.3.0-alpha - 2026-12-18

### Ajouté

- Fichiers par locataire : les stockages Flysystem que `storage.filesystems` énumère sont décorés par
  `TenantScopedFilesystem`, qui place chaque chemin dans un répertoire du locataire actif, `tenant.<référence>` ou
  `tenant-<SHA-256 de la référence>`, et ne montre que ce répertoire dans une liste. Sans locataire actif, chaque appel
  échoue avec `NoActiveTenant`; un chemin qui remonte au-dessus du répertoire du locataire est refusé avec
  `PathTraversalDetected` de Flysystem. Exige `league/flysystem`, suggéré.

### Modifié

- Exige `phil/ddd` 0.1 et `phil/ddd-bundle` 0.5 : les erreurs, identifiants et événements du domaine du bundle
  viennent de `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) au lieu de `Phil\DddBundle\Domain\…`, sans alias. Une
  application qui les attrape sous leurs anciens noms change ses `use`.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Un message qu'un *handler* répartit avec `DispatchAfterCurrentBusStamp` garde le locataire du message en cours. Dans
  un *worker*, Messenger le retenait jusqu'à ce que ce message soit traité, moment où le *worker* avait quitté le
  locataire : il partait sans `TenantStamp`, ou était traité hors de tout locataire, où le filtre Doctrine échoue fermé
  mais où `cache.app` est l'espace de noms que tous les locataires partagent. `TenantStampMiddleware`, nouveau,
  estampille un message du locataire dans lequel il est réparti avant `dispatch_after_current_bus`, et
  `TenantMiddleware` traite un message estampillé réparti hors de tout locataire dans le locataire de son estampille,
  puis revient à aucun. `TenantMiddleware` n'estampille plus : une application qui l'a redéfini sans autoconfiguration,
  pour ne le lister que sur certains bus, fait de même pour `TenantStampMiddleware`.
- `phil:tenancy:rls:check` pèse toutes les politiques qui s'appliquent au rôle de la connexion, pas seulement celle du
  bundle : une autre politique permissive du rôle, quoi qu'elle lise, fait échouer la vérification, puisque PostgreSQL
  additionne les politiques permissives d'une commande et qu'une seule peut ouvrir les lignes de tous les locataires.
  La politique du bundle doit être permissive, pour toutes les commandes, s'appliquer au rôle, et son `USING` comme
  son `WITH CHECK` doivent être exactement son prédicat, `<colonne>::text = current_setting('<variable>', true)` :
  avant, toute condition qui nommait la variable de session passait, `... OR true` compris. Les politiques
  restrictives, et celles d'autres rôles, sont laissées de côté.
- Refuse `symfony/cache`, `symfony/mailer`, `symfony/mime`, `symfony/security-core` et `symfony/security-http` avant la
  8.2.2 quand ils sont installés : le paquet s'en sert à l'exécution quand l'application les a, et les versions de
  sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les
  avis corrigés : `symfony/cache` `CVE-2026-149635` (élevé) et `CVE-2026-149637` (élevé) ; `symfony/mailer`
  `CVE-2026-149610` et `CVE-2026-151733` ; `symfony/mime` `CVE-2026-149604` (élevé), `CVE-2026-149605` (élevé),
  `CVE-2026-149606` (élevé), `CVE-2026-149607` et `CVE-2026-149608` ; `symfony/security-core` `CVE-2026-149612`,
  `CVE-2026-151742` et `CVE-2026-149627` ; `symfony/security-http` `CVE-2026-149632` (élevé), `CVE-2026-149629`,
  `CVE-2026-151728` et `CVE-2026-151739`.

## 0.2.6-alpha - 2026-12-16

### Modifié

- Exige `phil/ddd-bundle` 0.4 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.
- Exige `phil/ddd-bundle` 0.4.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.5-alpha - 2026-12-08

### Ajouté

- Des clés de données par locataire : avec un magasin de clés de données du KeyManagement de Symfony
  (`key_management.store`) et son pont Doctrine ORM, les colonnes `#[Encrypted]` d'une entité `#[TenantScoped]` sont
  chiffrées sous une clé de données de leur locataire et de leur colonne,
  `tenant:<SHA-256 of the tenant>:<scope of the column>`, alors que les entités que partagent tous les locataires
  gardent la clé de données de leur colonne. `TenantScopedEnvelopes` décore `key_management.stored_envelope_encrypter`
  et refuse une telle valeur hors de tout locataire ; `TenantKeyGuard` refuse un *flush* qui la chiffrerait sous la clé
  d'un autre locataire que le sien, même avec le filtre désactivé ; une clé nommée à la fois par une entité propre à un
  locataire et par une entité partagée arrête le premier chiffrement avec `MisconfiguredTenantScope`. Activé par
  défaut, `phil_tenancy.tenant_keys: false` le désactive.
- `TenantDataKeys::destroy()` et la commande `phil:tenancy:keys:destroy`, confirmée ou `--force`, suppriment les clés
  de données d'un locataire qui part et les font oublier au magasin du processus : ses valeurs chiffrées ne peuvent plus
  être lues, alors que les autres locataires lisent les leurs. La documentation dit ce que la destruction n'atteint
  pas : les sauvegardes prises avant, les index aveugles et les colonnes en clair.

### Modifié

- La documentation de Messenger dit que `--memory-limit` arrête aussi le parent de `messenger:consume --concurrency`
  dès que sa propre mémoire dépasse la limite, et que tout le *worker* apprend alors de nouveau chaque groupe.
- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

### Sécurité

- [Le mode *worker* de FrankenPHP](doc/fr/integrations.md#le-mode-worker-de-frankenphp) demande FrankenPHP 1.14.1 ou
  plus récent en mode *worker*, un `worker` déclaré par son `file` sans règle `match`, une `root` fixe pour
  `php_server`, et `random_int()` ou `Random\Randomizer` plutôt que `mt_rand()`, `rand()` ou `shuffle()`, qu'un
  *worker* ne réamorce jamais.

## 0.2.4-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.
- `TenantMiddleware` quitte le locataire une fois qu'un message consommé par un *worker* (le `ConsumedByWorkerStamp` de
  Messenger) est traité ou a échoué, dans le processus qui l'a traité, même quand ses *handlers* sont entrés dans un
  autre locataire. Dans un enfant de `messenger:consume --concurrency`, où les événements du *worker* d'un message sont
  distribués dans le parent et où les services ne sont réinitialisés que tous les N messages avec `--no-reset=N`, ou
  jamais avec `--no-reset`, le message suivant, de n'importe quel locataire, ne commence plus dans le locataire où est
  entré un *handler* du précédent. Un message reçu du transport `sync://` revient encore au locataire de sa requête ou
  de sa commande.

### Ajouté

- La documentation de Messenger explique `messenger:consume --concurrency` pour une application à locataires : ce qui
  s'exécute dans l'enfant et dans le parent, les connexions multipliées par la taille du bassin, le premier message de
  chaque groupe après chaque redémarrage, les transports et les *workers* pour les messages lents et urgents,
  `--time-limit`, `--memory-limit`, et les *handlers* par lots qui traitent un locataire à la fois.

### Modifié

- Exige `phil/ddd-bundle` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.

## 0.2.3-alpha - 2026-11-29

### Sécurité

- `TenantMiddleware` s'exécute aussi avant le middleware Doctrine d'une connexion DBAL seule,
  `doctrine_dbal_ping_connection`, `doctrine_dbal_close_connection`, `doctrine_dbal_open_transaction_logger` et
  `doctrine_dbal_transaction`, que liste maintenant `TenantMiddleware::BEFORE` : un message reçu ne sonde plus sa
  connexion ni n'ouvre sa transaction sur la connexion d'un autre locataire, ou d'aucun, avant d'entrer dans le
  locataire de son estampille.

## 0.2.2-alpha - 2026-11-27

### Modifié

- `TenantMiddleware` porte le `#[AsMessageMiddleware(bus: '*')]` de Messenger, et le bundle l'enregistre en
  autoconfiguration : il va sur chaque bus sans être listé, devant le middleware qui envoie et traite le message et
  avant le middleware Doctrine (`TenantMiddleware::BEFORE`), pour que la connexion qu'ils ouvrent soit celle du
  locataire. Un bus dont la configuration le liste le garde là où la configuration le place.

## 0.2.1-alpha - 2026-11-26

### Modifié

- Accepte `phil/ddd-bundle` 0.2 aussi bien que 0.1 (`^0.1@dev || ^0.2@dev`), pour qu'il s'installe à côté des
  identifiants typés dans les contrôleurs et le Serializer.
- Exige la dernière version mineure de chaque dépendance (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `doctrine/persistence` 4.2) et de chaque dépendance de développement (`doctrine/doctrine-bundle` 3.4, `twig/twig`
  3.31, `symfony/cache-contracts` 3.8).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.

## 0.2.0-alpha - 2026-11-20

Dans une base partagée, une entité chargée pour un locataire n'est plus trouvée depuis un autre
par la table d'identité de Doctrine, un *flush* n'écrit plus l'entité d'un autre locataire, et un locataire dans
lequel on ne peut entrer ne laisse aucun locataire à moitié actif. Le code qui change de locataire avec des changements
pas encore *flushés*, ou qui garde des entités chargées d'un côté à l'autre de `within()`, doit changer : voir
[Mise à niveau](doc/fr/upgrading.md).

### Ajouté

- `TenantWriteGuard`, enregistré sur `onFlush` avec `doctrine_filter`, et `CrossTenantWrite` : un *flush* qui
  insérerait, mettrait à jour ou supprimerait une entité propre à un autre locataire que celui fixé sur le filtre est
  refusé ; une unité de travail hors de tout locataire, ou avec le filtre désactivé ou suspendu, écrit comme avant.
- `ActiveTenantFilter::tenant()`, `TenantColumn::field()` et `EntityTenant::of()`.
- `doc/upgrading.md` : de 0.1 à 0.2.

### Modifié

- Un changement de locataire détache les entités propres à un locataire de chaque gestionnaire d'entités filtré : une
  instance chargée avant `enter()`, `leave()` ou `within()` n'est plus gérée ensuite, et un changement qui lui a été
  fait et n'a pas été *flushé* avant le changement de locataire n'est pas écrit.
- Un *flush* qui écrit une entité propre à un autre locataire que le locataire actif lève `CrossTenantWrite`, et rien
  n'est écrit.

### Sécurité

- `find()`, `getReference()` et les associations paresseuses répondaient à partir de la table d'identité de Doctrine,
  avant le filtre : une entité chargée pendant qu'un locataire était actif était rendue après `within()` un autre, ou
  après avoir quitté le locataire. `DoctrineTenantActivation` détache les entités propres à un locataire de chaque
  gestionnaire d'entités filtré quand son locataire change ; une entité prévue pour insertion ou suppression reste, et
  la garde d'écriture refuse de la *flusher* sous un autre locataire.
- Une activation qui échouait dans `TenantContext::enter()` laissait le locataire fixé sur le contexte et sur les
  activations précédentes, et `within()` ne revenait pas au locataire d'avant : un échec désactive maintenant chaque
  activation, ne laisse aucun locataire actif et est levé de nouveau ; `within()` revient au locataire d'avant ;
  `leave()` atteint chaque activation même quand l'une échoue.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `TenantId`, `ReachableTenants`.
- `ActiveTenantRule`, `Resolution`, `Outcome`, `TenantNotReachable`, `NoActiveTenant`.
- Les ports `ActiveTenantStore`, `ReachableTenantsProvider`, `TenantActivation`.
- `ActiveTenant`, enregistré une fois `reachable_tenants` configuré.
- `TenantContext` et ses activations, avec `DoctrineTenantActivation`.
- `SessionActiveTenantStore`, le magasin par défaut, dans la propre session de l'application.
- `TenantScoped`, `ActiveTenantFilter`, `MisconfiguredTenantScope` ; le filtre est enregistré activé sur le
  gestionnaire d'entités par défaut (`doctrine_filter`), lit une fois l'attribut `#[TenantScoped]` d'une classe
  d'entité et garde sa colonne.
- La configuration `phil_tenancy` : `store`, `reachable_tenants`, `doctrine_filter`, `request`, `console`,
  `row_level_security`.
- `ResolveActiveTenant`, l'écouteur de requête, avec la route de sélection et les routes ignorées.
- `SwitchActiveTenant` et sa route `phil_tenancy_switch`, de même origine seulement. Une `target` qui contient un
  caractère de contrôle ou une espace, ou qui n'est pas de l'UTF-8 valide, envoie à la racine du site : les navigateurs
  retirent une tabulation ou un saut de ligne d'une URL, si bien que `/<TAB>/host` quitterait le site comme `//host`.
- `#[CurrentTenant]` et son résolveur d'arguments.
- Les fonctions Twig `active_tenant()` et `reachable_tenants()`.
- L'option `--tenant` de chaque commande.
- `TenantMiddleware` et `TenantStamp` pour Messenger ; l'estampille ne porte que la référence du locataire, et refuse
  une valeur qui n'en est pas une.
- La sécurité au niveau des lignes de PostgreSQL, facultative et désactivée par défaut : `TenantSession`, qui fixe le
  locataire actif dans une variable de session de chaque connexion par `TenantSessionMiddleware` ;
  `RowLevelSecurityPolicies` et la commande `phil:tenancy:rls:policies`, qui affichent les politiques des tables
  propres aux locataires pour une migration ; la commande `phil:tenancy:rls:check` ; `RowLevelSecurityConfig`,
  `TenantTable` et `TenantColumn`, que le filtre lit aussi. Testée sur un vrai PostgreSQL, et sautée sans lui.
- Le locataire de chaque hôte : `phil_tenancy.hosts`, lu par `phil/url` ; le port `HostTenants` et
  `ConfiguredHostTenants` ; `ResolveHostTenant`, avant le pare-feu ; l'événement `HostTenantResolved`. Une requête
  déjà dans un locataire n'est pas résolue de nouveau par `ResolveActiveTenant`.
- Les alias d'hôte : `phil_tenancy.host_aliases`, chaque alias étant l'hôte canonique qu'il représente et servant son
  locataire ; le port `HostAliases`, implémenté par `ConfiguredHostTenants` ; `RedirectHostAlias`, avant
  `ResolveHostTenant` et le pare-feu, envoie un alias vers son hôte canonique — `301`, `308` pour une méthode autre que
  `GET` et `HEAD` — à moins de `redirect_host_aliases: false`.
- Les boutiques par domaine : `phil_tenancy.shops`, `ShopNetwork` (catalogues inclus sur un niveau, comptes clients
  partagés), `OrderOrigin` et `ShopContext`.
- L'authentification par locataire : `phil_tenancy.authentication`, `TenantScopedUserProvider`, qui décore chaque
  fournisseur d'utilisateurs listé, `RememberSignInTenant`, et le port `AccountSharing` avec
  `ConfiguredAccountSharing`.
- Les pare-feu et les fournisseurs d'utilisateurs de chaque locataire : `authentication.tenant_firewalls`, chacun un
  `TenantRequestMatcher` nommé `phil_tenancy.request_matcher.<name>` pour le `request_matcher` d'un pare-feu ;
  `authentication.tenant_user_providers`, chacun un `TenantUserProviders` nommé `phil_tenancy.user_provider.<name>`,
  qui charge les comptes de chaque locataire depuis son propre fournisseur et ceux des autres depuis celui par défaut,
  et ne connaît aucun compte sans l'un ou l'autre.
- Le courriel par locataire : `phil_tenancy.mailer`, `TenantTransports`, qui décore `mailer.transports`, le port
  `TenantMailSettings`, `ConfiguredTenantMailSettings` et `TenantMail` ; un locataire sans domaine à lui est envoyé
  depuis l'expéditeur de la plateforme avec son propre `Reply-To`.
- `ResolveActiveTenant` refuse avec un `403` un compte connecté sur l'hôte d'un locataire qu'il ne peut atteindre, une
  session connectée sur un domaine central dont les hôtes partagent le témoin comprise ; `ActiveTenant::canReach()`.
  Un visiteur qui n'est pas connecté reste dans le locataire de l'hôte.
- Une session ouverte hors de tout locataire — sur un hôte central dont les hôtes partagent le témoin — n'est connectée
  que là : sur l'hôte d'un locataire, `TenantScopedUserProvider` la refuse à moins de
  `authentication.shared_sessions: true`, d'un `AccountSharing` qui la partage — `isShared()` reçoit un `$signedInOn`
  `null` —, ou que les locataires atteignables et l'écouteur de requête en décident.
- `ResolveHostTenant` journalise un avertissement, une fois par processus, pendant que `phil_tenancy.hosts` sert un
  locataire et que `framework.trusted_hosts` n'est pas fixé.
- Le cache par locataire : `phil_tenancy.cache`, activé par défaut quand `symfony/cache` est installé.
  `TenantCachePass` décore `cache.app` et chaque bassin construit sur lui avec `TenantScopedPool`, qui déplace chaque
  appel dans le sous-espace de noms du locataire actif par `withSubNamespace()`, et `cache.app.taggable` et les bassins
  à étiquettes avec `TenantScopedTagAwarePool`, qui préfixe chaque étiquette de l'espace de noms du locataire ; aucun
  locataire actif correspond à l'espace de noms global. Le locataire est lu à chaque appel ; entrer dans un locataire
  ou en sortir et `kernel.reset` valident ce qui a été enregistré en différé dans son propre locataire. Les bassins
  partagés propres à Symfony et `cache.global_pools` restent partagés ; `TenantCacheNamespace`, `TenantPools` et
  `TenantTags`.
- Le port `TenantPlacement` et l'objet valeur `Placement` : si un locataire vit dans la base partagée ou dans une base
  à lui, nommée par un identifiant vérifié ; le bundle n'enregistre aucune implémentation.
- Quitter le locataire réactive le filtre Doctrine sur chaque gestionnaire d'entités qui le connaît, y compris celui
  dont le filtre avait été désactivé pour un travail entre locataires.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
