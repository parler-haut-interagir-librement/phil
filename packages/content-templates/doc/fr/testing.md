<!-- phil-dev source-sha256=e96075a1cb9fc48c203e6ffddd5278372ad39649843eabbce300544b340aa8ce -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau, sur le magasin en
mémoire. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

Trois cibles de fuzz, lancées par `phil-dev fuzz`, lisent n'importe quels octets : `template-body` en construit un
gabarit et le remplit, en vérifiant qu'une valeur ne sort jamais sans échappement et que le texte reste dans sa borne ;
`ujo-body` fait de même avec un gabarit UJO, en vérifiant aussi que le document rempli est du JSON dont chaque bloc
porte un nom unique ; `markdown-sections` prévisualise et remplace une section, en vérifiant que le titre et le nouveau
contenu sont gardés.

## Tester du code qui emploie des gabarits

Construisez la bibliothèque sur `InMemoryTemplateStore` et un moteur de rendu sur la `MockClock` de Symfony, pour que
`{{ today }}` soit fixe :

```php
$library = new TemplateLibrary(
    new InMemoryTemplateStore(Template::of('thanks', 'Thanks', Purpose::SupportReply, 'Thank you, {{ author.name }}.')),
    new TemplateRenderer(new MockClock('2026-12-04 10:00:00')),
);

self::assertSame('Thank you, Ana.', $library->use('thanks', Purpose::SupportReply, null, [], Context::of(['author.name' => 'Ana']))->text);
```
