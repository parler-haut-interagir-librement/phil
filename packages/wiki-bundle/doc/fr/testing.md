<!-- phil-dev source-sha256=722765b184ab95b8fd77916226db3117922109cb7683d9c5e61d0d5ce9cf3a5a -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau ni réseau : les services sur le magasin en mémoire, le magasin
Doctrine sur SQLite en mémoire, et le conteneur bâti à partir de la configuration. Les deux magasins passent le même
contrat. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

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
