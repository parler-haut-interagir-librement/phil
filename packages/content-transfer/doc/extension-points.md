# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Give the source site's records | Implement `Contract\SourceSiteInterface` and pass it to `Exporter`. |
| Build the target site's records | Implement `Contract\TargetSiteInterface` and pass it to `Planner` and `Importer`. |
| Remember what the target site received | Implement `Contract\IdentityMapInterface` and pass it to `Planner` and `Importer`. |
| Choose what comes along | Pass `Rules` to `Planner::plan()`: a strategy by kind, by item, by default; keep what was received before. |
| Bound an export | Pass the depth, 0 to 10, the item limit, 1 to 10 000, and the byte budget of the media files in base 64, 64 MiB at most, to `Exporter::export()`. |
| Bound what is read | Pass the largest document, in bytes, to `PackageJson::decode()`. |
| Transfer between sites in development | Build `Origin`, or call `PackageJson::decode()`, with `allowLocalhost: true`. |
| Freeze time | Pass a PSR-20 clock to `Exporter`. |

## Implementing the source site

- `load()` gives the item of a kind and identifier, or null when the site has none the member exporting may read: the
  library exports everything it is given. The identifier is the site's own and stable one, a UUID or a primary key,
  never a slug that may change.
- An item's fields hold what the target site needs to build the record again, in plain values: the text, the dates in
  ISO 8601, the slugs. Its references name every item it points to — media, author, terms, linked pages —, so that the
  export follows them and the target site wires them. Its address is its public address on the source site.
- A media item carries a `MediaFile`, built with `MediaFile::of()` from its bytes; `bytesOf()` gives those bytes again
  when the export asks for them, reading no further than the bound it is given, the size the file declares: read a
  stream with `stream_get_contents($stream, $maxBytes)`, never a whole file. Bytes cut short are refused by their
  SHA-256, and more bytes than asked stop the export.

## Implementing the target site

- `exists()` says whether a record still exists: one deleted since the last transfer is created again.
- `find()` gives the target site's own record matching an item to attach, by the key the application chooses: the
  handle of an author, the slug of a term, the SHA-256 of a media file. Null when there is none.
- `create()` builds the record from an `Incoming` — the item, its fields with the links rewritten, the identifier on
  the target site of each item it points to, the bytes of its media file — and gives its identifier. A reference not
  created yet is null: `update()` follows once every item is created.
- `update()` writes the record again from a newer `Incoming`.
- `addressOf()` gives the public address of a record, to which the links are rewritten; null when it has none.
- Every identifier given is 1 to 191 bytes of printable UTF-8. What the target site throws is not caught.
- Check the media type of the bytes yourself before serving them: the type a package declares is the source site's
  word, not a fact.

## Implementing the identity map

- Key it by the identifier of the source site and the key of the item, `kind:id`, unique; the value is the record's
  identifier on the target site.
- `remember()` replaces the value an item had; `forget()` removes it, when the target site deletes the record and wants
  the next transfer to create it again.
- The library records each item as soon as it is created: keep the identity map in the same database as the records,
  so that an import stopped halfway carries on.
