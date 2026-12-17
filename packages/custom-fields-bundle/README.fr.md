<!-- phil-dev source-sha256=5dbf7d89de7357403b7eaf19c1b1cd2b76d16cebe9ab5a813986730b8d847b60 -->
# phil/custom-fields-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/custom-fields-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/custom-fields-bundle)

**Donnez aux champs personnalisés un formulaire d'édition Symfony et un affichage Twig qui montrent chaque valeur
seulement aux personnes autorisées à la voir, avec des schémas tirés de fichiers JSON ou de votre stockage.**

phil/custom-fields-bundle intègre phil/custom-fields à Symfony. La bibliothèque décrit comme des données les champs
supplémentaires d'un type d'enregistrement — un cours, un apprenant, un produit —, vérifie les valeurs et décide qui
voit chacune ; le bundle lui donne un formulaire, des gabarits, un endroit où garder les définitions et les permissions
de Symfony Security. La bibliothèque seule convient à une application sans Symfony.

- **Des schémas par nom** : les champs que chaque enregistrement d'un type possède et ses trousses, lus dans des
  fichiers JSON versionnés nommés dans la configuration, ou dans les sources propres de l'application — une table de
  réglages, un import —, lus une seule fois par requête.
- **Un formulaire d'édition généré** : `CustomFieldsType` construit un champ par champ personnalisé que la personne peut
  modifier, du bon type Symfony, avec les bornes du navigateur, regroupés par section dans des fieldsets. Le validateur
  de la bibliothèque vérifie tout l'enregistrement, et ses violations s'affichent à côté de leurs champs, en anglais ou
  en français.
- **Rien de perdu, rien de divulgué** : les valeurs que le formulaire ne montre pas gardent leur valeur stockée, un
  secret n'est jamais réécrit dans la page et garde sa valeur quand on le laisse vide, et une formule n'est jamais
  modifiée.
- **Qui voit quoi** : les champs restreints demandent leur permission à Symfony Security, et l'audience du personnel —
  champs internes, secrets en écriture — n'est accordée qu'à qui détient la permission du personnel, `ROLE_ADMIN` par
  défaut, même quand une page la demande.
- **Les valeurs dans Twig** : `custom_field_values()` relit les valeurs stockées, formules calculées, et garde celles
  que la personne voit ; `@PhilCustomFields/values.html.twig` les montre en listes de description par section.
- **Vérifié avant un déploiement** : `phil:custom-fields:lint` lit chaque schéma et construit son ensemble de champs
  avec chacune de ses trousses.
- **Sûr en mode worker et rapide** : les schémas lus pour une requête sont oubliés par la réinitialisation du noyau ;
  une page de cent champs dont vingt formules lit ses valeurs en 0,22 ms environ.

## État

| Partie | État |
|---|---|
| `PhilCustomFieldsBundle` et sa configuration `phil_custom_fields` | Implémenté et testé |
| Les schémas tirés de fichiers JSON et des sources de l'application | Implémenté et testé |
| Le formulaire d'édition et son thème | Implémenté et testé |
| Les valeurs dans Twig | Implémenté et testé |
| Les permissions et l'audience du personnel | Implémenté et testé |
| La commande lint | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, un premier schéma. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Schémas](doc/fr/schemas.md) | Les fichiers JSON, les sources propres de l'application, les trousses par catégorie, la commande lint. |
| [Formulaires](doc/fr/forms.md) | Le formulaire d'édition, ses options, ce que donne une soumission, et son thème. |
| [Gabarits](doc/fr/templates.md) | L'ensemble de champs et les valeurs d'un enregistrement dans Twig. |
| [Visibilité](doc/fr/visibility.md) | Les audiences, la permission du personnel, les champs restreints et secrets. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les étiquettes à compléter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du bundle et son banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\CustomFieldsBundle\PhilCustomFieldsBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_custom_fields.yaml
phil_custom_fields:
    schemas:
        course:
            fields: '%kernel.project_dir%/config/custom_fields/course.json'
```

```php
use Phil\CustomFieldsBundle\Infrastructure\Form\CustomFieldsType;

$builder->add('fields', CustomFieldsType::class, ['schema' => 'course', 'categories' => [$course->category]]);
```

```twig
{{ include('@PhilCustomFields/values.html.twig', {
    values: custom_field_values(custom_field_set('course', [course.category]), course.fields),
}) }}
```

## Prérequis

PHP 8.5 ou une version plus récente, et Symfony 8.2.2 ou une version plus récente. Twig produit le rendu du thème du
formulaire et des valeurs ; la Console exécute la commande lint ; SecurityBundle décide des permissions.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
