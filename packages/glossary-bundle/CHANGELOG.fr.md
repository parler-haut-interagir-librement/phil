<!-- phil-dev source-sha256=d721a26e624ec40ff95624f292a160057d865f987411a7834001ac80e370dace -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/glossary-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.4-alpha.

### Modifié

- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Corrigé

- Un terme accentué n'était pas trouvé dans un texte qui écrit l'accent comme un caractère à part (forme Unicode NFD), ce
  qui arrive souvent dans un texte copié d'un PDF : il n'était ni lié ni, pour une graphie à corriger, signalé. Il l'est
  maintenant, et le texte reste tel qu'écrit. Un glossaire compilé avant la mise à jour reste une heure au plus dans la
  réserve de cache.

## 0.1.3-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.1.2-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.1-alpha - 2026-12-16

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Exige `symfony/routing` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16 corrigent les avis sur les
  versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` et `CVE-2026-149621`.

## 0.1.0-alpha - 2026-12-02

### Ajouté

- `PhilGlossaryBundle` et sa configuration `phil_glossary` : le stockage (Doctrine ou mémoire), le gestionnaire
  d'entités, le préfixe de table, la source, le glossaire et la locale par défaut, la route de la page du glossaire,
  les adresses, les limites et les éléments ignorés de la liaison et de la vérification des graphies, et le pool de
  cache.
- `GlossaryScope`, `GlossaryEntry`, `TermSlug` et `Spelling` : des glossaires par clé et par locale ; des termes avec
  un slug donné ou tiré du libellé, une définition, jusqu'à 50 autres graphies et 50 graphies à corriger, un
  développement, une casse qui compte ou non, et une liaison automatique ou non ; chaque règle vérifiée, sinon
  `InvalidTerm`.
- L'entité `Term` dans `phil_glossary_term`, un slug par glossaire et par locale ; `DoctrineTermRepository`,
  `InMemoryTermRepository` et `TablePrefixListener`.
- `Terms` : définit, révise — slug compris — et retire des termes, jusqu'à 10 000 par portée ; `ForgetChangedTerms`
  entend les termes que Doctrine écrit.
- `Glossary` : les entrées dans l'ordre alphabétique de la locale, l'adresse d'un terme, la liaison, les marques, les
  propositions de graphie et les conflits ; une portée compilée une fois, gardée dans le pool de cache et pour la
  requête, remise à zéro par le noyau.
- `TermMatcher` : des graphies en mots entiers indexées par leur premier mot, la plus longue d'abord, l'ordre de
  création ne changeant rien ; la casse seulement si le terme la demande ; espaces, espaces insécables, apostrophes,
  traits d'union et entités du texte HTML.
- `HtmlText` et `GlossaryLinker` : la première graphie de chaque terme liée à son ancre sur la page du glossaire,
  jamais dans les titres, les liens, le code, les contrôles de formulaire, `abbr`, `dfn`, les éléments de texte brut ou
  `data-glossary="off"` ; le texte gardé tel qu'écrit ; des exceptions de l'appelant ; des limites de liens et de
  longueur ; la lecture arrêtée à une balise cassée.
- `LinkTarget` : des chemins, des fragments et des adresses `http` ou `https` lues par `phil/url`, rien d'autre.
- `SpellingCheck` et `SpellingSuggestion` : les graphies à corriger proposées avec leur position, jamais dans les
  citations, et celles acceptées appliquées depuis la fin, les périmées ou chevauchantes laissées de côté.
- `GlossaryAudit`, `Conflict`, `ConflictKind` et la commande `phil:glossary:audit`.
- `DefinedTermSet` : le JSON-LD schema.org d'un glossaire, sûr dans un élément script.
- Le filtre Twig `glossary_link`, qui échappe un texte non marqué sûr, les fonctions `glossary_term()`,
  `glossary_entries()`, `glossary_url()`, `glossary_page()` et `glossary_json_ld()`, et le gabarit
  `@PhilGlossary/glossary.html.twig`.
- `RouteTermUrls` et `NoTermUrls`.
- La cible de fuzzing `html-linking` et le banc `GlossaryBundleBench`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
