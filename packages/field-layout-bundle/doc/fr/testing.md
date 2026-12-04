<!-- phil-dev source-sha256=855ba9f6c43adbc238d07dd425bbeb66f84e2485b5ebe5b6f655e177499e8b65 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau : le type de formulaire sur sa propre fabrique de
formulaires, les sources sur des fichiers temporaires, le contexte sur des fournisseurs factices. La suite
fonctionnelle, sous `tests/Functional`, démarre un noyau avec FrameworkBundle, TwigBundle et le validateur, rend le
formulaire et le soumet. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

Le contrôleur de verrouillage s'exécute sous l'exécuteur de tests de Node.js, Stimulus résolu vers un substitut :

```sh
node --import ./tests/js/register.mjs --test 'tests/js/**/*.test.mjs'
```

## Bancs

`tests/Benchmark/FieldLayoutTypeBench.php` mesure les chemins d'une page d'édition sur une mise en page de cent
placements en cinq onglets, un tiers montré sous condition et un tiers verrouillé sous condition : la mise en page lue
depuis son texte YAML, relue depuis le cache d'un worker, son formulaire construit et rendu en vue, et son formulaire
construit et soumis.

## Fuzz

La cible de fuzz `layout-file` lit n'importe quel texte en YAML et en JSON : chacun est lu comme une mise en page, ou
refusé comme `UnreadableLayout` ou par la librairie, jamais par une autre erreur.

```sh
composer fuzz -- layout-file --budget=60
```
