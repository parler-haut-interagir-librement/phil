<!-- phil-dev source-sha256=e655943e400d375fa3359a41d428782bf04219745e1267bf400c8729ccb54ba0 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau : la configuration et
le câblage, les schémas et leurs sources, les fichiers JSON dans un répertoire temporaire, l'audience du personnel, les
valeurs relues après qu'une définition a changé, le type de formulaire sur une fabrique de formulaires à lui, les
fonctions Twig et la commande lint.

La suite fonctionnelle, sous `tests/Functional`, exécute le bundle dans une application de FrameworkBundle et de
TwigBundle en français, avec le schéma `course` dans des fichiers JSON : le formulaire rendu avec son thème, les
sections en fieldsets, le gabarit des valeurs, les violations formulées en français, les schémas oubliés par la
réinitialisation du noyau, et la commande lint.

Le banc d'essai, `tests/Benchmark/ShownValuesBench.php`, relit les valeurs qu'un membre voit de cent champs — un
cinquième internes, vingt formules —, comme le fait la page d'un enregistrement, et la même chose après que la définition
a refusé une valeur :

```sh
composer bench
```

Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.
