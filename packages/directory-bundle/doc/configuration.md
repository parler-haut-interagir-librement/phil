# Configuration

```yaml
# config/packages/phil_directory.yaml
phil_directory:
    genres:
        podcast: { path: podcasts, title: Podcasts }
        shop:    { path: shops/local, title: Local shops }
    relations:
        heard_on: { from: shop, to: podcast, multiple: false, title: Heard on, inverse_title: Shops heard here }
    admin_role: ROLE_ADMIN
    publish_every_change: false
    page_size: 50
    waiting_claims: 3
    claim_proof_months: 6
    sitemap_locale: '%kernel.default_locale%'
    allow_localhost: false
    words:
        new: new
        edit: edit
        editors: editors
        history: history
        publish: publish
        refuse: refuse
        confirm: confirm
        claim: claim
        claims: claims
        nearby: nearby
```

| Key | Default | Meaning |
|---|---|---|
| `genres` | none | The genres, by key: a lowercase letter followed by up to 63 lowercase letters, digits or underscores. Each has a `path`, trimmed of its slashes, and a `title`, and may have `fields`, `categories`, `opening_hours`, `list_closed`, `contact_details`, `claims`, `reports`, `nearby`, `contacts`, `prices` and `listed`: see [What a genre adds](#what-a-genre-adds). |
| `relations` | none | The relations between genres, by key — the same form as a genre's. Each has a `from` and a `to` genre, both declared, a `title` and an `inverse_title`, and `multiple`, `true` by default. See below. |
| `admin_role` | `ROLE_ADMIN` | The role that administers the directory: it publishes, changes every listing and names editors on any of them. |
| `publish_every_change` | `false` | Publish the change of an author or an editor at once instead of keeping it as a draft for an administrator. |
| `page_size` | `50` | How many listings a page of a genre lists, from 1 to 500. |
| `waiting_claims` | `3` | How many claims of a person wait for an administrator at once ([Answers, reports and claims](claims-and-reports.md#claims)). |
| `claim_proof_months` | `6` | How many months the proof of a claim and the reason of a refusal stay after the answer, from 1 to 120; `phil:directory:purge-claims` then deletes them ([What a claim keeps](claims-and-reports.md#what-a-claim-keeps)). |
| `sitemap_locale` | `%kernel.default_locale%` | The locale whose published listings the sitemap lists. |
| `allow_localhost` | `false` | Whether the pages of the sitemap may be on `localhost` or under `.localhost`, which `phil/sitemap` refuses otherwise: `true` under `when@dev` and `when@test` only. |
| `words` | English | The words of the addresses: `podcasts/new`, `podcasts/{id}/edit`. A French site writes `ajouter`, `modifier`. |

## Genres share one table

Every listing sits in `phil_directory_listing`, with its genre in an indexed column. A genre is not a class: adding
one is a line of configuration, and a listing keeps its genre for life. Removing a genre from the configuration hides
its listings and leaves their rows.

## What a genre adds

Each option is optional and belongs to one genre. The bundle it names is needed only by a genre that has the option; the
container says which one to require when it is missing.

```yaml
phil_directory:
    genres:
        museum:
            path: museums
            title: Museums
            fields: museum
            categories: museums
            opening_hours: true
            list_closed: false
            contact_details: true
```

| Option | Default | What it adds | Needs |
|---|---|---|---|
| `fields` | none | The fields of a schema of `phil_custom_fields.schemas`, in the form and on the page | `phil/custom-fields-bundle` |
| `categories` | none | The categories under the category of this key, in the form, on the page and as a filter of the list, `?category=` | `phil/taxonomy-bundle` |
| `opening_hours` | `false` | The opening hours, in the form and on the page | `phil/opening-hours-bundle` |
| `list_closed` | `true` | Whether the list of the genre shows the listings that are closed | — |
| `contact_details` | `false` | Whether the page shows the postal address and how to reach the listing, to everyone ([Listings](listings.md#address-and-contact-card)) | — |
| `claims` | `false` | Whether someone signed in may say that a listing is theirs, for an administrator to decide ([Claims](claims-and-reports.md#claims)) | — |
| `reports` | `false` | Whether someone signed in may report a listing as out of date ([Reports](claims-and-reports.md#reports)) | `phil/moderation-bundle` |
| `nearby` | `false` | Whether the genre has a page of its listings by distance ([Listings by distance](nearby.md)) | — |
| `contacts` | `false` | Contact cards, one per person or role, each public or reserved ([Listings](listings.md#contact-cards-of-people-and-roles)) | — |
| `prices` | `false` | The prices, in the form and on the page ([Listings](listings.md#prices)) | `phil/money-bundle` |
| `listed` | `false` | Whether a new listing is listed at once, rather than found only by those who have its address ([Listings](listings.md#who-finds-a-listing)) | — |

- The fields, the categories, the hours, the contact cards and the prices belong to the version, as every field does: an
  author's change waits as a draft unless `publish_every_change` is on. They are shared by every locale.
- `listed: true` is for a genre that lists businesses only. A listing about a person, a group or a place where someone
  lives is found by others when its author says so.
- The currencies of the prices are those of `phil_money.currencies`, in their order.
- The form offers the public fields of the schema, and the page shows those the visitor may see that have a value: an
  empty field is not shown. A schema with a secret field is refused, since versions keep the values in clear.
- The categories are a branch of the site's tree: `museums` is the key of the category they are under, which is not
  offered itself. A listing takes its categories in `phil/taxonomy-bundle`, as the resource `listing`, when the version
  that names them is published; those it has outside the branch are left alone.
- Taking an option off hides what is stored, and leaves it in the rows.

## Relations between genres

A relation says that a listing of one genre is related to listings of another: a larp is played at larp sites, a
larp site hosts several larps.

```yaml
phil_directory:
    genres:
        larp:      { path: larps, title: Larps }
        larp_site: { path: larp-sites, title: Larp sites }
    relations:
        played_at:
            from: larp
            to: larp_site
            title: Played at
            inverse_title: Larps played here
```

- The relation is written on the listing of `from`, in its form: a choice among the published listings of `to`,
  several unless `multiple: false`. The listings it already names stay among the choices, published or not, so that
  saving the form keeps them; a relation that becomes `multiple: false` keeps the first.
- It is shown on both: under `title` on the larp, under `inverse_title` on each larp site it names.
- It belongs to the version, as every field does: an author's change waits as a draft unless
  `publish_every_change` is on, and a page shows only what is published, on both sides.
- Whoever may change a listing relates it to any listing of the other genre, which then shows it under its inverse
  title: the administrator who publishes the change is the one who checks it. With `publish_every_change`, nobody
  does.
- Two genres may have several relations, and a genre may be related to itself; a listing is never related to itself.
- Removing a relation from the configuration hides it; the next change of a listing that carries `related` drops it
  from its data.
