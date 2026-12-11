<!-- phil-dev source-sha256=b7f8842679148c2ec20fc0ee10a69cf386901018c9fcf12fc6429726594693c2 -->
# Points d'extension

Le paquet est un seul adaptateur : `LoupeIndex`, le `Phil\SearchBundle\Application\SearchIndex` de
`phil/search-bundle` sur Loupe. Il ne déclare aucun port à lui ; ce qu'une application choisit passe par le bundle et
par le constructeur.

| Point | Comment |
|---|---|
| Le choisir | `adapter: loupe` dans la configuration de `phil/search-bundle` |
| Où vivent les index | `loupe.directory`, un répertoire par index ; sans lui, ils restent en mémoire, pour les tests |
| Où le verrou est pris | La `LockFactory` donnée à `LoupeIndex`, `loupe.lock.factory` dans le bundle : un magasin partagé par tous les processus qui écrivent dans le répertoire ; sans elle, un fichier flock dans le répertoire de chaque index |
| Combien de temps vit un verrou | Le cinquième argument de `LoupeIndex`, `loupe.lock.ttl` dans le bundle : les secondes que vit au plus un verrou dans un magasin dont les verrous expirent, `LoupeIndex::LOCK_TTL` par défaut |
| Où un répertoire laissé en place est signalé | Le `LoggerInterface` PSR-3 donné à `LoupeIndex` : un avertissement avec le chemin d'un ancien répertoire qui ne peut être supprimé ; sans lui, nulle part |
| Comment Loupe est construit | La `LoupeFactoryInterface` donnée à `LoupeIndex` : la fabrique propre à l'application, pour configurer Loupe autrement |
| Ce qui est cherché et filtré | Les documents que donnent les `DocumentProvider` du bundle : les champs texte sont cherchés, dans l'ordre où un fournisseur les donne, et les filtres sont gardés comme listes de texte — voyez [Comment il indexe](indexing.md) |

Une application qui veut un autre moteur écrit son propre `SearchIndex` pour `phil/search-bundle` plutôt que
d'étendre celui-ci : `LoupeIndex` est final.
