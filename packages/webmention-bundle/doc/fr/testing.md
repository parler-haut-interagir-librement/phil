<!-- phil-dev source-sha256=c49e479a25e0b5cfc104664f48ef91093bc5e28848ef023f86d2b0ed352c078f -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans serveur de base de données et sans réseau : le magasin
Doctrine est testé sur SQLite en mémoire, et les autres sites sont répondus par le `MockHttpClient` de Symfony, leurs
noms d'hôte fixés à des adresses publiques pour qu'aucun test ne résolve un nom. La suite fonctionnelle, sous
`tests/Functional`, démarre une petite application — FrameworkBundle, DoctrineBundle sur SQLite et le bundle — et
reçoit, vérifie, modère et envoie des mentions. Dans le monodépôt, Infection tient le paquet à 100 % des mutants
couverts.

## Cibles de fuzz

| Cible | Ce qu'elle vérifie |
|---|---|
| `webmention-link-header` | La lecture d'un en-tête `Link` n'échoue jamais, et ne donne que des cibles écrites entre chevrons |
| `webmention-source-page` | La lecture d'une page source n'échoue jamais, et garde un extrait de 500 caractères et un nom de 100 au plus, en UTF-8 valide sans caractère de contrôle |

Les graines sont dans `tests/Fuzz/corpus/<target>`. Pour `webmention-source-page`, la première ligne d'une entrée
choisit le type de média — `h` pour HTML, `x` pour XHTML, `t` pour le texte brut, tout autre chose pour un autre type —
et le reste est la page.

```sh
composer fuzz -- webmention-link-header
composer fuzz -- webmention-source-page
```

## Tester du code qui emploie le bundle

Réglez `store: memory` : les mentions restent en mémoire jusqu'à la fin du processus, et la remise à zéro du noyau entre
les requêtes les vide. Remplacez le service `phil_webmention.http_client` par un `SafeHttpClient` sur un
`MockHttpClient` pour répondre à la place des autres sites.
