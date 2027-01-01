<!-- phil-dev source-sha256=d456d0097ade834d90ba7bffd8c5e36a738699edb7c42231b233f41c50c014df -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/error-tracking-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.2-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.10, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.9.
- Les dépendances de développement acceptent `phil/monitoring-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Corrigé

- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

## 0.3.1-alpha - 2026-12-29

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/error-tracking.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.
- Un tableau large défile dans son propre cadre, que le clavier atteint, au lieu d'élargir la page.

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.9, la version mineure qui sort avec lui, et
  aucune plus ancienne.

### Sécurité

- Refuse `phil/notifications-bundle` avant la 0.9.0-alpha, sa dernière version de sécurité, quand il est installé ;
  les versions antérieures ne sont plus acceptées.
- Exige `phil/error-tracking` 0.2.1-alpha, sa dernière version de sécurité ; les versions plus anciennes ne sont plus
  acceptées.

## 0.3.0-alpha - 2026-12-26

Voir [Mise à niveau](UPGRADE.fr.md).

### Ajouté

- `request_headers` nomme les en-têtes de la requête à garder en plus de ceux par défaut.
- `browser.rate_limit.alerts` borne les nouveaux groupes qu'annoncent les rapports du navigateur, 10 par minute par
  défaut, tous clients réunis.

### Modifié

- **Rupture** : exige `phil/error-tracking` 0.2, dont `ErrorStore` a deux méthodes de plus, et dont les événements ne
  gardent que quelques en-têtes. Une application qui a son propre magasin les implémente.
- Une exception dont la classe porte `#[WithHttpStatus]` sous 500, dont un accès refusé ou une connexion manquante, n'est
  plus capturée, sauf si `capture.http.client_errors` vaut true. Le gestionnaire Monolog laisse de côté les exceptions
  d'erreurs du client par la même règle : le noyau journalise une 404 au niveau `error`, et elle entrait par là.
- Les dépendances de développement acceptent `phil/rate-limit-bundle` 0.4, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.3.3.
- Les dépendances de développement prennent `phil/notifications-bundle` 0.8, la version mineure qui sort avec lui, et
  aucune plus ancienne.
- Accepte `phil/rate-limit` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.3.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.
- Les dépendances de développement acceptent `phil/monitoring-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.5.

### Corrigé

- Une erreur journalisée dans une transaction ensuite annulée n'est plus perdue : l'écouteur qui reçoit la même exception
  par la suite la capture de nouveau.
- Une capture qui échoue dans une transaction de l'application ne la gâche plus : sur PostgreSQL, deux premiers événements
  simultanés ou une table absente faisaient échouer chaque écriture suivante de l'application.
- Un événement et son groupe sont écrits ensemble ou pas du tout : un groupe écrit sans son événement n'alertait jamais.
- Un groupe résolu ou ignoré pendant la capture d'un de ses événements revenait à son ancien statut.

### Sécurité

- Le jeton d'un chemin déclaré dans `token_path_prefixes` ne reste plus dans les cadres, le coupable et l'alerte d'une
  erreur levée par un script écrit dans la page, ni dans les en-têtes `HX-Current-URL` et `X-Original-URL`. L'adresse
  brute du client et les jetons que portaient d'autres en-têtes ne sont plus gardés. Ce qui est déjà dans le magasin y
  reste jusqu'à la purge : voir [Mise à niveau](UPGRADE.fr.md).
- Une alerte envoyée à un salon de clavardage n'appelle plus ses membres et ne cache plus une adresse derrière un autre
  libellé : n'importe qui pouvait écrire un tel texte dans le rapport d'un navigateur.
- La limite des rapports du navigateur compte un client IPv6 par son réseau de 64 bits : une machine la dépassait en
  changeant d'adresse. Les comptes repartent une fois à zéro.
- Refuse `phil/notifications-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.2.3-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/monitoring-bundle` 0.5, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Un test tient la liste des erreurs à son nombre de requêtes, afin qu'aucune requête ne s'ajoute pour chaque ligne.
  Les dépendances de développement prennent `phil/dev-tools`, dont `QueryBudget` les compte.

### Corrigé

- La fenêtre du contrôle de surveillance dure le temps prévu autour d'un changement d'heure, quand l'horloge est dans un
  fuseau qui en a un : l'écart était d'une heure.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/notifications-bundle` 0.7, la version mineure publiée le 2026-12-16,
  et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6 et 0.2.

### Sécurité

- Refuse `symfony/routing` et `symfony/security-core` avant la 8.2.2 quand ils sont installés : le paquet s'en sert à
  l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et
  `CVE-2026-149627`.
- Exige `phil/rate-limit` 0.1.3-alpha, son dernier correctif de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/serializer` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/serializer` `CVE-2026-149609`
  (élevé), `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé), `CVE-2026-151725` (élevé),
  `CVE-2026-149615` et `CVE-2026-149636`.

## 0.2.0-alpha - 2026-12-15

### Sécurité

- Refuse `easycorp/easyadmin-bundle` avant la 5.11.2 quand il est installé : la version de sécurité du 2026-12-15
  corrige les avis sur les versions jusqu'à la 5.11.1, dont des actions personnalisées et des formulaires imbriqués qui
  passent outre `setEntityPermission()` ou les voteurs `EA_ACCESS_ENTITY`, la recherche, les filtres et le tri qui
  lisent des champs restreints, et des fichiers téléversés enregistrés sous une extension exécutable ou HTML. Les 22
  avis du 2026-12-15, tous corrigés par la 5.11.2 : `GHSA-6f79-wg5c-74vr` et `GHSA-cvr9-v475-4f6g` (élevés) ;
  `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`, `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`,
  `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`, `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`,
  `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`, `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`,
  `GHSA-wp2c-2c4w-fhmv` et `GHSA-xhhj-2rrf-xx5c` (moyens) ; `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` et
  `GHSA-84qg-g3px-fp77` (faibles).
- Exige `phil/error-tracking` 0.1.3-alpha, publiée en même temps que cette version avec son correctif de sécurité (audit
  P-52) ; les versions antérieures ne sont plus acceptées.

### Modifié

- `ErrorTrackingAdmin::menuItem()` pointe vers le contrôleur (`MenuItem::linkTo()` sur l'action `index`) plutôt que
  vers la route d'un tableau de bord (`MenuItem::linkToRoute()`), comme les liens des autres bundles : le lien ouvre la
  liste sur le tableau de bord qui affiche le menu, et la méthode ne prend plus le nom de la route du tableau de bord.
  Elle rend un `ControllerMenuItem` au lieu d'un `RouteMenuItem`.
- Accepte `phil/monitoring-bundle` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.
- Accepte `phil/url` 0.2, la version mineure qu'ouvre sa branche principale, ainsi que 0.1.6.

## 0.1.5-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.
- Refuse `easycorp/easyadmin-bundle` avant 5.11 quand il est installé, la 5.11 échappant la valeur formatée de
  `ColorField` dans son attribut `title` et bornant le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2
  (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent
  exclus.

## 0.1.4-alpha - 2026-12-08

### Sécurité

- Exige `phil/ip-anonymizer` 0.1.1-alpha, qui ne laisse plus passer l'adresse IPv4 d'un client par une adresse 6to4,
  Teredo ou NAT64 ; les versions antérieures ne sont plus acceptées.
- Exige `phil/error-tracking` 0.1.2-alpha, qui n'accepte plus les versions de `phil/ip-anonymizer` antérieures à son
  correctif de sécurité ; les versions antérieures ne sont plus acceptées.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

## 0.1.3-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/notifications-bundle` 0.5, la version mineure de sa branche
  principale et aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement acceptent `phil/privacy-bundle` 0.4, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement exigent `phil/rate-limit-bundle` 0.2.
- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne
  de requête avec `#[MapQueryString]`, et ont besoin du Serializer de FrameworkBundle, actif dès que
  `symfony/serializer` est installé.

### Corrigé

- La liste des groupes d'erreurs lit `?page=` dans `PageQuery` avec `#[MapQueryString]` et `skip_invalid_attributes` :
  une valeur qui n'est pas un nombre entier (`?page=abc`, `?page[]=2`) montre la première page au lieu de répondre 400,
  une page sous 1 la première, et une page au-delà de 100 000 la 100 000e, pour que le décalage de la requête reste
  borné.

## 0.1.2-alpha - 2026-11-27

### Modifié

- `WorkerFailureListener` écoute aussi le `HandlerFailureEvent` de Messenger : l'événement d'un message en échec porte
  le *handler* qui a échoué sous `handler`, et chaque *handler* qui a échoué est capturé comme son propre événement.
  Les noms sont gardés faiblement, pour le message en cours de traitement, et oubliés à `kernel.reset`.

## 0.1.1-alpha - 2026-11-25

### Modifié

- La page d'un groupe lit chaque chaîne de haut en bas, l'exception levée en premier, chaque exception précédente
  marquée « Caused by » et la cause première en dernier, marquée « Root cause » ; chaque suite de cadres sous `vendor/`
  est repliée dans un élément `<details>` qui dit combien il en contient et s'ouvre sans script.
- Les dépendances de développement acceptent `phil/notifications-bundle` 0.4 et `phil/privacy-bundle` 0.3, les
  versions mineures de leurs branches principales et aucune plus ancienne, pour que le paquet s'installe seul à côté de
  ces bundles.
- Exige la dernière version mineure de chaque dépendance (`doctrine/dbal` 4.6, `symfony/service-contracts` 3.8) et de
  chaque dépendance de développement (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, …).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.
- Les dépendances de développement exigent `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige
  GHSA-f7rw-7wx5-3c54 : un lien vers une route, comme les liens de menu de ce bundle, passait ses `routeParams` au
  contrôleur de cette route comme arguments.

### Corrigé

- Le bundle s'installe et se compile sans `phil/monitoring-bundle` : la configuration ne lit plus le seuil le plus
  élevé de nouveaux groupes dans `ErrorStoreCheck`, dont l'interface vient de ce bundle, mais dans
  `NewGroupsThreshold::MAX` ; la vérification de santé n'est enregistrée que quand ce bundle est installé et activé.
- Le *handler* des alertes mises en file est lié au bus par défaut, celui sur lequel elles sont distribuées : une
  application qui a un bus de requêtes à côté n'y trouve plus le *handler*, et son conteneur se compile.
- La passe de compilation qui retire les *handlers* Messenger s'exécute avant celle de `symfony/messenger`, que
  Symfony 8.2 enregistre dans son propre bundle à la priorité par défaut : le conteneur n'échoue plus à se construire
  avec un localisateur de *handlers* qui nomme un service retiré.

### Sécurité

- L'étranglement des erreurs de navigateur comptait chaque client par le HMAC de son adresse sous le secret lui-même,
  `%kernel.secret%` par défaut, le même hachage que d'autres bundles gardaient pour la même adresse.
  `BrowserErrorReceiver` dérive sa clé par HKDF-SHA256 sous `phil_error_tracking.browser_throttle`
  (`BrowserErrorReceiver::USAGE`).
- Entre en conflit avec `easycorp/easyadmin-bundle` sous 5.10.4, la version qui corrige GHSA-f7rw-7wx5-3c54 : une
  application ne peut installer ce bundle à côté d'un EasyAdmin vulnérable, qui reste facultatif.

## 0.1.0-alpha - 2026-11-20

### Ajouté

- `PhilErrorTrackingBundle` et la configuration `phil_error_tracking` : version, environnement, répertoire du projet,
  taux d'échantillonnage, bornes, champs nettoyés, préfixes de chemins à jetons filtrés dans l'adresse, le `Referer` et
  l'`Origin`, exceptions ignorées, adresse du client tronquée, étranglement par groupe, points
  de capture, stockage, alertes, vérification de santé, pages d'administration désactivées à moins d'être activées,
  point d'accès des navigateurs et horloge.
- `SafeCapture` : la garde par laquelle passe chaque point de capture, qui ne lève jamais d'exception, refuse une
  capture pendant qu'une autre s'exécute, journalise une capture en échec une fois par sa classe, et prend un
  *throwable* une fois jusqu'à ce que les services soient réinitialisés, l'enregistrement de journal de sa classe, de
  son fichier et de sa ligne compris.
- `ExceptionListener` et `RequestSummaries` : l'exception d'une requête capturée avec sa requête réduite, avant que le
  noyau la journalise, les erreurs du client laissées de côté à moins d'être demandées ; les en-têtes qui portent
  l'adresse brute du client à travers les mandataires jamais gardés.
- `WorkerFailureListener` : un message en échec capturé une fois qu'il ne sera plus réessayé, déballé de l'enveloppe
  de Messenger, étiqueté avec sa classe et son transport ; les alertes propres au bundle jamais capturées.
- `ConsoleErrorListener` : l'erreur d'une commande, étiquetée avec son nom et son code de sortie.
- `ErrorTrackingHandler` : un *handler* Monolog pour les enregistrements d'un niveau et plus, par leur exception ou
  leur message ; une exception qu'un processeur de caviardage comme celui de phil/privacy-bundle a changée en tableau
  garde sa classe, son fichier et sa ligne, et son groupe.
- `DbalErrorStore`, `ErrorTables` et `SchemaListener` : les groupes et les événements plafonnés dans
  `phil_error_group` et `phil_error_event`, leurs instants en `datetime_utc_immutable` ; `ErrorGroupReader`, les
  lectures des pages et la purge.
- `PurgeCommand`, `phil:error-tracking:purge`, par rétention.
- `StatusCommand`, `phil:error-tracking:status` : les points de capture activés, si le magasin répond et combien de
  groupes il garde, et où vont les alertes ; un magasin qui ne répond pas la fait échouer, des alertes sans
  destination donnent un avertissement.
- `AdminController` et ses gabarits : les groupes par statut et par page, un groupe avec ses derniers événements et
  ses traces, et les formulaires qui le résolvent, l'ignorent ou le rouvrent, pour un rôle, avec un jeton CSRF, et
  l'avis des alertes sans destination sur les deux pages ; la mise en page définit les blocs `title` et `main`.
- `ErrorTrackingAdmin` et `@PhilErrorTracking/easyadmin/layout.html.twig` : avec EasyAdminBundle enregistré, les mêmes
  pages greffées sur chaque tableau de bord par `#[AdminRoute]`, rendues dans la page de contenu d'EasyAdmin, leurs
  liens et redirections sur les routes du tableau de bord, et le lien du menu du tableau de bord.
- `ChatterAlerter`, `MessengerAlerter`, `AlertErrorGroup` et `AlertErrorGroupHandler` : un message de clavardage pour
  un premier événement ou une régression, mis en file avec des identifiants seulement ou envoyé tout de suite ; activé
  par défaut.
- `AlertDestination`, `UndeliveredAlerter` et `AlertsPass` : l'état dégradé des alertes activées sans destination —
  aucun destinataire, aucune audience, aucun chatter —, qui ne fait rien échouer et est signalé par un avertissement
  par alerte nommant l'empreinte du groupe, les pages d'administration et la commande de statut.
- `NotificationAlerter` et `ErrorGroupSubjects` : l'alerte comme type de notification
  `phil_error_tracking.group_alert` de phil/notifications-bundle, à des destinataires ou à une audience, avec ses
  traductions.
- `ErrorStoreCheck` : la vérification de santé de phil/monitoring-bundle, sur le magasin et sur une rafale de nouveaux
  groupes.
- `RateLimiterThrottle` : les étranglements des groupes et des navigateurs sur `symfony/rate-limiter` ;
  `LimiterCaptureThrottle`, les navigateurs comptés par le limiteur `phil_error_tracking.browser` de
  phil/rate-limit-bundle ; le `RateLimitGuard` de phil/rate-limit, exigé, qui refuse une limite de débit sans son
  composant ou, à moins que `single_server` soit fixé, sur un bassin local à chaque serveur en `prod`, chaque chemin de
  configuration signalé.
- `BrowserErrorParser`, `BrowserError`, `BrowserErrorReceiver`, `Receipt` et `BrowserErrorController` : le point
  d'accès des erreurs des navigateurs, vérifié par type de média, taille, origine, jeton et étranglement, son analyseur
  soumis au fuzz ; la page et les origines configurées lues par `phil/url`, la page gardée normalisée et sans sa
  requête ni son fragment.
- Le contrôleur Stimulus `capture`, qui signale les erreurs et rejets non interceptés de la fenêtre, bornés par page,
  chargé d'emblée et mappé pour AssetMapper sous `@phil/error-tracking-bundle` ; ses tests sous l'exécuteur de tests de
  Node, exécutés avec les suites du paquet.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec un guide de sentry-symfony vers les
  points de capture.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
- La recette Flex dans `recipe/0.1` : le bundle, `config/packages/phil_error_tracking.yaml`, avec la version lue dans
  `APP_RELEASE` et les pages d'administration activées, et leurs routes sous `/admin/errors`.
