<!-- phil-dev source-sha256=457c65311725b6c7fcacf4a47b9791580974ef9ca39b8b442a12dd0b6cd20bd3 -->
# phil/glossary-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/glossary-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/glossary-bundle)

**Expliquez votre jargon là où vos lecteurs le croisent : un glossaire par langue dont les termes mènent à leur
définition dans vos textes Symfony, et des graphies à corriger.**

phil/glossary-bundle est un bundle Symfony. Un site garde un glossaire par locale — ou plusieurs, comme `default` et
`rules` — et chaque article, leçon ou page lie les termes qu'il emploie à leur définition sur la page du glossaire.

- **Première occurrence seulement** : un terme est lié la première fois qu'il paraît dans un texte, jamais dans les
  titres, les liens, le code, le texte préformaté, les contrôles de formulaire, `<abbr>` ou `<dfn>`, ni dans un
  élément marqué `data-glossary="off"`. La graphie écrite dans le texte est gardée, sa casse et ses entités comprises.
- **Synonymes, pluriels et sigles** : chaque terme a son libellé et d'autres graphies qui mènent à lui ; un sigle porte
  son développement, rendu en `<abbr title="…">` dans le lien.
- **La graphie la plus longue l'emporte** : `ISBN-13` est lié en entier avant `ISBN`, quel que soit l'ordre de
  création des termes.
- **La casse quand elle compte** : un terme peut comparer sa casse, pour que `BAnQ` ou `NASA` soient liés et pas
  `banq` ; les accents comptent toujours.
- **Des graphies à corriger** : un terme liste les graphies à éviter (`BANQ` pour `BAnQ`) ; un brouillon reçoit des
  propositions avec leur position, jamais dans les citations, et celles acceptées sont appliquées.
- **Une page qui se passe de la souris** : un lien mène à l'ancre du terme sur la page du glossaire — une infobulle
  n'est jamais le seul chemin vers la définition. Le gabarit de page marque chaque terme d'un `<dfn>`, et
  `glossary_json_ld()` le décrit comme un `DefinedTermSet` de schema.org.
- **Une vérification** : `phil:glossary:audit` liste les graphies que deux termes se partagent, avant que les textes
  ne mènent au mauvais.
- **Borné et rapide** : les graphies sont indexées par leur premier mot, si bien qu'un glossaire de 2 000 termes lie un
  article de 6 Ko en moins d'une milliseconde ; textes, termes, graphies et liens ont tous des limites. Le glossaire
  compilé loge dans un pool de cache, et les services ne gardent rien d'une requête à l'autre.

## État

| Partie | État |
|---|---|
| Termes dans Doctrine, préfixe de leur table, stockage en mémoire | Implémenté et testé |
| Liaison dans le HTML, première occurrence, éléments ignorés, limites | Implémenté et testé, fuzzé |
| Graphies à corriger, propositions et leur application | Implémenté et testé, fuzzé |
| Gabarit de la page du glossaire, filtre et fonctions Twig, JSON-LD | Implémenté et testé |
| Pool de cache, oubli après un changement, remise à zéro du worker | Implémenté et testé |
| Commande de vérification | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la table, un premier terme. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Termes](doc/fr/terms.md) | Ce que tient un terme, ses graphies et ses limites, et comment écrire les termes. |
| [Liaison](doc/fr/linking.md) | Comment les textes sont lus et liés, et ce qui n'est jamais lu. |
| [Graphies à corriger](doc/fr/spelling.md) | Les propositions pour un brouillon, et l'application de celles acceptées. |
| [Twig et la page du glossaire](doc/fr/twig.md) | Le filtre, les fonctions, le gabarit de page et son JSON-LD. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les gabarits, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, la cible de fuzzing et le banc. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\GlossaryBundle\PhilGlossaryBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_glossary.yaml
phil_glossary:
    page:
        route: app_glossary
        locale_parameter: _locale
```

```php
use Phil\GlossaryBundle\Application\Terms;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;

$terms->define(GlossaryScope::of('default', 'en'), GlossaryEntry::create(
    slug: null,                                   // derived from the label: "isbn"
    label: 'ISBN',
    definition: 'The identifier of a book.',
    forms: ['ISBNs'],
    expansion: 'International Standard Book Number',
));
```

```twig
{{ article.body|glossary_link }}
```

## Prérequis

PHP 8.5 ou plus récent avec l'extension intl, et Symfony 8.2.2 ou plus récent ; Doctrine ORM 3.8 pour les termes
gardés ; Twig pour le filtre et la page.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
