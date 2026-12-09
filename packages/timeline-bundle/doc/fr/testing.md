<!-- phil-dev source-sha256=02066ebfa2c51cc4c50f4a37e2763c8e9cccf4f5990afd15acbeb3705d658074 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur et sans réseau : le magasin `doctrine` est testé
sur SQLite en mémoire, sa table pour MySQL par le SQL qu'elle génère, et les gabarits avec Twig sur le répertoire du
bundle. Les deux magasins passent le même contrat, `EntryStoreContract`. Dans le monodépôt, Infection tient le paquet à
100 % des mutants couverts.

## La cible de fuzz

`timeline-date` lit des dates que personne n'a écrites : chaque entrée donne une date ou `InvalidDate`, jamais une
autre exception ni un avertissement ; une date lue se réécrit au même texte, sa première minute ne vient pas après sa
dernière, et elle se dit en anglais et en français. Ses germes sont dans `tests/Fuzz/corpus/timeline-date`.

```sh
vendor/bin/phil-dev fuzz timeline-date
```
