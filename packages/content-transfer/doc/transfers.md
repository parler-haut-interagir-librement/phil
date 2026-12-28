# Transfers

A transfer has three moments: the source site exports a package, the target site previews its import, then carries
it out. Between the first two, the package travels as a file or as the answer of the source site's API.

## Items

An item is one record of the source site as it travels: a page, a media file, an author, a term. It has:

- **a reference**, `ItemRef`: its kind, 1 to 32 lowercase ASCII letters, digits, `_` or `-`, and its identifier on the
  source site, 1 to 191 bytes of printable UTF-8. The identifier is the source site's own and stable one: it is how the
  target site recognizes, at the next transfer, an item it already received;
- **fields**: what the target site needs to build the record again, as JSON carries them — names of 1 to 100 ASCII
  letters, digits, `_`, `.` or `-`, values null, booleans, integers, finite floats, UTF-8 strings, and lists or maps of
  those, nested 16 deep at most. The library reads none of them, except to rewrite links in their strings;
- **references**: the other items it points to, a thousand at most, each kept once;
- **an address**, if it has one: its public address on the source site;
- **a media file**, for a media item: its name, media type, size and SHA-256.

## The source site and its addresses

`Origin` names the source site: an identifier of 1 to 100 lowercase ASCII letters, digits, `.` or `-`, under which
the target site remembers what it received, and one to eight base addresses, such as `https://site-a.example` and
`https://media.site-a.example/uploads`. An address under one of them belongs to the source site.

Addresses are read by phil/url, as a browser reads them, and compared by their key: scheme, host and port in
lowercase, the path with its segments `.` and `..` resolved and without its trailing slash, without query or
fragment. `https://Site-A.example/p/1/` and `https://site-a.example/p/1` are the same page. A base address with a query
or a fragment is refused; so are `localhost` and the names under `.localhost`, unless the application allows them in
development and in its tests.

## Packages

`Exporter::export()` builds a package from the roots chosen: it loads each from the source site, then the items they
point to, level by level, to the depth asked — 3 by default, 10 at most, 0 for the roots alone —, each once, with the
bytes of their media files. A root the source site does not give is refused; a reference it does not give is left
out. The export stops, refused, past its item limit, 10 000 by default and at most, or past its byte budget, 64 MiB
by default and at most: the media files in base 64, as the document carries them. Each file is counted at its declared
size before it is read, and `bytesOf()` is asked for that many bytes at most, so that a large export never fills the
memory of the source site.

A `TransferPackage` refuses parts that disagree: 1 to 10 000 items, each once; roots among them, each once; every
address on the source site and held by one item; the bytes of every media file present and matching its size and
SHA-256; no bytes that no file declares. A reference to an item the package does not hold is allowed.

`PackageJson::encode()` writes a package as one JSON document, format `phil-content-transfer`, version 1, the bytes of
the media files in base 64, and refuses one larger than its reader would read: 64 MiB by default. `PackageJson::decode()` reads one without trusting it: 64 MiB at most by default, nested
21 deep at most, of that format and version, every part checked as the package checks what the application gives it.
Anything else throws `InvalidPackage`, whose message says what was refused.

## Rules

`Rules` say what becomes of each item the roots point to. The roots are always copied.

| Strategy | The item |
|---|---|
| `Copy` | Comes along: created, or updated if received before. Its references are followed. |
| `Attach` | Is the target site's own record — the one received before, or the one `find()` gives. Missing if none. |
| `AttachOrCopy` | As `Attach`, but copied when the target site has none. |
| `Skip` | Stays behind. |

`Rules::defaults()` copies everything; `withKind()` and `withItem()` choose a strategy by kind or by item, the item's
winning over its kind's, which wins over the default. `keepingExisting()` keeps an item received before as the target
site has it, instead of updating it. An item attached, kept or skipped has its references left unfollowed: the target
site's record already has its own.

## The preview

`Planner::plan()` writes nothing. From the roots, it follows the references of every item to write, each item once,
and gives a `TransferPlan`: one `Step` per item, the roots first, then in the order the references are followed.

| Action | Meaning |
|---|---|
| `Create` | The item is created on the target site. |
| `Update` | The item, received before and still there, is updated. |
| `Keep` | The item, received before, is kept as the target site has it. |
| `Link` | The item is the target site's own record: one attached, or one the package does not hold but the target site received before. |
| `Skip` | The item stays behind, by the rules. |
| `Missing` | The item was to be attached, but the target site has none. |
| `Unresolved` | The item is pointed to, not in the package, and never received. |

An item received before but deleted on the target site since is created again. The plan also lists the
`RemainingLink`s: in the fields of each item to write, the addresses of the source site that no arriving item has, so
that the editor sees which links will still point there. An item kept or linked is not read: the target site has its own
text, which may still hold addresses of the source site. Search it on the target site.

## The import

`Importer::apply()` carries out a plan as it is, in two passes:

1. The items to create are created, the last steps first, so that media and the items pointed to usually come before
   the pages that point to them. Each receives its fields with the links rewritten to what exists so far, and its
   references with their identifiers on the target site, null for those not created yet. Each is recorded in the
   identity map as soon as it is created.
2. In the order of the plan, the items to update are updated, and an item created in the first pass is updated once
   more if links or references created after it change what it received.

Items attached are recorded in the identity map too. The `TransferReport` gives each step with its identifier on the
target site, and the links left as written, those the target site gave no address for included.

What the target site throws is not caught. The identity map already holds what was created: a new plan, built after
the failure, updates it instead of copying it twice. Build a new plan, too, when the target site may have changed
since the preview.

## Links

`LinkRewriter` finds the addresses of the source site in the strings of an item's fields, at any depth, whatever the
format of the text — HTML, Markdown, plain text. An address is a base address of the source site, its scheme and host
in any case, followed by the characters a path holds; it stops at a query or a fragment, which stay as written after
the new address. A full stop, a colon or an exclamation mark that ends an address belongs to the sentence. A base
address must be followed by a slash, a query, a fragment or a character no path holds: `https://site-a.example.org` is
not on `https://site-a.example`. The names of the fields and the keys of their maps are never rewritten.

An address whose key is the address of an item that arrives on the target site becomes the record's address there,
as `addressOf()` gives it. Any other address of the source site is left as written and reported. Pages told apart by
their query only, such as `/?p=12`, are one page to the library.

## Trust

A package comes from another site. The library refuses a document over its bounds or whose parts disagree, and never
evaluates what it reads; it also checks every identifier the target site gives back. What stays with the application:

- who may export what — the source site gives only the items the member may read — and who may import;
- the fields, which the target site validates as it validates any input: they may hold anything a string holds,
  markup included, and are shown only after the target site's own sanitizing;
- the bytes of media files, whose declared type the target site checks before serving them;
- fetching a package from another site's API, through a client that refuses private addresses, such as phil/safe-http's;
- the personal data a package may carry, such as an author's name, under the target site's privacy rules.
