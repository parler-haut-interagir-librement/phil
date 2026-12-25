<!-- phil-dev source-sha256=3e7aabb915d584822d926a0196eb567d4627c158e0421ad3430de742db50efa4 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/video-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.2.1-alpha.

### Modifié

- Accepte `phil/safe-http` 0.6, la version mineure qu'ouvre sa branche principale, ainsi que 0.5.1.

### Sécurité

- Exige au moins `phil/timed-text` 0.1.4-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus
  acceptées.

## 0.2.0-alpha - 2026-12-22

### Retiré

- Le kit Shadcn n'est plus proposé pour les recettes du lecteur : `phil/ux-kit-shadcn` est abandonné, et le lecteur se
  dessine avec `phil/ux-kit-bundle` seul.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.1.7-alpha - 2026-12-18

### Modifié

- Les dépendances de développement prennent `phil/ux-kit-bundle`, le nouveau nom de `phil/ux-kit`, que les suggestions
  nomment aussi.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

### Sécurité

- Refuse `symfony/routing` avant la 8.2.2 quand il est installé : le paquet s'en sert à l'exécution quand l'application
  l'a, et les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les versions antérieures, qui ne sont
  plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` et `CVE-2026-149621`.

## 0.1.6-alpha - 2026-12-16

### Modifié

- Exige `phil/safe-http` 0.5 et `phil/url` 0.2, les versions mineures publiées le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur
  les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-foundation` `CVE-2026-149603`
  (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.
- Exige `phil/safe-http` 0.5.1-alpha, sa dernière version de sécurité ; les versions antérieures ne sont plus acceptées.

## 0.1.5-alpha - 2026-12-11

### Sécurité

- Exige Symfony UX 3.9 (`symfony/ux-twig-component`), pour son durcissement des requêtes auxquelles les composants
  répondent ; les versions antérieures ne sont plus acceptées.

### Modifié

- Accepte `phil/safe-http` 0.4, la version mineure qu'ouvre sa branche principale, en plus de la 0.3.

## 0.1.4-alpha - 2026-12-08

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

### Sécurité

- `ProgressController`, dont la vérification de l'origine n'est pas une connexion, lit le visionnement avec
  `RequestBody::read()` de phil/safe-http : un `Content-Length` qui annonce plus que `MAX_BYTES` reçoit un `413` avant
  qu'un octet soit lu, là où le corps était d'abord lu jusqu'à un octet au-delà du kilooctet ; un corps sans longueur, ou
  plus long que ce qu'annonce sa longueur, est encore lu jusqu'à un octet au-delà et pas plus loin. Exige
  `phil/safe-http` 0.3.0-alpha.

## 0.1.3-alpha - 2026-12-01

### Sécurité

- Exige `phil/timed-text` 0.1.2-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.2-alpha - 2026-11-29

### Sécurité

- `ProgressController`, dont la vérification de l'origine n'est pas une connexion, comparait le corps à son kilooctet
  après l'avoir lu en entier. Il lit le flux jusqu'à un octet au-delà de `MAX_BYTES` et pas plus loin.

### Modifié

- Les prérequis de développement prennent `twig/twig` et `twig/html-extra` 3.31.1 ou plus récent, qui corrige les avis
  sur son bac à sable publiés le 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Modifié

- Les tests Node résolvent `@hotwired/stimulus` vers leur substitut par un hook synchrone donné à
  `module.registerHooks()`, sur le fil de chargement, au lieu de `module.register()`, que Node marque obsolète
  (DEP0205).
- Exige la dernière mineure de chaque dépendance (`symfony/service-contracts` 3.8), et de chaque prérequis de
  développement (`twig/twig` 3.31, `symfony/ux-twig-component` 3.8, `twig/extra-bundle` 3.31, `twig/html-extra` 3.31).

## 0.1.0-alpha - 2026-11-15

### Ajouté

- Les vidéos : `HostedVideo` avec ses `VideoSource`, un flux HLS et ses `TextTrack` ; `LinkedVideo` de YouTube ou de
  Vimeo, lue de l'adresse qu'un auteur colle, son lecteur sans témoins tiré de phil/url ; une affiche, une transcription
  et des chapitres de phil/timed-text pour les deux.
- Le lecteur `PhilVideo:Player` : une vidéo hébergée dessinée avec la recette Video du kit, sans lecture automatique,
  rien de récupéré avant que la personne le demande ; une vidéo liée derrière une façade faite de l'image du site, d'un
  bouton et d'un lien vers la plateforme ; les chapitres et la transcription à côté, des liens vers leurs instants pour
  une vidéo hébergée.
- Le contrôleur Stimulus `player` et sa feuille de style : le lecteur de la plateforme chargé seulement au clic, dans un
  cadre en bac à sable ; le flux HLS là où le navigateur le lit ; la recherche dans la vidéo ; le chapitre et la
  réplique courants marqués ; les parties regardées envoyées seulement quand la page dit que la personne a consenti.
- La progression du visionnement avec consentement : `ViewingProgress`, `Heatmap`, `ViewingTracker`, les ports
  `ViewingConsent` et `ViewingStore`, l'événement `VideoProgressed`, `NoViewingConsent`, `InMemoryViewingStore` et
  `CacheViewingStore`.
- `ProgressController` et sa route : un kilo-octet depuis une page du site, `204` compté ou non, jamais mis en cache.
- `TextTrackResponse` : une `Track` servie en WebVTT.
- La configuration `phil_video` : le suivi, son point d'accès, le consentement et le stockage, et le sous-dossier des
  recettes du kit.
- Les textes du lecteur en anglais, en français, en espagnol, en allemand, en italien et en portugais.
- Les cibles de fuzzing `linked-url` et `progress`.
- Le squelette du paquet, sa documentation dans `doc/`, `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
