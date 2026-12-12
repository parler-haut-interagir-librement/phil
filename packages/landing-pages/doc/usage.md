# Usage

## The sections

A page is a list of sections, in the order the administration chooses. Its structure is not locked: any section goes
anywhere, as many times as needed, and the administration may change them at any time.

| Section | Holds |
|---|---|
| `Hero` | A headline, an optional lead, an optional `Action` and an optional `Image`. |
| `Proof` | Signed `Testimonial`s, at least one, and an optional title. |
| `Benefits` | `Benefit`s, at least one, each a title and an optional text, and an optional title. |
| `CallToAction` | An `Action`, with an optional title and note, such as a deadline or a price. |
| `Faq` | `Question`s, at least one, each folded under its question, and an optional title. |
| `Form` | The handle of a form of the site, and an optional title. |

Every text is trimmed, in UTF-8, without control characters other than tabs and line breaks; an optional text left
blank is left out. A blank line in a quote, a text or an answer starts a paragraph, and a single line break stays one.

An `Action` is a label and an address: a path of the site (`/festival`), an anchor of the page (`#register`), or an
`http`, `https`, `mailto` or `tel` address. An address that starts with `//` or `/\`, holds a user part or uses another
scheme, such as `javascript:` or `data:`, is refused. An `Image` comes from a path of the site or an `http` or `https`
address; its text alternative is required, and empty only for a picture that says nothing more than the headline. Its
width and height, when given, keep the page from jumping as it loads.

## The page

```php
use Phil\LandingPages\{LandingPage, Schedule};
use Phil\LandingPages\Section\{Action, Faq, Form, Hero, Question};

$page = new LandingPage(
    'festival-2027',
    'Festival 2027',
    [
        new Hero('Play with us', 'Three days, three hundred tables.', new Action('Register', '#register')),
        new Faq([new Question('Is it free?', 'Yes.')]),
        new Form('festival-signup', 'Register'),
    ],
    description: 'Three days of games in Québec.',
    schedule: new Schedule(new DateTimeImmutable('2027-01-01T09:00:00-05:00'), new DateTimeImmutable('2027-03-01T00:00:00-05:00')),
    afterExpiry: '/festival',
    campaign: 'festival-2027',
);
```

The slug is up to 100 lowercase letters and digits, in words joined by `-`. `noindex` keeps the page out of search
engines, as for a page sent only by mail; `isIndexableAt()` tells a sitemap whether to list it. The campaign is the
name the application's analytics, such as `phil/analytics-bundle`, counts the visits under. `withSections()` gives the
same page with other sections, in their new order. The objects are immutable.

## The schedule

A `Schedule` has an optional publication and an optional expiry: the page is `Scheduled` before the first, `Live` from
it, and `Expired` from the second. A page expires after it is published.

## The JSON format

`LandingPageJson::encode()` writes a page as JSON, and `decode()` reads one, the form the administration sends and a
store keeps:

```json
{"slug":"launch","title":"Launch","sections":[{"kind":"hero","headline":"New","action":{"label":"Register","href":"#register"}}],"expiresAt":"2027-03-01T00:00:00-05:00","afterExpiry":"/"}
```

A section names its `kind`: `hero`, `proof`, `benefits`, `call-to-action`, `faq` or `form`; its fields are the
properties of its class. A moment is a date and time with its offset, never read in the server's time zone. A field
the format does not know is refused rather than dropped, so that a mistyped field never loses what the administration
wrote; every refusal is an `InvalidLandingPage` that says why.

## The limits

`Limits` bounds the sections of a page (40), the items of a section (50), the bytes of a text (10 000) and the bytes
of a document (512 KiB). `LandingPageJson` checks them on every page it reads or writes; a list is counted before its
items are read.

## Answering a visit

`LandingPageResolver::resolve()` finds the page in the `LandingPageStore` and answers from its schedule, at the moment
of the clock:

| Page | `status` | Gives |
|---|---|---|
| Live | 200 | `page` |
| Unknown, or not yet published | 404 | — |
| Expired, with an address after expiry | 302 | `location` |
| Expired, without one | 410 | — |

The redirection is temporary, so that a campaign extended or run again takes its address back. With `preview: true`,
for an administrator, the page is shown whatever its state.

## Rendering

`LandingPageRenderer::render()` writes a page as plain HTML for the site's layout:

- `body` is an `<article>` of `<section>`s, each with a class of the theme: `landing-page`, `landing-hero`,
  `landing-proof`, `landing-benefits`, `landing-call-to-action`, `landing-faq`, `landing-form`, and `landing-title`,
  `landing-lead`, `landing-action` and `landing-role` inside them; `classPrefix` changes `landing`;
- the page's one `<h1>` is the headline of a hero that opens it, else its title; a picture at the top is loaded at
  once, any other one lazily;
- the answers are folded in `<details>`, without JavaScript, and the page adds no script or inline style;
- `head` holds the `<title>`, the description and, for a page left out, `<meta name="robots" content="noindex">`;
- `headers` holds `X-Robots-Tag: noindex` for a page left out.

Every text is escaped. A form section asks the `FormEmbedder` for the form's HTML; without one, the renderer throws
`FormsUnavailable` rather than show a campaign without its form.
