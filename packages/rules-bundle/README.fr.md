<!-- phil-dev source-sha256=661a2d0205148c1d5638001dab9273661518feae8c43dbbf0379c44eb6c55889 -->
# phil/rules-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/rules-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/rules-bundle)

**Intégration Symfony des règles : règles nommées et conservées, dont les conditions sont des services étiquetés.**

phil/rules-bundle apporte les règles de `phil/rules` dans une application Symfony. Une règle est conservée une seule
fois sous un nom stable — `course:intro/prerequisites`, `members-only`, `free-shipping` — et chaque partie de
l'application la demande par ce nom : un voter, un catalogue de prix, une liste de leçons. La bibliothèque seule
convient à une application sans Symfony.

- **Portées** : chaque portée accepte ses propres types de conditions, de sorte qu'une règle de prix ne peut pas
  nommer une condition d'accès. Les comparaisons génériques de phil/rules servent toutes les portées ; un paquet ou
  l'application ajoute ses types avec `#[AsConditionType]` ou une étiquette.
- **Conservées par nom, modifiées sans risque** : les règles sont vérifiées par rapport à leur portée avant d'être
  conservées dans Doctrine, sous leur forme JSON canonique avec une empreinte. Chaque changement se fait sur la
  révision que son éditeur a lue ; un changement fait sur une révision plus ancienne est refusé plutôt que d'écraser
  celui d'une autre personne.
- **Rapide dans un worker** : une règle est lue et compilée une fois par requête, gardée pour le reste de celle-ci,
  puis oubliée entre deux requêtes, de sorte qu'une révision conservée ailleurs est lue à la requête suivante.
- **Dans la sécurité de Symfony** : `is_granted('rule:<name>', subject)` évalue la règle avec les faits que les
  fournisseurs de l'application donnent sur le sujet et sur la personne connectée. Une règle absente, brisée ou en
  échec refuse.
- **Vérifiées en ligne de commande** : `phil:rules:lint` vérifie des fichiers de règles par rapport à une portée,
  `phil:rules:list` trouve les règles conservées qu'une portée n'accepte plus, et `phil:rules:types` décrit les types
  pour un éditeur de règles.

## État

| Partie | État |
|---|---|
| `PhilRulesBundle` et sa configuration `phil_rules` | Implémenté et testé |
| Les portées et leurs types de conditions, `#[AsConditionType]` | Implémenté et testé |
| Les règles nommées conservées avec Doctrine, les révisions, les événements | Implémenté et testé |
| Les fournisseurs de faits et le voter `rule:<name>` | Implémenté et testé |
| Les commandes `phil:rules:lint`, `phil:rules:list`, `phil:rules:types` | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, la table, une première règle. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Règles nommées](doc/fr/named-rules.md) | Les portées, les types de conditions, la conservation et la révision, les faits, le voter, les commandes. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les étiquettes à compléter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle et son banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\RulesBundle\PhilRulesBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_rules.yaml
phil_rules:
    scopes: [course.access]
```

```php
$rules->define('course:intro/prerequisites', 'course.access', '{"version": 1, "condition": {"all": [
    {"type": "lesson.completed", "operands": {"lesson": "welcome"}},
    {"type": "fact.equals", "operands": {"fact": "role", "value": "student"}}
]}}');
```

```twig
{% if is_granted('rule:course:intro/prerequisites', course) %}
```

## Prérequis

PHP 8.5 ou une version plus récente avec l'extension `mbstring`, Symfony 8.2.2 ou une version plus récente, et
Doctrine ORM 3 pour les règles conservées.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
