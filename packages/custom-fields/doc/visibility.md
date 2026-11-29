# Visibility

Each field says who sees its value:

| Visibility | Seen by | Written by |
|---|---|---|
| `Public` | everyone who sees the record | whoever edits the record |
| `Internal` | the staff audience only: never a public page, feed or export | the staff audience |
| `Restricted` | whoever holds the field's `permission`, whatever the audience | the same people |
| `Secret` | nobody: never read back | the staff audience |

A restricted field names its permission; no other field has one. A formula field is never edited, and never secret.

## Exposure

`Exposure` answers for one person and one audience. The application adapts its own security to
`PermissionCheckerInterface` — a role, a voter attribute, a group membership — and picks the audience of the page it
builds: `Audience::Public` for members and visitors, `Audience::Staff` for the people who run the site.

```php
use Phil\CustomFields\Audience;
use Phil\CustomFields\Exposure;
use Phil\CustomFields\PermissionCheckerInterface;

final readonly class SecurityPermissions implements PermissionCheckerInterface
{
    public function __construct(private AuthorizationCheckerInterface $security)
    {
    }

    public function isGranted(string $permission): bool
    {
        return $this->security->isGranted($permission);
    }
}

$exposure = new Exposure(new SecurityPermissions($security), Audience::Public);

$exposure->visibleFields($fieldSet);    // the fields of a page, in display order
$exposure->editableFields($fieldSet);   // the fields of an edit form
$exposure->values($record);             // the values of a page, a feed or an export, by key
```

`values()` leaves out every field the person may not see; a secret value is never in it. Build one exposure per
request: it keeps the person's permission checker.

## Secrets

A secret field — an access code, a licence key, an identifier from another system — is written like any other field
and checked by the validator, then kept apart: `Record::get()` refuses it, `Record::stored()` leaves it out, and
`Record::secrets()` gives it to the application, for a store that encrypts it. `Record::secret()` reads one for the
application's own use, never for a page. A formula never reads a secret field.

## What formulas may show

A formula shows what it reads. When a field set is built, each formula is checked:

- it never reads a secret field;
- every field it reads that is not public is seen by the same people — all internal, or all restricted to one
  permission —, and the formula has that same visibility;
- a formula that reads only public fields may be public, or narrower.

A public margin computed from an internal cost, or a formula of a salary visible to another permission, is refused
with `InvalidDefinition` when the field set is built, before any value is shown.
