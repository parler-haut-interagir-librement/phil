<!-- phil-dev source-sha256=9636d65110589538244eebf1bf7b33a7ed105cdb3a36e81b884802af41ba0819 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau, le magasin DBAL sur SQLite en mémoire : la lecture
d'un collage — séparateurs, quantités, lignes vides, limites —, l'aperçu et ses statuts, l'application en « porter à »
et en « ajouter », le choix d'un code ambigu, un catalogue qui change entre l'aperçu et l'application, la lecture d'un
code, l'achat de nouveau d'une commande passée, le chargement d'une liste, chaque opération de `ShoppingLists` et ses
limites, la copie entre listes, la recherche du catalogue par SKU, GTIN et ISBN, la configuration et les services du
bundle, l'écouteur de schéma, et les deux magasins face aux mêmes tests de contrat. Dans le monodépôt, Infection tient
le paquet à 100 % des mutants couverts.

La cible de fuzz `quick-order-paste`, sous `tests/Fuzz`, prend n'importe quels octets comme collage : il est lu ou
refusé en entier par l'exception du paquet, chaque ligne lue garde son numéro, dans l'ordre, et contient un code et une
quantité valides ou dit pourquoi non, et l'appliquer deux fois en « porter à » laisse le panier comme la première
application l'a laissé. Le banc `QuickOrderBench` fait l'aperçu et l'application d'un collage de 500 lignes.

## Tester du code qui commande rapidement

Mettez `store: memory` dans l'environnement de test, ou construisez les services sur des magasins en mémoire et une
recherche de codes propre au test :

```php
$codes = new class implements CodeLookup {
    public function candidatesFor(string $code, Order $cart): array
    {
        return [SellableReference::of('product', $code)];
    }
};
$quickOrder = new QuickOrder($codes, $orderModifier, [$catalogue]);
$lists = new ShoppingLists(new InMemoryShoppingLists(), [$catalogue]);

$applied = $quickOrder->apply($cart, "DICE;5", PasteMode::SetTo, $now);

self::assertSame(LineOutcome::Added, $applied[0]->outcome);
```
