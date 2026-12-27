<!-- phil-dev source-sha256=91ddb9f6144fda8ebfb953b09c5a4e133ff7b55b0e3ec54f3b92521df27283e1 -->
# Installation

```sh
composer require phil/search-query
```

Le paquet exige PHP 8.5 ou une version plus récente, avec l'extension `mbstring`. Il apporte
`symfony/polyfill-intl-normalizer` ; l'extension `intl`, quand elle est là, fait le même travail plus vite.

## Traductions

`Problem::message()` est en anglais. Les messages en anglais et en français sont dans `translations/`, au format ICU
MessageFormat, sous le domaine `phil_search_query`. Dans une application Symfony, avec `symfony/translation` et
l'extension `intl`, ajoutez le dossier :

```yaml
# config/packages/translation.yaml
framework:
    translator:
        paths:
            - '%kernel.project_dir%/vendor/phil/search-query/translations'
```

La clé d'un message est la valeur de sa sorte :

```twig
{{ problem.kind.value|trans(problem.parameters, 'phil_search_query') }}
```
