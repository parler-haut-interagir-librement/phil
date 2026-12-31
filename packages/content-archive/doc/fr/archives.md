<!-- phil-dev source-sha256=6fdddeeec052a91057b97e669e77e4e65089f90b555677a325faa66ec1e9bae1 -->
# Archives

## Les fichiers

| Fichier | Contenu |
|---|---|
| `manifest.json` | Le format `phil-content-archive` et sa version, le site source, le moment de l'export, les racines, les éléments avec leur adresse, leurs références et leurs fichiers, et la taille et le SHA-256 de chaque autre fichier. |
| `index.md` | Les contenus sous leurs parents, chacun lié à son fichier Markdown. Pour une personne ; la bibliothèque ne le lit jamais. |
| `content/<type>/<titre>-<empreinte>.json` | Les champs d'un élément, son document UJO compris, exactement comme le site source les a donnés. |
| `content/<type>/<titre>-<empreinte>.md` | Le même contenu en [Markdown](markdown.md), pour un élément dont le corps est un document UJO. |
| `media/<nom>-<empreinte>.<extension>` | Un fichier média, une seule fois, quel que soit le nombre d'éléments qui le portent. |

L'empreinte vient du type et de l'identifiant de l'élément, ou des octets du fichier média. Sur un même
serveur, le même paquet donne la même archive ; ailleurs, le fuseau horaire et la version de zlib peuvent en changer les
octets, pas les fichiers.

`ArchiveWriter::write()` donne les octets et une liste de constats : les éléments que leur modèle refuse, écrits quand
même, et ce que chaque fichier Markdown simplifie.

## Modèles

Un `ContentModel` dit comment lire les éléments d'un type :

```php
use Phil\ContentArchive\ContentModel;
use Phil\ContentArchive\ContentModels;
use Phil\ContentArchive\FieldRule;
use Phil\ContentArchive\FieldType;

$models = new ContentModels(
    new ContentModel(
        'page',
        title: 'title',
        body: 'body',
        parent: 'parent',
        rules: [
            new FieldRule('title', required: true, maxLength: 200),
            new FieldRule('publishedAt', FieldType::DateTime),
            new FieldRule('status', choices: ['draft', 'published']),
            new FieldRule('tags', FieldType::TextList),
        ],
        bookkeeping: ['views', 'savedAt', 'savedBy'],
    ),
    new ContentModel('author', title: 'name', body: null),
);
```

- Le corps est un document UJO, en tableau ou en JSON. Donnez `null` à un type dont le texte n'est pas en UJO, sinon
  chacun de ses éléments est en erreur.
- Le parent est un champ qui contient la clé d'un élément, `page:41`, ou l'identifiant d'un élément du même type. Un
  élément qui est son propre ancêtre est en erreur.
- Un champ de service (`bookkeeping`) voyage avec l'élément, mais n'est jamais un changement éditorial.
- `closed: true` refuse un champ que le modèle ne nomme pas.

Un type sans modèle a son titre dans `title`, son document dans `body` s'il a ce champ, et n'importe quel autre champ.

| Type | Ce qu'il accepte |
|---|---|
| `Text`, `Integer`, `Number`, `Boolean` | Une valeur de ce type ; rien n'est converti. |
| `Date` | Un jour qui existe, `2026-12-23`. |
| `DateTime` | Un instant avec son décalage, `2026-12-23T09:30:00-05:00`. |
| `TextList` | Une liste de textes. |
| `Any` | N'importe quelle valeur. |

## Avant qu'une archive quitte le site

Une archive contient chaque champ donné par le site source, dans le JSON et dans l'en-tête du Markdown : une note
interne, l'adresse d'un relecteur. `unlistedFields()` donne ceux qu'aucun modèle ne nomme, avant toute écriture :

```php
use Phil\ContentArchive\ArchiveWriter;

$writer = new ArchiveWriter($models);

foreach ($writer->unlistedFields($package) as $issue) {
    // $issue->ref is the item, $issue->detail the name of the field; its value is never quoted.
}
```

Retirez un champ dans votre `SourceSiteInterface`, jamais en modifiant le Markdown : le JSON de l'archive le
contiendrait encore. Nommez dans le modèle, comme règle ou comme champ de service, un champ qui peut voyager. Un type
sans modèle ne nomme que son titre et son corps.

## Lire sans confiance

`ArchiveReader::read()` vérifie l'archive dans cet ordre, et lance `InvalidArchive` à la première faute :

1. les limites, d'après le répertoire du fichier ZIP, avant toute décompression, et les valeurs JSON avant de les
   décoder ;
2. le manifeste, son format et sa version ;
3. chaque fichier contre sa taille et son SHA-256 : aucun manquant, aucun ajouté, aucun modifié ;
4. les parties du paquet, comme `phil/content-transfer` les vérifie.

Un élément que son modèle refuse ne fait pas refuser l'archive : il donne un `Issue`, et l'import le laisse de côté. Les
fichiers qu'un système ajoute quand une personne compresse un dossier, comme `.DS_Store`, sont ignorés, et un dossier qui
entoure le tout est traversé.

| Limite | Par défaut |
|---|---|
| `archiveBytes`, le fichier ZIP | 256 Mio |
| `entries`, ses fichiers | 25 000 |
| `entryBytes`, un fichier décompressé | 64 Mio |
| `totalBytes`, tous les fichiers décompressés | 256 Mio |
| `jsonValues`, les valeurs JSON de toute l'archive, manifeste compris | 1 000 000 |

Une archive contient au plus 10 000 éléments, chacun nommé une seule fois. Plusieurs éléments peuvent partager un même
média.

L'archive entière reste en mémoire pendant l'écriture et la lecture : baissez les limites sur un petit serveur.
Le JSON prend environ 200 octets de mémoire par valeur, et jusqu'à 400 dans une archive forgée : augmentez `jsonValues`
avec `memory_limit`.

Les sommes trouvent un accident, pas un faussaire, qui réécrirait le manifeste. Ne laissez importer une archive qu'à des
membres de confiance, et vérifiez les octets de chaque fichier média avant de le servir : son type est la parole du site
source.
