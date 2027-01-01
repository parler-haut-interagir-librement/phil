# The page

`ContactFormController` shows the form, and once a message is valid and sent, redirects to the same page with
`?sent=1` — `303 See Other` — so that reloading sends nothing twice.

| Response | When |
|---|---|
| `200` | The page, or the page after a message left (`sent` is true, until the form is sent again) |
| `303` | The message left |
| `422` | A field is missing or wrong, the text of the consent changed since the page was shown, or the protection held the submission |
| `503` | The mail transport refused the message, or is past the limit of its own rate limiter, with a `Retry-After` of the seconds until the limiter allows another: the form stays filled and asks to try again; the refusal is logged, never the message |

## The form

`ContactFormType`, to a `ContactMessage`:

| Field | Checked |
|---|---|
| `name` | required, 100 characters at most |
| `email` | required, an address by RFC 5322 without warnings, as Symfony Mime writes it in `Reply-To`, 254 characters at most |
| `subject` | optional, 150 characters at most |
| `message` | required, 10 to 5000 characters |
| `consent` | optional, a box never ticked in advance, with `consent.text` |

It carries `phil/spam-protection-bundle`'s protection, scope `contact_form`, its subject and message read by the
content rules: a held submission gets the protection's one error, which never says why.

## Asking for a consent

Writing to the site does not let the site send offers. A site that wants to asks for it apart, with `consent.text`:

```yaml
# config/packages/phil_contact_form.yaml
phil_contact_form:
    consent:
        text: contact.offers
        version: '2026-12'

# translations/messages.en.yaml
contact.offers: 'I agree to receive the offers of Example Inc., 1 Main Street, Montréal QC H2X 1Y4, hello@example.com. I may withdraw my consent at any time.'
```

The box is neither ticked in advance nor required: a message leaves without it. The text says who asks, at which mailing
address and by what means to reach them, for what, and that the consent may be withdrawn, as Canada's anti-spam law asks
(CASL, s. 10). It is escaped: it is no HTML.

The value of the box is the fingerprint of its text and version. When either changed since the page was shown, the form
asks again. Render the box with the form: one written by hand with `value="1"` is refused, and a functional test reads
the value in the page.

A ticked box leaves a `ConsentProof` in `ContactMessage::$consent`: the text shown, in the visitor's language, the
version of the form, the address of the page without its query, and the instant. The email carries it to the recipients.
**The bundle keeps nothing**: keep that email for at least three years after the consent is withdrawn, since the proof
falls on the sender (s. 13), or record the `ConsentProof` from a controller of the application.

## The templates

`@PhilContactForm/contact.html.twig` is a page of its own. An application gives its own with the key `template`,
extending its layout and including the form:

```twig
{% extends 'base.html.twig' %}
{% block body %}
    <h1>{{ 'contact_form.title'|trans({}, 'phil_contact_form') }}</h1>
    {% include '@PhilContactForm/_form.html.twig' %}
{% endblock %}
```

`_form.html.twig` says when the message left or failed, and renders the form. Labels are in the `phil_contact_form`
translation domain.

## CSRF protection

When the application protects its forms from CSRF, this one's token is **stateless**: the bundle gives it an identifier
of its own, `phil_contact_form`, and adds it to `framework.csrf_protection.stateless_token_ids`. The page starts no
session and sets no cookie. The `token_id` the application sets for its forms does not reach the form types of a bundle,
which is why the bundle names its own.

Keep the page out of any HTTP cache all the same: it carries the token of `phil/spam-protection-bundle`, which is
accepted once. Served from a cache, it gives everyone the same token, and only the first person to send the form gets
through. Symfony answers with `Cache-Control: no-cache, private` as long as the application sets nothing else.

Symfony then accepts a submission by where it comes from: `Sec-Fetch-Site: same-origin`, else an `Origin` or `Referer`
of the site; the `csrf-protection` Stimulus controller of its recipe adds a random token sent twice, for browsers that
send none of them. What gets a legitimate form refused, or loses the benefit:

| Trap | What happens | What to do |
|---|---|---|
| Another `csrf_token_id` given to the form, absent from `stateless_token_ids` | The token goes back to the session: the page starts one, and a cached page carries someone else's token | List every identifier the application's forms use |
| A reverse proxy that does not say the scheme or the host | A browser without `Sec-Fetch-Site` is refused: its `Origin` is `https://…`, and the application believes it is `http://…` | Send the `X-Forwarded-*` headers and set `framework.trusted_proxies` |
| A form on `www.example.com` that posts to `example.com` | `same-site` is not `same-origin`: refused, on purpose, since a subdomain may be in other hands | Serve the page and its action from one origin |
| `Referrer-Policy: no-referrer` | The browser sends `Origin: null`; one without `Sec-Fetch-Site` is refused unless the controller runs | `same-origin` or `strict-origin-when-cross-origin` |
| `check_header: true` | The token must also come in a header, which only JavaScript sends once the controller has run | Leave it `false` for forms sent without JavaScript |
| A form written by hand, or `render_rest: false` without `form._token` | No token: refused | Render the form with `_form.html.twig`, or end it with `form_end` |
| A functional test that posts without having loaded the page | No origin at all: refused | Send `HTTP_SEC_FETCH_SITE: same-origin` |

In a session where the token sent twice was once accepted, Symfony refuses a later request that lacks it: a controller
that loads on some pages only makes the others fail. The refusal is an error of the whole form, at its top, and the
reason is in the log, never on the page.
