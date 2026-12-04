<!-- phil-dev source-sha256=624010cc5b0692b042d851b966f4604d5ad379f03f00720b3ed09a82c83f6400 -->
# Tests

## Les tests du bundle

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : la configuration, le
service `Barcodes`, l'extension Twig avec le gabarit du bundle, et chaque contrainte avec le
`ConstraintValidatorTestCase` de Symfony. La suite fonctionnelle, sous `tests/Functional`, démarre une petite
application — FrameworkBundle avec le validateur et le traducteur en français, et Twig — qui dessine des codes et le
champ de lecture et valide un article avec chaque contrainte, en français. Dans le monodépôt, Infection maintient le
paquet à 100 % des mutants couverts.

## Le contrôleur Stimulus

Le contrôleur et ce qu'il fait d'un code sont testés avec l'exécuteur de tests de Node, Stimulus résolu en une doublure :

```sh
node --import ./tests/js/register.mjs --test 'tests/js/**/*.test.mjs'
```

Les tests donnent au contrôleur une page dont la fenêtre peut offrir l'API Barcode Detection et une caméra, un
détecteur qui répond ce que dit le test, et des minuteries que le test exécute une à une.

## La suite du navigateur

`tests/Browser` ouvre les codes et le champ de lecture dans un Chrome sans interface de 375 pixels de large, avec
symfony/panther et le chromedriver du système, depuis la racine du monodépôt :

```sh
vendor/bin/phpunit --configuration=phpunit.browser.dist.xml packages/barcode-bundle/tests/Browser
```

La page doit tenir sans défilement horizontal, et axe-core ne doit rien y trouver quand la suite du navigateur du kit
l'a installé (`npm ci` dans son `tests/Browser`). Un code tapé comme le lecteur de l'application le tape, préfixe et
substitut du séparateur de groupe compris, est lu par le contrôleur du paquet lui-même, sur le Stimulus de cette même
suite : hors du monodépôt, cette étape est sautée. Sans chromedriver qui pilote le Chrome installé, la suite est
sautée, avec la raison.
