<!-- phil-dev source-sha256=a7cf56c9e08a4ab6c1fe8cda8bfbe866d877bed64350b200d7e88c8825ecca1b -->
<!-- phil-dev source-sha256=0 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : les définitions et
leur lecteur, les vérifications du registre et l'ordre des onglets, les changements d'un espace sur le dépôt en
mémoire avec leurs événements et leurs refus, la vue, et le codec. Dans le monodépôt, Infection maintient le paquet à
100 % des mutants couverts.

Deux cibles de fuzz se trouvent sous `tests/Fuzz`. `space-state` donne au codec des octets quelconques : il lit un état
dans ses bornes qui survit à une réécriture, ou le refuse avec `InvalidSpaceState`, jamais autre chose.
`module-definition` donne au registre un JSON quelconque : il lit des modules dont chaque onglet est ordonné une seule
fois et respecte ses « avant » et ses « après », ou les refuse avec `InvalidModule` ou `InvalidModuleRegistry`. Le banc
d'essai `SpacesBench` mesure la page d'un espace de 64 modules actifs, un état décodé et un registre de 64 modules
construit.

## Tester du code qui lit des espaces

Construisez `Spaces` sur un `InMemorySpaceStore` avec les définitions des modules à tester, activez ce dont le test a
besoin, puis lisez la vue :

```php
$spaces = new Spaces(new ModuleRegistry([$membersModule, $forumModule]), new InMemorySpaceStore());
$club = new SpaceRef('group', 'club-1');
$spaces->enable($club, 'members');
$spaces->enable($club, 'forum');

self::assertTrue($spaces->view($club)->allows(['member'], 'forum.post'));
```

Un état peut aussi être enregistré directement dans le dépôt de données, avec
`new SpaceState($club, 1, ['forum' => new ModuleState(true)])`, pour tester comment une page lit un espace laissé par
une ancienne configuration.
