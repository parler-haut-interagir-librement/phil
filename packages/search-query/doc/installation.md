# Installation

```sh
composer require phil/search-query
```

The package needs PHP 8.5 or later, with the `mbstring` extension. It brings
`symfony/polyfill-intl-normalizer`; the `intl` extension, when it is there, does the same work faster.

## Translations

`Problem::message()` is in English. The messages in English and in French are in `translations/`, in ICU
MessageFormat, under the domain `phil_search_query`. In a Symfony application, with `symfony/translation` and the
`intl` extension, add the directory:

```yaml
# config/packages/translation.yaml
framework:
    translator:
        paths:
            - '%kernel.project_dir%/vendor/phil/search-query/translations'
```

The key of a message is the value of its kind:

```twig
{{ problem.kind.value|trans(problem.parameters, 'phil_search_query') }}
```
