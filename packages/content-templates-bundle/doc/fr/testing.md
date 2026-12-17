<!-- phil-dev source-sha256=d513b453609db83269028628c48b50f3376f701adff71e6d6993c6fab1fbed15 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau : le magasin sur SQLite en mémoire, la page sur de
vrais Twig, routage et traduction. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

## Tester du code qui emploie les gabarits

Mettez le magasin en mémoire et enregistrez les gabarits dont le test a besoin par `TemplateStoreInterface` :

```yaml
# config/packages/test/phil_content_templates.yaml
phil_content_templates:
    store: memory
```

```php
$store = static::getContainer()->get(TemplateStoreInterface::class);
$store->save(Template::of('thanks', 'Thanks', Purpose::SupportReply, 'Thank you.'));
```

Avec la `MockClock` de Symfony comme service `clock`, `{{ today }}` est fixe.
