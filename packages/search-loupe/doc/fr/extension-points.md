<!-- phil-dev source-sha256=87b50158cec9cb680d47362efa6861e07d99a66e3b4cb366fb1449bb9481e70d -->
# Points d'extension

Le paquet est un seul adaptateur : `LoupeIndex`, le `Phil\SearchBundle\Application\SearchIndex` de
`phil/search-bundle` sur Loupe. Il ne déclare aucun port à lui ; ce qu'une application choisit passe par le bundle et
par le constructeur.

| Point | Comment |
|---|---|
| Le choisir | `adapter: loupe` dans la configuration de `phil/search-bundle` |
| Où vivent les index | `loupe.directory`, un répertoire par index ; sans lui, ils restent en mémoire, pour les tests |
| Où le verrou est pris | La `LockFactory` donnée à `LoupeIndex` : un magasin partagé par tous les processus qui écrivent dans le répertoire ; sans elle, un fichier flock dans le répertoire de chaque index |
| Comment Loupe est construit | La `LoupeFactoryInterface` donnée à `LoupeIndex` : la fabrique propre à l'application, pour configurer Loupe autrement |
| Ce qui est cherché et filtré | Les documents que donnent les `DocumentProvider` du bundle : les champs texte sont cherchés, dans l'ordre où un fournisseur les donne, et les filtres sont gardés comme listes de texte — voyez [Comment il indexe](indexing.md) |

Une application qui veut un autre moteur écrit son propre `SearchIndex` pour `phil/search-bundle` plutôt que
d'étendre celui-ci : `LoupeIndex` est final.
