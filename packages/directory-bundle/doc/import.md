# Importing listings

`ListingImporter` moves listings from somewhere else — a table per kind, another site — into the directory, with the
addresses, the people and the dates they had. The application writes the command that reads its own tables:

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

| Argument | Meaning |
|---|---|
| `key` | What names the listing where it comes from: 1 to 255 visible ASCII characters, without spaces. A key is imported once. |
| `genre` | A genre of the [configuration](configuration.md) |
| `contents` | What it says, by locale: the data of `Directory::create()` ([Listings](listings.md)), its `slug` included |
| `author`, `editors` | User identifiers; no author by default |
| `createdAt` | When it was first written; now by default |
| `publishedAt` | When it was last published. `null`, the default, leaves it a draft |
| `indexing` | Who finds it; by default, what a new listing of the genre has, `Unlisted` unless the genre has [`listed`](configuration.md#what-a-genre-adds) |
| `closed`, `closedOn` | Whether it is closed; a date says it is |

## What it does

- **An address is kept as it is.** The slug is never rewritten: one that is not valid, or taken, is refused. A published
  listing needs one in each of its locales. The path of the genre is the [configuration](configuration.md)'s: give it
  the one the old pages had.
- **The dates are kept**: `Listing::createdAt()`, and the publication date in the history and in
  `PublishedContent::publishedAt()`. A date to come is refused.
- **Nothing is announced.** `PagePublished` of
  content-bundle is not dispatched: no feed, no follower, no search engine is told of listings that are years old. What
  is built from that event — a search index, related content — is rebuilt with its own command afterwards.
- **It checks what a form checks**: the fields, the categories, the hours and the relations. Import the listings that
  relations name first; `created` gives their references. Who acts is not checked: the code that imports decides.

## Pages that were public, prices at zero

Old pages that everyone found stay found with `indexing: Indexing::Listed`; without it, they answer at their address and
leave the list, the search and the sitemap.

A price of zero is refused, because many tables write zero for a price nobody knows. The code that imports says which it
is: it leaves the line out, or writes `'free' => true`. A contact whose visibility the table does not say is imported as
reserved, without `public`.

```php
$price = static fn (string $label, string $amount): ?array => 0.0 === (float) $amount
    ? null
    : ['label' => $label, 'amount' => $amount, 'currency' => 'CAD'];

$prices = array_values(array_filter([$price('Regular', $row['price']), $price('Members', $row['price_member'])]));
```

## Running it again

Each listing has its own transaction. The report sorts the keys into `created`, `known` — imported before, left as they
are — and `refused`, with the reason. Correct what was refused and run the same import again: only what is missing is
created.

The listings are read one at a time, and the entity manager is cleared every 50 and at the end, so that memory stays
bounded: an entity the caller holds is detached. An error that is not a refusal, such as a lost connection, stops the
import; what is created stays.
