<!-- phil-dev source-sha256=b87e994a22b8f9a4b49f76b9f773680faa44bc5fd2de9f04575797b2484fac16 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/pwa-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.5-alpha - 2026-12-22

### Sécurité

- Exige `twig/twig` 3.32.1 : la version de sécurité de Twig du 2026-12-21 corrige les avis sur les versions antérieures,
  qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé), `CVE-2026-156288`, `CVE-2026-156285` et
  `CVE-2026-156286`.

## 0.1.4-alpha - 2026-12-16

### Sécurité

- Le service worker ne conserve plus une réponse préchargée destinée à une seule personne. L'installation passait par
  `cache.addAll()`, qui garde tout succès, si bien qu'un chemin préchargé répondant `Cache-Control: private` ou
  `no-store` — une page qui lit la session, venue d'un `PrecacheProvider` — restait en cache pour la personne suivante
  sur l'appareil. L'installation récupère maintenant la liste en contournant le cache HTTP et conserve chaque réponse
  selon la règle de toute autre requête : un succès du site lui-même dont le `Cache-Control` n'a ni `no-store` ni
  `private`. Une réponse en échec fait toujours échouer l'installation. Le code du worker change d'adresse, donc sa
  version change : une fois actif, le nouveau worker supprime les caches des versions précédentes, avec les réponses
  privées qu'elles avaient préchargées.
- Exige `symfony/http-foundation`, `symfony/http-kernel` et `symfony/routing` en 8.2.2 : les versions de sécurité de
  Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés :
  `symfony/http-foundation` `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267` ;
  `symfony/http-kernel` `CVE-2026-149617` (élevé), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` et `CVE-2026-151743` ; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.

## 0.1.3-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/stimulus-bundle`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-25

### Sécurité

- Exige `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur substitut par un hook synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node marque obsolète
  (DEP0205).
- Exige la dernière mineure de chaque dépendance (`twig/twig` 3.31), and of each development requirement
  (`symfony/stimulus-bundle` 3.8).

## 0.1.0-alpha - 2026-11-13

### Ajouté

- `PhilPwaBundle` et sa configuration `phil_pwa` : le manifeste, le service worker, la disposition de la page hors ligne
  et le cache du manifeste.
- Le manifeste : `Manifest`, `Icon`, `Shortcut`, `DisplayMode`, `Orientation` et `IconPurpose`, chaque membre vérifié,
  les chemins résolus comme le fait un navigateur, lu par `ManifestReader`, avec la cible de fuzzing `manifest`, et
  écrit par `ManifestDocument` à `/manifest.webmanifest`, les icônes aux adresses que donne `AssetUrls`.
- Le service worker : `WorkerSettings`, `CacheRule` et `CacheStrategy` ; `ServiceWorkerScript`, qui sert à `/sw.js` les
  réglages, leur version et l'`importScripts()` du worker servi par AssetMapper ; le worker du bundle, avec sa liste de
  précache versionnée, les navigations réseau d'abord, les règles cache d'abord et réseau d'abord, la page hors ligne et
  l'activation sans attente ; les réponses marquées `private` ou `no-store` jamais gardées.
- `PrecacheProvider`, autoconfiguré, pour les chemins d'autres bundles.
- La page hors ligne à `/offline`, en anglais et en français, et les fonctions Twig `phil_pwa_head()`,
  `phil_pwa_manifest_path()`, `phil_pwa_service_worker_path()` et `phil_pwa_scope()`.
- Le contrôleur Stimulus `phil--pwa-bundle--pwa` : l'enregistrement, l'installation, la mise à jour, la connexion et le
  plein écran.
- Le contrôleur Stimulus `phil--pwa-bundle--presentation` : une page sur un second écran par l'API Presentation, ou une
  fenêtre à part et un BroadcastChannel.
- La recette Flex, sous `recipe/`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
