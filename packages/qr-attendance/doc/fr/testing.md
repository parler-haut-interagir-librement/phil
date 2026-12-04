<!-- phil-dev source-sha256=c54e081abadc30cee6c8a2fee5798e394d81eb9d72203b5026f07d11971a3d31 -->
# Tests

## Les tests du paquet

Les tests sont des tests PHPUnit dans `tests/Unit`, lancés depuis la racine du monodépôt avec
`composer test`, ou seuls :

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

Ils tournent sans noyau, sans base de données et sans réseau, sur le registre en mémoire de phil/checkin et une horloge
figée. Ils vérifient les octets d'une charge de billet et le texte d'un code de salle contre leurs formes documentées,
le refus de chaque altération d'un code, les fenêtres d'un code de salle à la seconde près, et les lectures passées par
le poste de pointage. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

## Les cibles de fuzz

Deux cibles de fuzz tournent sous `composer fuzz` :

- `ticket` lit n'importe quels octets comme une charge de billet, qui ne lit rien ou un titre qui se réécrit en les
  mêmes octets, et comme un code de billet, que le résolveur ne lit jamais, puisque personne ne l'a signé ;
- `room-code` lit n'importe quel texte comme un code de salle, toujours invalide, et le code courant suivi de n'importe
  quel texte, invalide aussi.

Leurs graines sont dans `tests/Fuzz/corpus`.

## Le banc

`tests/Benchmark/QrAttendanceBench` signe un billet, en lit un contre une liste de révocation de 10 000 entrées, et
écrit et lit un code de salle :

```sh
composer bench -- packages/qr-attendance/tests/Benchmark
```

Sur un portable, un billet est signé en environ 25 microsecondes et lu en environ 60, et un code de salle est écrit ou
lu en environ 5.
