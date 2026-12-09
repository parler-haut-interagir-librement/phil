<!-- phil-dev source-sha256=b319ad0f56bc4b16aad7f3b29db9ed50e268bbb0665f7972374f9c534864d562 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau et sans base de données :

- le lecteur sur des fils écrits à la main d'après les spécifications, sous `tests/Fixtures` et en ligne : RSS 2.0,
  RSS 1.0, RSS 0.90 et Atom, `xml:base`, constructions de texte de chaque type, dates de chaque forme, chaque refus et
  chaque borne ;
- le HTML des entrées par le vrai purificateur de `phil/markup` : adresses rendues absolues, les trois politiques
  d'images, ce qui s'exécute retiré ;
- le lecteur de fils et le localisateur par le `MockHttpClient` de Symfony, les hôtes fixés à des adresses publiques :
  `200`, `304`, `404`, `429` et `503` avec `Retry-After`, une réponse trop grosse, une redirection, un réseau privé, un
  hôte qui ne répond pas ; les tests des clients que construit `create()` résolvent `example.org`, comme le fait
  `NoPrivateNetworkHttpClient`, et ont besoin d'un serveur de noms ;
- les entrées nouvelles, modifiées et sautées, les règles, les échecs, la politique de rafraîchissement et les
  livraisons WebSub par `FeedImporter`, avec le magasin en mémoire et le lecteur de fils à réponses en file de
  `tests/Double`, que les tests d'une application peuvent copier.

Dans le monodépôt, Infection maintient le paquet à 100 % des mutants couverts.

## Fuzz

La cible de fuzz `feed-import-reader`, `tests/Fuzz/feed-import-reader.php`, lit des textes que personne n'a écrits :
quel que soit le texte, le lecteur donne des entrées dans la borne, chacune avec une clé de 255 octets au plus, un HTML
dans sa borne et un lien qui est une adresse web, ou lance `UnreadableFeed` ; jamais une autre exception, jamais un
avertissement. Dans le monodépôt :

```sh
composer fuzz -- feed-import-reader
```

Ses graines sont dans `tests/Fuzz/corpus/feed-import-reader` : un fil RSS 2.0, un RSS 1.0 et un Atom.

## Banc d'essai

`tests/Benchmark/FeedImportBench.php` lit un fil de 200 entrées, chacune avec un paragraphe de liens et une image, comme
le fait chaque rafraîchissement planifié, puis purifie le HTML de chaque entrée, comme le fait la première lecture d'un
fil : le temps doit rester proportionnel à la taille du fil.
