# Reading feeds

`Feed\FeedReader::read(string $xml, ?Url $base = null): Feed` reads a feed written by anyone. `$base` is the address
the feed was read from, after its redirects: relative addresses resolve against it.

## Formats

| Format | Recognised by | Entries |
|---|---|---|
| RSS 2.0, and RSS 0.91 and 0.92 | an `rss` root without a namespace, holding a `channel` | the `item` elements of the `channel` |
| RSS 1.0, and RSS 0.90 | an `rdf:RDF` root holding a `channel` of the RSS 1.0 or 0.90 namespace | the `item` elements beside the `channel` |
| Atom 1.0 | a `feed` root of the Atom namespace | its `entry` elements |

Each element is found by its namespace and its local name, whatever prefix the feed gives it. An element of another
namespace never stands for one of these.

## What is refused

The whole feed is refused, by an `Exception\UnreadableFeed`, when:

- it is longer than the limits' bytes — checked before anything is parsed; `tooLarge` is then true;
- it declares an entity (`<!ENTITY`) or an internal document type (`<!DOCTYPE … [`): an entity is never expanded, so
  neither an exponential expansion nor an external file can enter; a document type without an internal subset, as
  RSS 0.91 feeds have, is read, and its DTD is never loaded;
- it is empty or not well-formed XML; the message gives the parser's error;
- its root is none of the three above.

The network is never read while parsing: the parser runs with `LIBXML_NONET`, and the errors of libxml are left as the
caller had them.

## What an entry gives

| `FeedEntry` | RSS 2.0 | RSS 1.0 | Atom |
|---|---|---|---|
| `id` | `guid` | `rdf:about` | `id` |
| `link` | `link`, else a `guid` that is a permalink, else an Atom `link` | `link` | the `alternate` link, an HTML one first |
| `title` | `title`, as text | `title`, as text | `title`, as text |
| `summary` | `description`, as HTML | `description`, as HTML | `summary`, as HTML |
| `content` | `content:encoded`, as HTML | `content:encoded`, as HTML | `content`, unless it has a `src` |
| `authors` | `author`, `dc:creator` | `dc:creator` | the entry's `author` names, else the feed's |
| `published` | `pubDate`, else `dc:date` | `dc:date` | `published` |
| `updated` | `atom:updated` | `atom:updated` | `updated` |
| `categories` | `category`, `dc:subject` | `category`, `dc:subject` | the `label` of each `category`, else its `term` |
| `enclosures` | `enclosure` | — | the `enclosure` links |

- **Texts** — titles, authors, categories — come out on one line, their spaces collapsed, cut to `TITLE_CHARS` (300)
  or `NAME_CHARS` (100) characters; an Atom title of type `html` or `xhtml` is turned into its text.
- **HTML** comes out as written: an Atom text construct of type `text`, or of another `text/…` type, is escaped; one of
  type `xhtml` is the markup inside its `div`, serialised. Nothing is purified here: the importer does it.
- **Addresses** resolve against the `xml:base` of their element and its ancestors, then `$base`. A link or an
  enclosure that is not then a public web address, as `phil/url` reads it, is left out. Without `$base`, an address
  that stays relative is left out too, as it is under a base longer than an address may be (`Url::MAX_LENGTH`).
- **Dates** are read into UTC: RFC 3339 and the W3C profile of ISO 8601, and RFC 822 with its usual slips — no day
  name, a two-digit year (`00` to `49` in this century), no second, a named zone; an unknown zone is read as UTC. A
  date no rule reads, or that does not exist, is null.
- **Lists** keep each value once, `MAX_LIST` (20) at most; the hubs too. Only the Atom links of the relation sought
  are resolved, and no more than are kept.
- An enclosure keeps its declared media type and length only when they are well-formed.

The key of an entry, `key()`, tells it from the others across reads: `id:` and its identifier; else `link:` and its
link; else `text:` and a digest of its title, date and texts. A key longer than 255 bytes is replaced by the digest of
its value. `fingerprint()` changes when its link, title, summary, content or update date change.

## Entries left out

An entry with no identifier, link, title nor text is left out as a `RejectedEntry` of reason `empty`; one whose summary
or content passes the limits' content bytes, as `too-large`: HTML cut anywhere would be broken. Both keep their
position in the feed.

## Bounds

`Feed\ReaderLimits`:

| Bound | Default | Range |
|---|---|---|
| `bytes` — the whole feed | 2 MiB | 1 KiB to 16 MiB |
| `entries` — the entries read; those past it are left unread and `Feed::$truncated` is true | 200 | 1 to 1,000 |
| `contentBytes` — the summary or the content of one entry | 512 KiB | 1 KiB to 2 MiB |

## The feed itself

`Feed` gives its `format`, `title`, `link` — the site's page —, `self` — the address it gives for itself —, `hubs` —
the WebSub hubs it announces —, and `ttl`, the RSS `ttl` in seconds when it is a whole number of minutes below a
million.
