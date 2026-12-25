<!-- phil-dev source-sha256=45c6e074b8edefce4b8780a47b05efc09c92edb4d07743c5b0dbdf85506bfc13 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/highlight-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

### Modifié

- Les dépendances de développement acceptent `phil/ujo` 0.4, la version mineure qu'ouvre sa branche principale, ainsi
  que 0.3.

## 0.1.2-alpha - 2026-12-22

### Modifié

- Les prérequis de développement demandent la dernière mineure de chaque dépendance (`twig/twig` 3.31).
- Les prérequis de développement prennent `twig/twig` 3.31.1 ou plus récent, qui corrige les avis sur son bac à sable
  publiés le 2026-11-24.
- Les dépendances de développement prennent `phil/ujo` 0.2, la version mineure publiée le 2026-12-15, et aucune plus
  ancienne.

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.1.1-alpha - 2026-11-15

### Corrigé

- La feuille de style est associée dans la configuration d'AssetMapperBundle, sous `asset_mapper`, et seulement quand ce
  bundle est enregistré : une application avec `symfony/asset-mapper` installé mais AssetMapperBundle laissé de côté
  n'échoue plus à compiler son conteneur sur l'alias `framework.asset_mapper`.

## 0.1.0-alpha - 2026-11-11

### Ajouté

- Le service `Highlighter` : les langages de `phil/highlight`, les services qui implémentent `Language`, autoconfigurés
  avec l'étiquette `phil_highlight.language`, chacun à la place d'un langage du même nom, et les alias configurés.
- `PhilHighlightBundle` et la configuration `phil_highlight` : `aliases`, d'autres noms pour un langage, vérifiés comme
  le surligneur les vérifie ; et l'intégration `ujo`, qui peut être désactivée.
- `HighlighterPass` et `AliasedLanguage` : les langages étiquetés et les alias ajoutés une fois chaque bundle chargé, et
  le `HtmlRenderer` de `phil/ujo-bundle` décoré avec le surligneur, si bien que les blocs de code de chaque document UJO
  sont colorés sur le serveur.
- Le filtre Twig `highlight` : le code échappé et enveloppé dans des `span` `hl-` dans un langage, ou seulement échappé
  pour un langage que le surligneur ne connaît pas ou en l'absence de langage ; avec `lines`, ligne par ligne, numéroté,
  les plages surlignées et les annotations des commentaires lues.
- `assets/styles/highlight.css` : un thème des classes `hl-` et des blocs qui les contiennent, clair et sombre selon le
  système ou `data-theme`, clair sur papier, ses couleurs des propriétés personnalisées qui respectent le contraste WCAG
  AA, les lignes marquées signalées par une teinte, une barre et un signe, associé pour AssetMapper comme
  `phil-highlight/highlight.css`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
