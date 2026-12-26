<!-- phil-dev source-sha256=8f78925066a8cf48d3e0dea892b1a4e376cd3afb394c282d2c71899cd4f1e64f -->
# phil/content-templates-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/content-templates-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/content-templates-bundle)

**Gabarits de contenu et réponses types pour Symfony : gardés dans Doctrine DBAL, choisis côte à côte avec l'aperçu
de chacun, remplis par la syntaxe fermée de la librairie.**

phil/content-templates-bundle met `phil/content-templates` dans une application Symfony : les gabarits et le gabarit par
défaut de chaque conteneur sont gardés dans deux tables de Doctrine DBAL, `TemplateLibrary` et `TemplateRenderer` sont
des services, et une page liste les gabarits proposés pour un usage dans un conteneur — les nouvelles pages d'un livre,
les réponses types d'une file du soutien — côte à côte avec l'aperçu de celui choisi, ses champs avec leur consigne et
ses questions guides. Qui peut y choisir relève du voteur de l'application ; employer le gabarit choisi relève de la
page de l'application, vers laquelle le bundle renvoie.

Quand `phil/helpdesk-bundle` ou `phil/moderation-bundle` est enregistré, un adaptateur tire ses réponses des gabarits :
les réponses types d'une file du soutien, l'explication de la décision d'une personne modératrice. La librairie seule
convient à une application sans Symfony. Modifier les gabarits dans une page ne fait pas partie de cette version.

## État

| Partie | État |
|---|---|
| `PhilContentTemplatesBundle` et sa configuration `phil_content_templates` | Implémenté et testé |
| `TemplateLibrary` et `TemplateRenderer` comme services, sur l'horloge de l'application | Implémenté et testé |
| Le magasin dans Doctrine DBAL, ses deux tables ajoutées au schéma de leur connexion ; un magasin en mémoire pour les tests | Implémenté et testé |
| La page qui choisit un gabarit, côte à côte avec son aperçu, derrière `PHIL_CONTENT_TEMPLATES_CHOOSE` du voteur | Implémenté et testé |
| Les réponses types de `phil/helpdesk-bundle` et les explications de `phil/moderation-bundle`, quand ces bundles sont enregistrés | Implémenté et testé |
| Un éditeur de gabarits | Pas écrit |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation, les tables et les routes. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Choisir un gabarit](doc/fr/pages.md) | La page qui choisit un gabarit, son accès, son aperçu, et le lien vers la page de l'application. |
| [Réponses du soutien et de la modération](doc/fr/replies.md) | Les adaptateurs de `phil/helpdesk-bundle` et de `phil/moderation-bundle`, leurs conteneurs et leurs variables. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les gabarits Twig à remplacer, et quand ils sont stables. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester du code qui emploie les gabarits. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\ContentTemplatesBundle\PhilContentTemplatesBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_content_templates.yaml
phil_content_templates:
    chooser:
        enabled: true
        use_route: app_page_new
```

```yaml
# config/routes/phil_content_templates.yaml
phil_content_templates:
    resource: '@PhilContentTemplatesBundle/config/routes.php'
    prefix: /templates
```

```php
// TemplateStoreInterface, the store in Doctrine DBAL, and TemplateLibrary, both services
$store->save(Template::of('chapter', 'Chapter', Purpose::Content, "# {{ title }}\n", [Field::text('title', 'Title')], Scope::container('book', '42')));
$library->offered(Purpose::Content, Scope::container('book', '42'));  // [chapter, then the global templates]
```

La page `/templates/content/book/42` les liste alors côte à côte.

## Prérequis

PHP 8.5 ou plus récent, Symfony 8.2 ou plus récent et Doctrine DBAL 4.6 ; la page demande Twig et le composant de
sécurité, et l'écouteur de schéma Doctrine ORM. Les réponses demandent `phil/helpdesk-bundle` 0.4.1 ou
`phil/moderation-bundle` 0.5.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
