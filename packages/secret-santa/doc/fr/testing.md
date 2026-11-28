<!-- phil-dev source-sha256=d81c5ac3219e2575fc5bfeca218220f243bb0daaa3b01f24decc9793cd54cbd5 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. L'aléa vient de
moteurs à germe, si bien que chaque test donne le même résultat à chaque exécution. Elle vérifie que chaque boucle
unique permise et chaque tirage complet permis de quatre personnes sortent, que l'ordre des participants ne change
rien, les tirages exacts d'un germe fixe, chaque étape d'une réparation et les donneurs qu'elle nomme, les bornes de
chaque valeur, et chaque refus du codec. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## La cible de fuzzing

`tests/Fuzz/codec.php` donne au codec des valeurs que personne n'a écrites : il doit donner un tirage ou des règles, ou
refuser avec `InvalidEncoding`, sans jamais lancer autre chose ni émettre d'avertissement. Un tirage qu'il donne est
encodé puis décodé de nouveau, puis rapiécé après un retrait et une arrivée tardive ; des règles qu'il donne tirent
leurs propres participants sous chaque politique. Dans le monodépôt, `composer fuzz` l'exécute à partir des germes de
`tests/Fuzz/corpus/codec`.

## Le banc d'essai

`tests/Benchmark/DrawerBench.php` mesure un tirage de mille participants en foyers de quatre, le maximum qu'un tirage
contient ; les mêmes mille avec la moitié d'entre eux dans un seul groupe, où chaque brassage échoue et où
l'appariement et la jonction des boucles font le travail ; un retrait rapiécé ; et un tirage stocké de mille personnes
décodé. Dans le monodépôt, `composer bench` l'exécute.
