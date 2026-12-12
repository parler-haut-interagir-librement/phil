<!-- phil-dev source-sha256=0c74fc763206b810219d55abaee7aa29c4c0be170831236fd80030fe4d38a9d3 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/landing-pages` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-15

### Ajouté

- Les sections `Hero`, `Proof`, `Benefits`, `CallToAction`, `Faq` et `Form`, avec `Action`, `Image`, `Testimonial`,
  `Benefit` et `Question` : textes rognés, en UTF-8 et sans caractère de contrôle ; adresses limitées aux chemins du
  site, aux ancres de la page et à `http`, `https`, `mailto` et `tel` (celle qui commence par `//` ou `/\` quitte le
  site et est refusée).
- `LandingPage` : slug, titre, description, sections dans n'importe quel ordre, calendrier, noindex, adresse après
  expiration et campagne ; `withSections()` et `isIndexableAt()`.
- `Schedule` et `PageState` : publication et expiration.
- `LandingPageJson` : lit et écrit une page en JSON, en refusant un champ qu'il ne connaît pas, dans les `Limits` de
  sections, d'éléments, d'octets de texte et de document.
- `LandingPageStore` et `InMemoryLandingPageStore`.
- `LandingPageResolver` et `Resolution` : une page en ligne montrée, une page à venir introuvable, une page expirée
  renvoyée ailleurs (302) ou disparue (410), et un aperçu pour l'administration.
- `LandingPageRenderer`, `RenderedPage` et `FormEmbedder` : HTML simple aux classes du thème, chaque texte échappé,
  réponses repliées dans `<details>`, aucun script ; l'en-tête et l'en-tête de réponse `X-Robots-Tag` d'une page
  tenue hors des moteurs.
- `LandingPagesException`, `InvalidLandingPage`, `FormsUnavailable` et `UnsupportedSection`.
- La cible de fuzz `landing-pages-json`.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
