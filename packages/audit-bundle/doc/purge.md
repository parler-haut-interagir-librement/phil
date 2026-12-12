# Purging old segments

A trail kept forever keeps the facts of every account forever, identifiers included. The purge removes the segments
whose last row is older than a retention, **whole**, and keeps what proves they were there: their anchors, and a row
that records the purge.

```yaml
# config/packages/phil_audit.yaml
phil_audit:
    serializer: App\Audit\CanonicalSerializerV1
    anchor_reader: App\Audit\ObjectLockAnchors
    purge:
        older_than: P7Y              # an ISO 8601 duration above zero
        segment: audit.purges        # the service segment each purge is recorded in
        connection: audit_purge      # an account that may delete; the trail's connection when null
```

```bash
bin/console phil:audit:purge --dry-run          # what would be purged
bin/console phil:audit:purge                    # with the configured retention
bin/console phil:audit:purge --older-than=P10Y  # or another one
```

## What is purged

- **Whole segments only.** A segment whose head — its last row — was recorded before now minus the retention is
  removed from its first row to that head. A segment with one recent row is kept whole: cutting a chain in the middle
  would leave rows whose link no anchor fixes. Choose segments that age together, such as one per year
  (`orders.2026`) or one per site ([sites.md](sites.md)).
- **Only what an anchor holds.** A segment is purged once an anchor holds both its first row and its head: what is
  removed was fixed outside the database first. A segment old enough that no anchor holds is kept and said, and the
  command fails; run `phil:audit:anchor`, then purge again.
- **Never the service segment.** The segment purges are recorded in stays; it is a few rows a year.

## What stays

- **The anchors.** The bundle never touches them; on append-only storage, nobody can ([anchoring.md](anchoring.md)).
- **A purge row**, appended to the service segment **before** a row is removed, so that a purge cut short is in the
  trail too. It is a row like any other — chained, anchored, verified — of kind `purge`, with the facts `audit.purge`
  and the subject `audit.segment` named after the segment purged. Its payload is in the bundle's own encoding,
  `phil-audit-purge-1`, which verification reads without your `CanonicalSerializer`: the segment, its first sequence
  and hash, its head sequence, hash and instant.

## How verification reads a purge

`phil:audit:verify` reads the service segment first, keeps its intact purge rows, and for each segment:

- the anchors written for the rows removed — they start at the first row removed, and were written no later than the
  purge — are retired, rather than read as a rewrite;
- one of them must have the head the purge row names, or the rows removed were never fixed, an alarm;
- a first row that links to that head, at the sequence after it, takes up the chain: a row appended while the purge
  ran is never removed, and verifies where it stands.

A purge row changed after it was written is not intact and retires nothing: the anchors of the rows it claims to have
removed are alarms again. A segment purged then written again starts at sequence 1, and its new anchors are verified
as usual.

## The account that deletes

`phil_audit_row` is written by an account that may insert and select only. The purge needs `DELETE`: give it an
account of its own on a connection of its own (`purge.connection`), used by `phil:audit:purge` only. Rows removed by
hand, without a purge row, raise the alarms of any other rewrite when their segment is verified. Verification lists
the segments from the table, though: a segment removed whole by hand is not listed, and is found by verifying it by
name (`phil:audit:verify orders`), against its anchors.

## Without the bundle's table

With `connection: null`, register `Purging` yourself over your repository, an implementation of `SegmentPurger`, your
`AnchorReader`, the `AuditTrail`, a clock and the service segment, and pass that segment to `TrailVerification` as its
third argument ([extension-points.md](extension-points.md)).
