# vCards

## Reading a card

`VCardReader::read()` reads one vCard, 3.0 or 4.0 (RFC 6350), into a `VCardReading`:

```php
$reading = VCardReader::read($remote->vcard);

$reading->card;     // ContactCard
$reading->kept;     // list<string>: the lines the card does not map, as written
$reading->notices;  // list<string>: what was read without being kept
$reading->groups;   // array<string, string>: the group of each line that had one
```

| vCard | Card |
|---|---|
| `FN` | `name` |
| `N`, with its `LANGUAGE` | `structuredName`: family name, given name, additional names, honorific, and the suffixes as the credential; and, from the sixth and seventh components of RFC 9554, the second family name and the generation |
| `ORG` of one component | `organization` |
| `TITLE` | `title` |
| `EMAIL` | `emails` |
| `TEL`, a number with its country code, as text or as a `tel:` address | `phones`, the role from the first type that names one, `TYPE=cell,voice` and `TYPE="cell,voice"` alike: `cell`, `fax`, `text`, `pager`, otherwise voice |

A particle, `de` in `de Gaulle`, is read as part of the family name: a vCard has no place of its own for it.

Many cards hold numbers without their country code. Give the country they are written in, and they are read into the
card; written back, they carry their country code:

```php
$reading = VCardReader::read($remote->vcard, 'CA');   // TEL:514 555-0123 is +1 514 555 0123
```

A number that the plan of that country does not know, `555-0123`, is still kept as written. A country without a numbering
plan throws the `InvalidPhoneNumber` of `phil/phone` before anything is read.

A card of `KIND:org`, wherever that line stands, is the card of an organisation: `FN`, else `ORG`, is its `organization`,
and `name` stays empty, so that it is written back as `KIND:org`. An `ORG` that differs from `FN`, and an `N`, which
would name a person, are kept as written, with a notice. A card that has neither `FN` nor an `ORG` of one component is
read as any other.

## What is kept as written

Every other line — `UID`, `BDAY`, `PHOTO`, `ADR`, `URL`, `IMPP`, `NOTE`, `CATEGORIES`, a property of a vendor — is kept
in `kept` as it was written, unfolded: its colons, its escapes and its parameters are untouched, and a birthday without
a year, `BDAY:--0415`, stays one.

A mapped line whose value the card refuses is kept too, and a notice says so: an email address that is none, a phone
number without its country code when no country is given, an organisation with units, a second `N`. The parameters of a mapped line that the
card does not hold, `TYPE=work` or `PREF=1`, are not kept, and a notice says so too.

The name of a property ends at its first colon outside a quoted parameter: in `X-LINK;LABEL="a:b":https://example.com`,
the value is `https://example.com`, and its own colons are kept.

## Writing a card back

`VCardReading::toVCard()` writes the card as `phil/contact`'s `VCard` does, in vCard 4.0, then the kept lines,
folded at 75 octets, before `END:VCARD`. Given a card the application changed since, it writes that one with the
same kept lines:

```php
$vcard = $reading->toVCard($changedCard);
$client->save($book, $remote->href, $vcard, $remote->etag);
```

The group of a line, `item1.` in `item1.EMAIL`, is written back as long as the card still has that address or number:
the label a person gave it, `item1.X-ABLabel:Mum`, names it by that group. One the application changed is written
without it, and its label stays among the kept lines. Store `groups` beside `kept`, and give both back to
`VCardReading`.

Read again, the written card gives the same kept lines. A line kept from a vCard 3.0 is written as it was, inside a
4.0 card: servers accept it, the formats sharing these properties.

## What is refused

`read()` throws `UnreadableVCard` for a text larger than 1 MiB or of more than 5 000 lines, a text that is not UTF-8,
anything that is not one card from `BEGIN:VCARD` to `END:VCARD`, a line without a value, and a card `phil/contact`
refuses whole, such as a name longer than it holds.
