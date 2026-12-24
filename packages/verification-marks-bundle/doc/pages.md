# Pages

The pages are plain HTML forms that work without JavaScript, rendered with Twig inside the layout the application
chooses. Each form carries a CSRF token of the id `phil_verification_marks`; a form whose token is not the bundle's is
refused with a 403 and changes nothing. Each form that succeeds answers with a 303 to its page, so that reloading it
posts nothing again.

## Routes

Under the prefix the application gives them, `/verification` in the Flex recipe:

| Route | Path | Method | Who |
|---|---|---|---|
| `phil_verification_marks_index` | `/` | `GET` | Any member signed in: their marks and the forms to add one |
| `phil_verification_marks_link` | `/link` | `POST` | The member, with the address of a page of their site |
| `phil_verification_marks_domain` | `/domain` | `POST` | The member, with a domain: starts its challenge |
| `phil_verification_marks_domain_show` | `/domain/{domain}` | `GET` | The member whose challenge waits: the value, the record and the file |
| `phil_verification_marks_domain_confirm` | `/domain/{domain}/confirm` | `POST` | The member whose challenge waits |
| `phil_verification_marks_automated` | `/automated` | `POST` | The member, for their own account |
| `phil_verification_marks_revoke` | `/mark/{mark}/revoke` | `POST` | The member, for one of their standing marks, with an optional reason |
| `phil_verification_marks_verify` | `/verify` | `GET` | Any member signed in; the policy decides on each form |
| `phil_verification_marks_grant` | `/verify/grant` | `POST` | A verifier: a member and a precise statement |
| `phil_verification_marks_recognize` | `/verify/recognize` | `POST` | A spokesperson: a member and the organization's key |
| `phil_verification_marks_verify_revoke` | `/verify/revoke` | `POST` | The verifier or spokesperson the policy lets revoke that mark, with a reason |

A domain is addressed in its ASCII form, as the library keeps it. A challenge or a mark that is not the member's answers
404, as one that does not exist, so that the pages never tell who proves what. A member whose identifier the library
refuses, such as an email address, is sent to sign in as a visitor is.

## A recent sign-in to grant and revoke

A mark a verifier grants or revokes speaks for the application. The three forms of `/verify` — grant, recognize,
revoke — need a sign-in of the last two hours, Symfony's `IS_AUTHENTICATED_RECENTLY`, whose window is
`security.recent_authentication_lifetime` (7200 seconds by default). A session left open longer, or a member only
remembered by a cookie, is refused before the form is read, and nothing changes: the firewall sends the member to sign
in again when its entry point can, as `form_login` does, else answers 403. The page itself, and the member's own forms,
need no more than a sign-in.

## Refusals

A form the library refuses comes back with the form, a message announced to screen readers, and its status:

| Refusal | Status | Message key |
|---|---|---|
| The token is not the bundle's | 403 | `refused.untrusted` |
| The proof is not on the page, in the records or in the file | 422 | `refused.proof_not_found` |
| The site or the domain could not be read | 422 | `refused.unreachable` |
| A malformed address, domain, statement, organization or reason | 422 | `refused.invalid` |
| The directory knows no member by the name typed | 422 | `refused.unknown_member` |
| The challenge of the domain is gone or expired | 409 | `refused.challenge` |
| The account holds fifty standing marks | 409 | `refused.limit` |
| The same mark was given by another request at that instant | 409 | `refused.exists` |
| The policy refuses the verifier or the spokesperson | 403 | `refused.not_allowed` |
| The mark to revoke is not standing | 404 | `refused.mark_not_found` |

## The marks in any template

Two Twig functions, registered whenever Twig is, show a subject's marks beside their name:

```twig
{{ include('@PhilVerificationMarks/_marks.html.twig', {marks: verification_marks('member', author.id)}) }}
{% if is_automated_account('member', author.id) %}<span class="isBadge">bot</span>{% endif %}
```

`verification_marks()` gives the standing marks in the order they were issued; a subject the library refuses holds none
rather than breaking the page. The template `_marks.html.twig` writes one line per mark — the site with
`rel="me nofollow noopener"`, the domain, the statement and who confirmed it, the organization, the automated
account — with the date since when. A verifier the library forgot is shown as a former verifier.

`verification_mark_organization()` gives the name of the organization of a membership mark, from its key: the name
`OrganizationNamesInterface` gives, else the key, `organization:o1`. With phil/organizations-bundle registered, the
organizations of its store are named, archived ones too.

## Layout and translations

The pages extend `@PhilVerificationMarks/layout.html.twig`, a whole HTML page, unless `layout` names the application's
template, which defines the blocks `title` and `content`. The markup takes the classes of the PHIL UX kit (`isStack`,
`isBadge`) and its `data-slot="alert"`, and loads no script.

The messages are in the domain `phil_verification_marks`, in English and in French. An application that shows the marks
its own way replaces `_marks.html.twig` at `templates/bundles/PhilVerificationMarksBundle/_marks.html.twig`: the pages
include it too, so they show the application's version.
