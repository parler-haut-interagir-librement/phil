<!-- phil-dev source-sha256=22396628469d8aa8420576b4363586ecf555f8f05cfd902a3d419d5768883e47 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau. Elle vérifie chaque
réglage de la politique à ses limites et un pas au-delà, chaque identifiant et état de billet avec ses heures, chaque
refus et leur ordre, les appels par places avec et sans places comblées, les groupes d'embarquement jusqu'au dernier,
les appels hors tour, chaque transition permise et refusée, la fenêtre de retour à sa dernière seconde, les remises en
file jusqu'à la limite de la politique, les estimations sur le rythme configuré et mesuré aux bords de la fenêtre, les
rappels par position, par attente et par groupe, les horloges en retard, les reculs et leur limite, sous deux requêtes à
la fois et sur des files au hasard où personne ne doit gagner de place, les files reconstruites et chaque refus, les
chiffres par jour et leur CSV, les codes de billet tapés de toutes les façons, et chaque refus du codec, avec ses
limites de taille et de profondeur. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

## La cible de fuzzing

`tests/Fuzz/codec.php` donne au codec des files stockées que personne n'a écrites : chacune est décodée ou refusée par
`InvalidEncoding`, jamais autre chose ; une file qu'il donne s'encode deux fois au même JSON, ses billets en
attente sont estimés, rappelés, expirés et appelés sans lever d'exception, et un recul laisse une file qui se décode.
Dans le monodépôt, `composer fuzz` l'exécute à partir
des graines de `tests/Fuzz/corpus/virtual-queue-line`.

## Le banc d'essai

`tests/Benchmark/VirtualQueueBench.php` construit une file de 5 000 billets en groupes de 500, dont un cinquième servi,
et mesure une requête sur elle : le décodage, une estimation pour le dernier billet, les rappels dus, et un appel
enregistré. Dans le monodépôt, `composer bench` l'exécute.
