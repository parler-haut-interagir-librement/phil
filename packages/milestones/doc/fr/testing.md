<!-- phil-dev source-sha256=f8cc0cb794c0c4a280392ef21db8d967d8a85d09b33d552cd29a3e04d08f174d -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Elle vérifie chaque
borne à sa limite et un pas au-delà, les identifiants acceptés et refusés, les seuils et les pourcentages près d'un
seuil énorme, le jour d'un but autour de son début, à minuit, d'un fuseau horaire à l'autre et lors des changements de
décalage, l'ordre des jalons, l'avancement à un seuil et sous un seuil, les événements donnés une seule fois, un
compteur qui baisse, les déblocages par administration, la fermeture, la progression d'un but à chaque étape, les jalons
cachés et la durée des récompenses, les déblocages conservés relus et chaque sorte de texte endommagé refusée, et les
seuils de production autour de leur échéance. Dans le monodépôt, Infection maintient le paquet à 100 % des mutants
couverts.

## La cible de fuzz

`tests/Fuzz/unlocks.php` donne à `Unlocks::fromString()` des textes conservés que personne n'a écrits : chacun donne des
déblocages dans la limite ou l'exception propre à la bibliothèque, leur texte conservé se relit en les mêmes déblocages,
et un but construit à partir de leurs identifiants est complet. Dans le monodépôt, `composer fuzz` l'exécute à partir
des germes de `tests/Fuzz/corpus/milestones-unlocks`.

## Le banc d'essai

`tests/Benchmark/MilestonesBench.php` construit un but de 200 jalons et mesure ses déblocages conservés relus, le
compteur avancé et les déblocages conservés de nouveau, et la progression que montre la page d'un but. Dans le
monodépôt, `composer bench` l'exécute.
