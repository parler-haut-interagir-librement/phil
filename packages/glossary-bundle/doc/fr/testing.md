<!-- phil-dev source-sha256=b7a76ced5ba2729456655378ebbf116b9f1af2ac68009dd4fb8cc108c17d8ca5 -->
# Tests

```sh
composer test -- packages/glossary-bundle/tests
```

| Suite | Ce qu'elle couvre |
|---|---|
| `tests/Unit/Domain` | Slugs, graphies, portées, entrées et l'entité. |
| `tests/Unit/Application` | La lecture du HTML, la recherche des graphies, la liaison, les graphies à corriger, la vérification, le JSON-LD, le service du glossaire et l'écriture des termes. |
| `tests/Unit/Infrastructure` | Les dépôts en mémoire et Doctrine sur SQLite, le préfixe de table, la source, les adresses et la commande de vérification. |
| `tests/Unit/Integration` | Le filtre et les fonctions Twig, l'échappement d'un texte non marqué sûr, le gabarit de page. |
| `tests/Functional` | Une petite application — FrameworkBundle, DoctrineBundle sur SQLite, TwigBundle — dont les pages lient des termes dans deux locales, et dont les écritures Doctrine atteignent aussitôt le glossaire. |

Les tests n'ont besoin d'aucun serveur.

## Fuzzing

La cible `html-linking` lit, lie et vérifie du HTML que personne n'a écrit : elle ne lève jamais, chaque suite de texte
est là où son décalage le dit, retirer les marques redonne le texte, et chaque proposition pointe vers le texte qu'elle
a trouvé. Ses graines sont dans `tests/Fuzz/corpus/html-linking`.

```sh
composer fuzz -- html-linking --budget=60
```

## Banc

`tests/Benchmark/GlossaryBundleBench.php` compile un glossaire de 2 000 termes, puis lie et vérifie un article
d'environ 6 Ko.

```sh
composer bench -- -- --group=glossary-bundle
```
