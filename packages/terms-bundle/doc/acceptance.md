# Acceptance

## What a member has to accept

For each required policy, in the order of the configuration, a member has to accept the version in force when they
have not accepted the version required or a later one — or when the policy is renewed and their latest such
acceptance is older than its days. `AcceptanceChecker::pending()` gives those versions.

## The gate

`AcceptanceGate` listens to `kernel.request` after the firewall. For a signed-in member with a version to accept:

- a page is answered `303 See Other` to the acceptance page, `?target=` the address they asked for, except for a form
  sent, which no redirection can send again;
- an API is answered `403` with an RFC 9457 problem as `application/problem+json`:

```json
{
    "type": "about:blank",
    "title": "Terms to accept",
    "status": 403,
    "detail": "A version of the terms awaits your acceptance.",
    "accept": "/terms/accept",
    "pending": [{"policy": "terms", "version": 3, "url": "/terms/terms/v3"}]
}
```

A request is an API's when its path is under one of `gate.api_paths`, its format is JSON, or its first acceptable type
is JSON. The answer carries `Vary: Accept`, so that a cache keeps the two forms apart. A visitor, a sub-request, the
bundle's own routes (`phil_terms_*`), `gate.exempt_routes` and the paths under `gate.exempt_paths` pass: the assets of
the page and a health check belong there. So do, without a setting, the pages of `phil/privacy-bundle`
(`AcceptanceGate::PRIVACY_ROUTES`): whoever refuses a new version can still take their data away and ask for their
erasure. If your site deletes an account by a page of its own, list its route in `gate.exempt_routes`. The logout of the
firewall passes without a setting, since the firewall answers before the gate.

An administrator who acts as a member, with the `switch_user` of the firewall, passes too, and the acceptance page is
denied to them: an acceptance binds the person who gives it. Code of yours that calls `Terms::accept()` checks the same.

Each request reads the versions of each policy once, then asks the store one question per required policy, on the
index of the member, the policy and the version.

### With a second factor

The gate runs at the priority 5, after the firewall and after the second factor of `phil/identity-provider-bundle`. A
member who owes both gives the second factor first, accepts the terms next, then reaches the page they asked for —
the authorization a client of OpenID Connect waits for included. Until both are done, nothing else of the site opens. The
gate lets through, by their exact names (`AcceptanceGate::SIGN_IN_ROUTES`), the challenge, its code, the sign-in with a
passkey and the logout a client of OpenID Connect asks for.

The page where a member adds a second factor stays behind the terms. When a listener of the application makes every
member add one, or go through another step — an age, a consent, a new password —, the two must not send the member to
each other. Give that listener a priority above 5 and list the routes of its step in `gate.exempt_routes`:

```yaml
# config/packages/phil_terms.yaml
phil_terms:
    gate:
        exempt_routes: [phil_identity_provider_totp, phil_identity_provider_totp_confirm]
```

The same goes for another package of second factor, whose challenge and code are listed there.

## The acceptance page

`phil_terms_accept` shows the text of each version to accept, each with its own checkbox, never ticked in advance, and a
permanent link to the version. The form is taken only when every box is ticked for the version shown: a version
published meanwhile is shown again, with a `422`, rather than taken as accepted. So are the texts when the language of
the site changed since the page was shown, so that the proof names the text that was read: a copy of `accept.html.twig`
keeps the hidden field `locale`. Each acceptance is kept with the channel `form`, then the member goes back to `target`
— a path of the site only, `/` for anything else. A visitor is denied. The form carries a CSRF token of id `phil_terms`;
a form without a valid one is refused with a `400`.

## The signup form

```php
$builder = $this->createFormBuilder($member, ['terms_acceptance' => true]);    // every required policy
$builder = $this->createFormBuilder($member, ['terms_acceptance' => ['terms', 'code_of_conduct']]);
```

Each policy with a version in force adds an unmapped checkbox `phil_terms_accept_<policy>`, never ticked in advance,
labelled `signup.accept`, and the number of the version shown in a hidden field `phil_terms_version_<policy>`. The
form is valid only when each box is ticked and the version shown is still the one in force. Once the member exists:

```php
use Phil\TermsBundle\Infrastructure\Form\SignupAcceptances;

if ($form->isSubmitted() && $form->isValid()) {
    $member = $members->register($form->getData());
    $signupAcceptances->record($form, $member->id, $request->getClientIp(), $request->getLocale());
}
```

## From code

```php
use Phil\TermsBundle\Domain\AcceptanceChannel;

$terms->accept($memberId, 'terms', 3, AcceptanceChannel::Api, $request->getClientIp(), $request->getLocale());
```

An acceptance is of the version in force or of a later one already published; a version a later one replaced is
refused with the reason `superseded_version`. `Terms` dispatches `TermsAccepted` — identifiers only — on the event
dispatcher.

## Proving the text accepted

Each acceptance keeps two things beside the version number:

| Field | Column | What |
|---|---|---|
| `locale` | `locale` | The locale whose text the member was shown: the locale given to `accept()` when the version has its text, else `default_locale`, else the first locale of the version |
| `textSha256` | `text_sha256` | The SHA-256, as 64 lowercase hexadecimal digits, of the HTML `PolicyTexts::toHtml()` renders from that text |

The acceptance page gives `accept()` the locale of the request, whose text it showed; the signup form and a call from
code give it the same way. Without a locale, the text of `default_locale` is the one recorded. A version is never
changed once published, so the version number already names the texts; the locale says which of them was read, and
the SHA-256 says which HTML the site rendered from it.

To prove what a member accepted:

1. Read the member's acceptances — `AcceptanceRepository::ofMember()`, or the export of `phil/privacy-bundle`.
2. Find the version — `VersionCatalog::find($acceptance->policy, $acceptance->version)` — and its text in
   `$acceptance->locale`: that is the text accepted.
3. Check the proof with `Terms::textMatches($acceptance)`: `true` when the HTML of that text renders, today, to the
   SHA-256 kept, `false` when it does not or the version is gone, `null` for an acceptance recorded without a proof.

```php
$acceptance = $acceptances->ofMember($memberId)[0];

if (true === $terms->textMatches($acceptance)) {
    $text = $catalog->find($acceptance->policy, $acceptance->version)?->text($acceptance->locale, $acceptance->locale);
}
```

`false` on a version still in the store means the rendering changed — a new `phil/ujo` that renders a UJO (Universal
JSON Output) document differently, or another `PolicyTexts` service —, not that the text did: the text of the version
is kept as it was published. Keep the HTML of the past renderings outside the site when a dispute may need them, or
render the text with the version of the renderer that was in use on the day of the acceptance, whose SHA-256 then
matches.
