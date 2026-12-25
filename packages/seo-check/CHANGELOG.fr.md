<!-- phil-dev source-sha256=cad80fd20e311304f02291f177bf5a72c317a02155b0598ebfe15bfb739dab03 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/seo-check` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Refuse `phil/link-checker` avant la 0.2.1-alpha, sa dernière version de sécurité, quand il est installé ; les versions
  antérieures ne sont plus acceptées.
- Refuse `phil/social-cards` avant la 0.1.4-alpha, sa dernière version de sécurité, quand il est installé ; les
  versions antérieures ne sont plus acceptées.

## 0.3.0-alpha - 2026-12-22

### Ajouté

- La règle `robots-txt`, parmi les règles par défaut après `indexing` quand le robots.txt de chaque vitrine ou canal
  est donné par le nouveau port `ChannelRobots` : un rendu indexable qu’une règle du robots.txt tient à l’écart des
  robots d’exploration est une erreur, dans son canal s’il en a un ; un rendu non indexable mais tenu à l’écart est un
  avertissement, puisque les robots ne peuvent pas lire son `noindex`. Le pont `Bridge\LinkChecker\RobotsTxtChannels`
  lit ces fichiers par `phil/link-checker`.
- La règle `canonical` dit, en information, le sort de chaque paramètre de l’adresse d’un rendu dans l’adresse
  canonique qu’il nomme : gardé ou retiré.

### Modifié

- Les dépendances de développement prennent `phil/structured-data` 0.2, la version mineure publiée le 2026-12-18, et
  aucune plus ancienne.
- Les dépendances de développement prennent `phil/link-checker` 0.2, la version mineure qui sort avec lui, et aucune
  plus ancienne.

## 0.2.0-alpha - 2026-12-18

### Ajouté

- La règle `repeated-filters`, parmi les règles par défaut après `crawlable-links` : un rendu dont l'adresse répète un
  paramètre avec la même valeur et qui répond par un succès est une erreur, puisque Google demande à la navigation à
  facettes de répondre à une telle adresse par 404 ; un lien de la page vers une telle adresse est un avertissement.

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/publishing` 0.1.1-alpha, qui n'accepte plus les versions vulnérables de ses propres dépendances ; les
  versions antérieures ne sont plus acceptées.
- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme un navigateur l'ouvre, pour que `..` et ses encodages ne
  franchissent plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-24

### Ajouté

- `SeoChecker` et `Report` : les règles exécutées sur une page publiée, dans l'ordre, et les points à corriger énumérés
  par règle, par gravité — erreur, avertissement, information — et par sujet, sans note globale et sans jamais bloquer
  la publication ; une règle qui lance une exception est signalée comme un avertissement qui nomme sa classe, et les
  autres règles s'exécutent quand même.
- `CheckedPage`, `RenderedPage` et `Rendering` : la page telle que publiée — l'adresse canonique, la langue,
  l'indicateur « indexable », si elle est indexable dans chaque canal — et ses rendus, à sa propre adresse, aux autres
  chemins qui y mènent et pour chaque canal, avec leur statut et leurs en-têtes ; `InvalidPage` et
  `SeoCheckException`.
- `PageCheckFactory` : la page à vérifier construite à partir du `PagePublished` de phil/publishing, le port
  `RenderedPages`, qui donne le HTML sans requête, et le port `ChannelIndexing`.
- `MarkupReader` et `PageMarkup` : la page lue une seule fois par `Dom\HTMLDocument`, comme l'analyse un navigateur, sa
  taille, ses éléments et ses textes bornés, son jeu de caractères tiré de `Content-Type` ou de la page ; `Address`,
  les adresses de la page résolues et lues par phil/url ; `RobotsDirectives`, les directives de
  `<meta name="robots">`, du `<meta>` de chaque robot d'indexation et de `X-Robots-Tag` ; la cible de fuzz
  `seo-check-page`.
- Les règles par défaut, d'après les audits SEO de Lighthouse, par `DefaultRules` : `http-status`, `page-size`,
  `document-title`, `meta-description`, `document-language`, `single-h1`, `canonical` — sur chaque chemin vers la page
  —, `indexing` — par canal —, `hreflang` — valide et réciproque par `RenderedPages` —, `crawlable-links`, `link-text`
  — avec les textes génériques de six langues dans `GenericLinkTexts` — et `image-alt` ; `broken-links`, à partir du
  port `LinkStatuses` ; l'interface publique `SeoRule`.
- Les classes de `Bridge\`, pour les bibliothèques suggérées et installées en développement : `structured-data`, par
  le `Validator` de phil/structured-data, `share-tags`, par le `TagCheck` de phil/social-cards, et
  `LinkCheckerStatuses`, le port `LinkStatuses` par le `LinkChecker` de phil/link-checker — une redirection `301` ou
  `302`, un hôte qui n'existe pas `404`, ce que le vérificateur n'a pas pu dire écarté.
- `TextRenderer`, `JsonRenderer` et `HtmlRenderer` derrière `ReportRenderer` ; les messages du domaine
  `phil_seo_check` en anglais et en français, par `Translation\Messages`.
- La documentation : l'installation avec un écouteur de `PagePublished`, les règles, les points d'extension, les tests
  et la référence ; le banc d'essai d'une longue page.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
