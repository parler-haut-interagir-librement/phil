<!-- phil-dev source-sha256=3a866bedf9cfbd52447ae81f31e43aed831f2160d3ad44312efb8c0b3399d86d -->
# Installation

```sh
composer require phil/braille-export
```

Le paquet exige PHP 8.5 ou une version plus récente avec `mbstring`, et `phil/ujo` 0.3 ou 0.4, avec lequel il
lit les documents UJO. Les lettres accentuées sont composées avec le `Normalizer` de PHP, celui d'`ext-intl` ou celui de
`symfony/polyfill-intl-normalizer` quand l'extension manque. Il ne démarre aucun programme et n'a besoin d'aucun service.

## Choisir un traducteur

| L'édition | Le traducteur |
|---|---|
| Français ou anglais intégral | `UncontractedTranslator`, dans le paquet |
| Braille abrégé, ou une autre langue | Un traducteur à tables complètes : `LiblouisTranslator` de `phil/braille-export-liblouis` |
| Braille abrégé quand la machine a les tables, intégral sinon | `new ChainTranslator($liblouis, new UncontractedTranslator())` |

Voir [Traduction](translation.md).

## Brancher les services

Le paquet n'a pas de bundle : ses classes sont des valeurs et des services sans état, construits chacun avec `new`.
Dans une application Symfony, `config/services.yaml` peut les nommer :

```yaml
services:
    Phil\BrailleExport\Contract\Translator: { class: Phil\BrailleExport\Translation\UncontractedTranslator }
    Phil\BrailleExport\Layout\PageFormat: ~
    Phil\BrailleExport\BrailleExporter: { autowire: true }
    Phil\BrailleExport\Output\BrfWriter: ~
    Phil\BrailleExport\Output\PefWriter: ~
    Phil\BrailleExport\Output\UnicodeWriter: ~
```

Aucun d'eux ne garde quoi que ce soit d'un document au suivant : ils servent un *worker* qui vit au fil des requêtes
comme ils servent une seule requête.
