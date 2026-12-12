<!-- phil-dev source-sha256=f0b979fd0926e765cf76c7fd0efb8543d9bfe9a26f0354707d1aa6d2c18dd441 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : le résolveur est
testé avec la `MockClock` de `symfony/clock`. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants
couverts.

La cible de fuzz `landing-pages-json`, dans `tests/Fuzz`, lit n'importe quels octets comme une page et vérifie qu'ils
sont refusés par `InvalidLandingPage` seule, ou lus en une page qui s'écrit comme elle se lit et se rend sans élément
`<script>`, sans attribut d'événement et sans adresse de script.

## Tester du code qui se sert d'une page

Gardez les pages dans un `InMemoryLandingPageStore`, donnez au résolveur une `MockClock` réglée avant, pendant et après
le calendrier, et comparez la `Resolution` et la `RenderedPage`.
