<!-- phil-dev source-sha256=1dcea7664159945d860931676cc4a9422df2b874577adcdcb2322026a24311ff -->
# Importer des fiches

`ListingImporter` amène dans le répertoire des fiches venues d'ailleurs — une table par sorte, un autre site —, avec les
adresses, les personnes et les dates qu'elles avaient. L'application écrit la commande qui lit ses propres tables :

```php
use Phil\DirectoryBundle\Application\Import\ImportedListing;
use Phil\DirectoryBundle\Application\Import\ListingImporter;

function museums(Connection $connection): iterable
{
    foreach ($connection->iterateAssociative('SELECT * FROM museum ORDER BY id') as $row) {
        yield new ImportedListing(
            key: 'museum:'.$row['id'],
            genre: 'museum',
            contents: ['en' => ['excerptTitle' => $row['name'], 'slug' => $row['slug'], 'bodySource' => $row['text'], 'bodyFormat' => 'markdown']],
            author: $row['user_id'],
            createdAt: new DateTimeImmutable($row['created_at']),
            publishedAt: new DateTimeImmutable($row['updated_at']),
            closedOn: null === $row['closed_at'] ? null : new DateTimeImmutable($row['closed_at']),
        );
    }
}

$report = $importer->import(museums($connection));

foreach ($report->refused as $key => $reason) {
    $output->writeln($key.': '.$reason);
}
```

| Argument | Signification |
|---|---|
| `key` | Ce qui nomme la fiche là d'où elle vient : 1 à 255 caractères ASCII visibles, sans espace. Une clé est importée une fois. |
| `genre` | Un genre de la [configuration](configuration.md) |
| `contents` | Ce qu'elle dit, par langue : les données de `Directory::create()` ([Fiches](listings.md)), son `slug` compris |
| `author`, `editors` | Des identifiants d'utilisateur ; aucun auteur par défaut |
| `createdAt` | Quand elle a été rédigée ; maintenant par défaut |
| `publishedAt` | Quand elle a été publiée pour la dernière fois. `null`, la valeur par défaut, la laisse en brouillon |
| `indexing` | Qui la trouve ; par défaut, ce qu'a une nouvelle fiche du genre, `Unlisted` sauf si le genre a [`listed`](configuration.md#ce-quun-genre-ajoute) |
| `closed`, `closedOn` | Si elle est fermée ; une date le dit |

## Ce qu'il fait

- **Une adresse est gardée telle quelle.** Le *slug* n'est jamais réécrit : un *slug* invalide, ou déjà pris, est
  refusé. Une fiche publiée en a besoin d'un dans chacune de ses langues. Le chemin du genre est celui de la
  [configuration](configuration.md) : donnez-lui celui des anciennes pages.
- **Les dates sont gardées** : `Listing::createdAt()`, et la date de publication dans l'historique et dans
  `PublishedContent::publishedAt()`. Une date à venir est refusée.
- **Rien n'est annoncé.** `PagePublished` de content-bundle n'est pas émis : aucun flux, aucun abonné, aucun moteur de
  recherche n'apprend l'existence de fiches vieilles de plusieurs années. Ce qui se construit à partir de cet événement
  — un index de recherche, des contenus liés — se reconstruit ensuite avec sa propre commande.
- **Il vérifie ce que vérifie un formulaire** : les champs, les catégories, les heures et les relations. Importez d'abord
  les fiches que des relations nomment ; `created` donne leurs références. Qui agit n'est pas vérifié : le code qui
  importe décide.

## Les pages qui étaient publiques, les prix à zéro

Les anciennes pages que tout le monde trouvait le restent avec `indexing: Indexing::Listed` ; sans lui, elles répondent
à leur adresse et quittent la liste, la recherche et le plan du site.

Un prix de zéro est refusé, car bien des tables écrivent zéro pour un prix que personne ne connaît. Le code qui importe
dit ce qu'il en est : il laisse la ligne de côté, ou écrit `'free' => true`. Un contact dont la table ne dit pas s'il est
public est importé comme réservé, sans `public`.

```php
$price = static fn (string $label, string $amount): ?array => 0.0 === (float) $amount
    ? null
    : ['label' => $label, 'amount' => $amount, 'currency' => 'CAD'];

$prices = array_values(array_filter([$price('Regular', $row['price']), $price('Members', $row['price_member'])]));
```

## Le relancer

Chaque fiche a sa propre transaction. Le rapport trie les clés en `created` ; `known`, importées auparavant et laissées
telles quelles ; et `refused`, avec la raison. Corrigez ce qui a été refusé et relancez la même importation : seul ce
qui manque est créé.

Les fiches sont lues une à la fois, et le gestionnaire d'entités est vidé toutes les 50 fiches et à la fin, pour que la
mémoire reste bornée : une entité que l'appelant tient est détachée. Une erreur qui n'est pas un refus, comme une
connexion perdue, arrête l'importation ; ce qui est créé reste.
