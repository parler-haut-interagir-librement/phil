<!-- phil-dev source-sha256=9fa0668df0eafedc50914a70d99b02d8d1e56cb1cdd1d526c2fffab3495a9479 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau : les services sur le magasin en mémoire, le magasin
Doctrine sur SQLite en mémoire, et le conteneur bâti à partir de la configuration. Les deux magasins passent le même
contrat. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

`tests/Integration/` enregistre une page depuis deux connexions à MySQL et à PostgreSQL, nommées par
`PHIL_TEST_MYSQL_URL` et `PHIL_TEST_POSTGRESQL_URL` ; sans elles, il est sauté.

## La cible de fuzzing

`tests/Fuzz/wiki-links.php` donne n'importe quel texte au lecteur des liens `[[ ]]`, aux passages de HTML en ligne et
au chercheur de titres : aucun ne lève d'exception sauf sur un texte plus long que le plus long contenu, chaque lien et
chaque titre trouvés sont là où ils le disent, et pas plus de liens ne sont lus que la borne.

```sh
composer fuzz -- wiki-links
```

## Le banc d'essai

`tests/Benchmark/WikiBundleBench.php` mesure les liens d'une page de 200 paragraphes, lus à chaque enregistrement ; son
HTML rendu dont 200 liens deviennent des ancres ; et son texte comparé à 2 000 titres.

```sh
composer bench -- --group=wiki-bundle
```
