<!-- phil-dev source-sha256=ae5f4f0cab6b3abc4139a9d86fd6786d90e156f5e21406f723ad597b8297e973 -->
# Installation

```sh
composer require phil/search-query
```

Le paquet exige PHP 8.5 ou une version plus récente, avec l'extension `mbstring`, et rien d'autre.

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
