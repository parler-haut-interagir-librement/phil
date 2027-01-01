<!-- phil-dev source-sha256=d05fbc7c78334adefbcdce926a0a35f137b56c067c74b633db13c08c91ac7131 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/upload-scan-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.5-alpha.

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.9, la version mineure qu'ouvre sa branche principale,
  ainsi que 0.8.
- Les dépendances de développement acceptent `phil/monitoring-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.

### Corrigé

- Un numéro de page trop grand pour un entier dans l'adresse, `?page=99999999999999999999`, se lit de nouveau comme la
  page la plus lointaine : le Serializer de Symfony 8.2.3 le refuse, et la première page s'affichait.

## 0.2.4-alpha - 2026-12-26

### Sécurité

- Refuse `phil/media-bundle` avant la 0.8.0-alpha, sa dernière version de sécurité, quand il est installé ; les versions
  antérieures ne sont plus acceptées.
- `FileInfected` et `FileFlagged` portaient tel quel le nom que l'expéditeur a donné : un saut de ligne forgeait une ligne
  dans le journal d'un écouteur, et une marque de direction montrait `exe.png` pour un autre fichier. Le nom des
  événements et de la quarantaine, la vôtre comprise, est maintenant en UTF-8 valide, sans caractère de contrôle ni de
  formatage, 255 octets au plus. Exige `ext-mbstring`.

### Modifié

- La documentation demande ClamAV 1.5.5, ou 1.4.7 sur la ligne 1.4, les versions de sécurité du 2026-11-18, et dit
  comment mettre à jour une image déjà téléchargée.
- Les dépendances de développement acceptent `phil/monitoring-bundle` 0.6, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.5.

## 0.2.3-alpha - 2026-12-22

### Modifié

- Les dépendances de développement prennent `phil/media-bundle` 0.7 et `phil/monitoring-bundle` 0.5, les versions
  mineures publiées le 2026-12-18, et aucune plus ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-18

### Sécurité

- Refuse `symfony/http-kernel`, `symfony/routing` et `symfony/security-core` avant la 8.2.2 quand ils sont installés :
  le paquet s'en sert à l'exécution quand l'application les a, et les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-kernel`
  `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`,
  `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et
  `CVE-2026-149621` ; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` et `CVE-2026-149627`.

## 0.2.1-alpha - 2026-12-16

### Sécurité

- Exige `symfony/http-foundation`, `symfony/serializer` et `symfony/validator` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ; `symfony/serializer`
  `CVE-2026-149609` (élevé), `CVE-2026-149611` (élevé), `CVE-2026-149613` (élevé), `CVE-2026-149614` (élevé),
  `CVE-2026-151725` (élevé), `CVE-2026-149615` et `CVE-2026-149636` ; `symfony/validator` `CVE-2026-151738` (élevé).

## 0.2.0-alpha - 2026-12-15

### Sécurité

- `UploadScanner::inspectContents()`, par lequel `ScanningMediaStorage` et `phil/document-import-bundle` analysent les
  octets qu'ils conservent, ne vérifiait pas la copie qu'il analyse : un tampon qui ne s'ouvrait pas, ou une écriture
  écourtée, comme un fichier temporaire sur un disque plein, laissait l'antivirus lire moins d'octets que le fichier
  conservé. Ces octets sont désormais refusés, quelle que soit la politique des fichiers non analysés, avec le résultat
  d'erreur `The file could not be copied whole for the scan.`. Le nouvel argument de constructeur `contentsBuffer`
  nomme le tampon, `php://temp` par défaut.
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
- Exige `phil/upload-scan` 0.1.2-alpha, publiée en même temps que cette version avec ses correctifs de sécurité (audits
  P-9, P-15) ; les versions antérieures ne sont plus acceptées.
- Un original de `phil/media-bundle` est analysé sous le nom sous lequel il a été envoyé, `photo.php.jpg`, maintenant
  que la médiathèque le stocke sous l'extension de son type détecté, `photo.bin` : `ScanningMediaStorage` implémente
  `NamedMediaStorage` de la médiathèque, si bien que l'antivirus, `FileInfected` et la fiche de la quarantaine nomment
  le fichier que l'utilisateur a envoyé, celui que cherche une enquête. Le fichier en quarantaine reste nommé par des
  chiffres aléatoires ([ASVS 5.3.2](doc/fr/asvs.md)).

### Modifié

- Accepte `phil/monitoring-bundle` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.
- Refuse `phil/media-bundle` avant la 0.6 quand il est installé, la première version avec `NamedMediaStorage`, que
  `ScanningMediaStorage` implémente ; les dépendances de développement demandent la 0.6.

## 0.1.4-alpha - 2026-12-11

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.5, la version mineure de sa branche principale, en
  plus de la 0.4.

### Sécurité

- Refuse `easycorp/easyadmin-bundle` avant 5.11 quand il est installé, la 5.11 échappant la valeur formatée de
  `ColorField` dans son attribut `title` et bornant le numéro de page d'un index ; les avis corrigés en 5.10.1 et 5.10.2
  (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) restent
  exclus.

## 0.1.3-alpha - 2026-12-01

### Modifié

- Les dépendances de développement acceptent `phil/media-bundle` 0.3, la version mineure de sa branche principale et
  aucune plus ancienne, pour que le paquet s'installe seul à côté de ce bundle.
- Les dépendances de développement demandent la dernière version mineure de chaque dépendance (`twig/twig` 3.31,
  `easycorp/easyadmin-bundle` 5.10, `symfony/event-dispatcher-contracts` 3.8, `symfony/translation-contracts` 3.8).
- Les dépendances de développement exigent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.
- Les dépendances de développement exigent `easycorp/easyadmin-bundle` 5.10.4 ou plus récent, la version qui corrige
  GHSA-f7rw-7wx5-3c54 : un lien vers une route, comme les liens de menu de ce bundle, passait ses `routeParams` au
  contrôleur de cette route comme arguments.
- Exige `symfony/serializer`, `symfony/property-access` et `symfony/property-info` 8.2 : les pages lisent leur chaîne de
  requête avec `#[MapQueryString]`, et ont besoin du Serializer de FrameworkBundle, actif dès que `symfony/serializer`
  est installé.
- `QuarantinePurger` et `FilesystemQuarantine`, quand on ne leur donne aucune horloge, lisent l'horloge globale de
  `symfony/clock`, `Clock::get()`, que `ClockSensitiveTrait::mockTime()` fige dans un test. Exige `symfony/clock` 8.2.

### Corrigé

- La liste de la quarantaine lit `?page=` dans `PageQuery` avec `#[MapQueryString]` et `skip_invalid_attributes` : une
  valeur qui n'est pas un nombre entier (`?page=abc`, `?page[]=2`) montre la première page au lieu de répondre 400, une
  page inférieure à 1 la première, et une page au-delà de 100 000 la cent millième, pour que le décalage de la requête
  reste borné.

### Sécurité

- Exige `phil/upload-scan` 0.1.1-alpha, qui lit une réponse de clamd tronquée, ou un flux source bloqué, comme une
  erreur et non plus comme un fichier sain ; les versions antérieures ne sont plus acceptées.
- Entre en conflit avec `easycorp/easyadmin-bundle` sous la 5.10.4, la version qui corrige GHSA-f7rw-7wx5-3c54 : une
  application ne peut pas installer ce bundle à côté d'un EasyAdmin vulnérable, qui reste facultatif.

## 0.1.2-alpha - 2026-11-20

Une quarantaine qui atteint `public/` par un lien symbolique est refusée comme celle
qui est écrite dessous.

### Ajouté

- La [correspondance avec l'ASVS 5.0](doc/fr/asvs.md), et l'ordre de la validation et du vote pour
  `#[MapUploadedFile]` dans [la validation](doc/fr/validation.md#vérifier-laccès-avant-lanalyse).

### Sécurité

- Le répertoire de quarantaine était comparé à `public/` tel qu'écrit : un `var/quarantine` lié dans `public/`, ou un
  `public/` lié au parent du répertoire, passait, et le serveur web aurait servi les fichiers infectés. Les deux chemins
  sont aussi comparés une fois leurs liens symboliques suivis.

## 0.1.1-alpha - 2026-11-18

Un fichier en quarantaine et son registre sont lisibles par leur seul propriétaire dès
qu'ils existent, et un répertoire de quarantaine ouvert est restreint à son propriétaire. Voir
[La quarantaine et les événements](doc/fr/quarantine-and-events.md).

### Ajouté

- L'argument `tightenOpenDirectory` de `FilesystemQuarantine`, et l'option `quarantine.tighten_open_directory`, vraie
  par défaut : faux refuse un répertoire ouvert à son groupe ou aux autres utilisateurs au lieu de le restreindre.
- L'option `admin.enabled`, vraie par défaut : faux laisse de côté la page d'administration de la quarantaine, son
  contrôleur et sa vérification CSRF, pour une application qui a installé `symfony/security-csrf` pour ses propres
  formulaires.
- `CsrfProtectionPass` : avec la page d'administration enregistrée et `framework.csrf_protection` désactivé, la
  construction du conteneur s'arrête avec un message qui nomme les deux issues.
- La page de documentation [CSRF](doc/fr/csrf.md) : ce qui porte un jeton, pourquoi il est exigé par défaut, son envoi
  depuis un formulaire ou avec `fetch`, et une application qui a installé le composant pour une autre raison.

### Modifié

- `phil/media-bundle` 0.2 est accepté à côté de 0.1.
- Le bundle ajoute le jeton CSRF `phil_upload_scan_quarantine` aux jetons sans état de FrameworkBundle : les
  suppressions de la page d'administration sont vérifiées par l'origine de la requête, sans session.
- `FilesystemQuarantine::isolate()` restreint à `0700` un répertoire existant ouvert à son groupe ou aux autres
  utilisateurs avant d'y garder un fichier, et échoue avec `QuarantineFailed`, en nommant le répertoire et son mode,
  quand il ne peut pas.
- La copie et le registre sont écrits comme fichiers temporaires du répertoire créés en `0600`, puis reçoivent leur nom
  en une seule étape, le registre en dernier ; un échec ne laisse ni l'un ni l'autre, ni fichier temporaire. Un
  répertoire atteint par un lien symbolique est utilisé là où pointe le lien.

### Sécurité

- Le registre d'un fichier en quarantaine, qui contient le nom sous lequel il a été envoyé et la signature trouvée,
  était créé avec le mode par défaut, et la copie n'était restreinte à `0600` qu'après sa création : dans un répertoire
  qui leur était ouvert, d'autres utilisateurs de la machine pouvaient lire les deux. Ni l'un ni l'autre n'est lisible
  par un autre utilisateur à aucun moment.

## 0.1.0-alpha - 2026-11-14

### Ajouté

- `PhilUploadScanBundle` et la configuration `phil_upload_scan` : l'analyseur (`clamd`, `fake`, `null` ou un
  identifiant de service), l'adresse, les délais et les blocs de clamd, la limite de taille, `on_error`, la
  quarantaine, son administration (`admin.role`, `admin.layout`, `admin.page_size`), sa période de conservation
  (`quarantine.retention_days`), le transport des nouvelles analyses (`rescan.transport`, ajouté à l'acheminement de
  Messenger) et les intégrations ; une mauvaise adresse de clamd, ou une quarantaine sous `public/`, fait échouer la
  construction du conteneur.
- `UploadScanner` et `Inspection` : un chemin, un contenu ou un flux analysé, tranché par la politique, un fichier
  infecté mis en quarantaine depuis le début de son flux, lu en entier quoi qu'on en ait lu auparavant, `FileInfected`
  et `FileFlagged` distribués.
- La contrainte `#[CleanFile]` et `CleanFileValidator`, pour un `UploadedFile`, un `File` ou un chemin, avec les codes
  `INFECTED_ERROR` et `NOT_SCANNED_ERROR` et les messages que choisit l'application.
- `Quarantine`, son port, et `FilesystemQuarantine` : chaque fichier infecté gardé sous un identifiant aléatoire, lu et
  écrit par son propriétaire seulement, à côté d'un registre de son nom, de sa signature et de sa date ; une mise en
  quarantaine qui échoue est journalisée et le fichier quand même refusé.
- `QuarantineInventory` et `QuarantinedFile`, implémentés par `FilesystemQuarantine` : les registres listés du plus
  récent au plus ancien, lus par identifiant, supprimés avec leur fichier. `QuarantineAdminController`,
  `config/admin_routes.php` et ses gabarits : la quarantaine une page à la fois, un fichier supprimé définitivement
  derrière un jeton CSRF et journalisé, chaque page derrière `admin.role`, le contenu d'un fichier jamais affiché ;
  `QuarantineInventoryPass`, qui donne l'inventaire à la quarantaine quand elle peut être listée et retire la page
  sinon ; `QuarantineAdmin::menuItem()`, le lien d'un menu EasyAdmin vers la page.
- `QuarantinePurger` et la commande `phil:upload-scan:purge-quarantine` : les fichiers en quarantaine gardés plus
  longtemps que la période de conservation supprimés définitivement avec leurs registres, une page de l'inventaire à la
  fois, au plus `--max` par exécution, chaque suppression journalisée ; `--days` pour une autre période de
  conservation, `--dry-run` pour seulement compter.
- `RescanFile`, un message de deux identifiants, `RescanTarget`, autoconfiguré avec l'étiquette
  `phil_upload_scan.rescan_target`, et `RescanFileHandler`, enregistré quand Messenger est installé ; `FileRescanned`,
  distribué une fois que la cible a résolu la nouvelle inspection, pour les paquets qui gardent des fichiers.
- `ScanningMediaStorage` : les originaux de `phil/media-bundle` analysés avant d'être stockés, refusés avec
  `InvalidMedia`.
- `ScannerHealthCheck` : l'antivirus en service avec sa version, ou dégradé, pour `phil/monitoring-bundle`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec un service clamd pour Docker Compose.
- Une suite fonctionnelle qui suit un téléversement jusqu'à la quarantaine et sa page dans une application démarrée,
  sur l'analyseur factice ou un vrai clamd, et la cible de fuzz `quarantine-record`.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
