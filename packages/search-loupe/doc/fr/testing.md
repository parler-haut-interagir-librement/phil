<!-- phil-dev source-sha256=d9756dcd0ccc655f660852f934c3e39d3c289f369268dfc6a306d5fa24fb0fed -->
# Tests

| Domaine | Ce qui est couvert |
|---|---|
| `LoupeIndex` | Chaque mot, chaque filtre, les listes, la liste de valeurs d'une requête, les facettes comptées sans leur propre filtre, la recherche dans le texte seulement, les pages, les nouveaux champs et la reconstruction, un nouveau champ sur 150 documents sur disque copiés une page à la fois dans un nouveau répertoire ou laissés tels quels quand la copie échoue, le fichier des champs relu seulement quand il a changé, une écriture qui attend le changement de répertoire d'un autre processus, les champs et les reconstructions d'un autre processus, les champs ou le répertoire gardés de travers, le verrou tenu pendant la bascule, un ancien répertoire qui ne peut être supprimé ou qui est un lien symbolique, un fichier des champs qui ne peut être écrit, un seul Loupe ouvert tant que rien ne change, le répertoire d'index créé ou signalé, la mémoire |

Les tests écrivent leurs index dans un répertoire temporaire à eux et le suppriment ; un avertissement PHP non réduit
au silence les fait échouer.

```sh
vendor/bin/phpunit packages/search-loupe/tests
```

## Bancs d'essai

Les sujets phpbench de `tests/Benchmark` mesurent les chemins critiques à plusieurs tailles. Depuis la racine du
monodépôt :

```sh
composer bench -- packages/search-loupe/tests/Benchmark
```
