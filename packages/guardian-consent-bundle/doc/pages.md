# Pages and messages

The routes come from `config/routes.php`, under the prefix the application gives them. Every page extends the layout
of `phil_guardian_consent.layout` and reads its text from the translation domain `phil_guardian_consent`, in English
and French.

| Route | Path | Who | What it does |
|---|---|---|---|
| `phil_guardian_consent_request` | `GET /request` | The member signed in | Shows the features, each refused until the guardian answers, and the form asking for the guardian's address. |
| `phil_guardian_consent_request_send` | `POST /request` | The member signed in | Sends the request; redirects to `/request?sent=1` with a `303`. |
| `phil_guardian_consent_open` | `GET /confirm/{token}` | The guardian, without an account | Shows the member's name, the text of `notice.url` and a box for each feature asked. |
| `phil_guardian_consent_decide` | `POST /confirm/{token}` | The guardian, without an account | Records the answer, a dated proof for each feature, and consumes the link. |
| `phil_guardian_consent_handover` | `GET /handover` | The member signed in | Once the member reaches the age of consent, shows their choices, those the guardian gave kept as they are. |
| `phil_guardian_consent_handover_save` | `POST /handover` | The member signed in | Records the member's own choices; redirects to `/handover?saved=1` with a `303`. |

## What a page answers

| Case | Status | What the page says |
|---|---|---|
| A form whose CSRF token is not the session's | `422` | The page is shown again, nothing recorded. |
| A member who is not a minor below the age of consent | `409` | No consent of a guardian is needed. |
| An address or a feature the library refuses | `422` | The page is shown again with what was typed. |
| Choices posted on a former version of the text | `422` | The page is shown again: the text has changed, to read before saving again. |
| A handover asked before the age of consent | `409` | Not yet. |
| A link unknown, already used, or of a former key | `404` | The link no longer opens. |
| A link past its lifetime | `410` | The link expired: the member asks again. |
| A link to a member who no longer needs a consent | `409` | Nothing to answer. |
| An answer the library refuses | `422` | The page is shown again. |

The guardian's pages are sealed: `Cache-Control: no-store, private`, `Referrer-Policy: no-referrer` and
`X-Robots-Tag: noindex, nofollow`, so that the link holding the token stays out of caches, of the address the browser
sends to another site, and of search engines. The guardian's form needs no CSRF token: the token of the link, a
secret only the guardian received, is its own protection.

## The emails

| Template | Sent when | To |
|---|---|---|
| `@PhilGuardianConsent/email/confirmation.html.twig` | The member asks | The guardian's address, with the link to `/confirm/{token}` |
| `@PhilGuardianConsent/email/handover.html.twig` | The sweep finds a member who reached the age of consent | The member's address, from the `MemberDirectory`; without one, asked again at each sweep |

Each template defines three blocks, `subject`, `text` and `html`. The emails go through Mailer's transports at once,
never through Messenger: a queue would keep the token of the link where anyone reading it could answer.

In a template of your own, wrap the content of the `subject` and `text` blocks in `{% autoescape false %}`; never the
`html` block. Write the expiry with `date('Y-m-d H:i T')`: `T` tells daylight saving time from standard time, the night
the clocks go back.

## The version of the text

A page names the version of the text the consent is given on. It links to it at `notice.url` when that is the current
version, or when the address holds `{version}`; a former version is otherwise named without a link, with a sentence
saying the text has changed. A `handover.html.twig` of your own posts the version it showed, `<input type="hidden"
name="notice" value="{{ notice }}">`, so that choices made on a former text are asked again.

## The templates

Override a template the Symfony way, under `templates/bundles/PhilGuardianConsentBundle/`:

| Template | Page |
|---|---|
| `layout.html.twig` | The page every page extends, without script or stylesheet of a third party |
| `request.html.twig` | The member's request |
| `handover.html.twig` | The member's own choices |
| `confirm.html.twig` | The guardian's answer |
| `answered.html.twig` | The answer recorded |
| `unavailable.html.twig` | A link that no longer opens, expired, or with nothing to answer |
| `_messages.html.twig`, `_notice.html.twig` | The refusals, and the link to the text |
