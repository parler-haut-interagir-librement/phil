# Pages

The pages are plain HTML forms that work without JavaScript, rendered with Twig inside the layout the application
chooses. Each form carries a CSRF token of the id `phil_ownership_transfer`; a form whose token is not the bundle's is
refused with a 403 and changes nothing.

## Routes

Under the prefix the application gives them, `/transfers` in the Flex recipe:

| Route | Path | Method | Who |
|---|---|---|---|
| `phil_ownership_transfer_index` | `/` | `GET` | Any member signed in: the offers waiting for their answer, and those they made |
| `phil_ownership_transfer_show` | `/offer/{transfer}` | `GET` | The author, the recipient, or the administrator who settled it |
| `phil_ownership_transfer_accept` | `/offer/{transfer}/accept` | `POST` | The recipient |
| `phil_ownership_transfer_decline` | `/offer/{transfer}/decline` | `POST` | The recipient |
| `phil_ownership_transfer_cancel` | `/offer/{transfer}/cancel` | `POST` | The author alone |
| `phil_ownership_transfer_resource` | `/resource/{type}/{id}` | `GET` | The owner, in sudo mode: the offer waiting, the offer form, the history |
| `phil_ownership_transfer_offer` | `/resource/{type}/{id}` | `POST` | The owner, in sudo mode |
| `phil_ownership_transfer_force_form` | `/resource/{type}/{id}/force` | `GET` | An administrator the policy names, in sudo mode |
| `phil_ownership_transfer_force` | `/resource/{type}/{id}/force` | `POST` | An administrator the policy names, in sudo mode |

A resource is addressed by its type and its identifier, as phil/ownership-transfer takes them; an identifier holding a
slash has no page. An offer the member neither made nor received answers 404, as one that does not exist, so that the
pages never tell who offers what to whom; a resource the member does not own is refused as Symfony Security refuses.

## The sudo mode

The page of a resource, the offer, the force form and the forced transfer ask Symfony Security for
`IS_AUTHENTICATED_RECENTLY`, or `IS_AUTHENTICATED_VERY_RECENTLY` when `reauthentication` says so. A member whose
sign-in is older than the firewall allows is refused with the votes of the decision on the exception: Symfony's
exception listener reads them and starts a re-authentication through the firewall's entry point, then brings the
member back to the page, its request being a `GET`. A form posted from a stale session sends the member to prove
themselves again and back to the page of the resource, where they send it once more.

How recent is recent is the firewall's setting; what proves it is the authenticator's. Accepting, declining and
cancelling only need a member signed in: an offer is never imposed, and each answer can be given again.

## Refusals

A form the library refuses comes back with the form, a message announced to screen readers, and its status:

| Refusal | Status | Message key |
|---|---|---|
| The token is not the bundle's | 403 | `refused.untrusted` |
| The directory knows no member by the name typed | 422 | `refused.unknown_recipient` |
| The recipient already owns the resource | 422 | `refused.to_self` |
| A malformed member, role or reason, or a role the policy refuses | 422 | `refused.invalid` |
| The policy refuses the recipient | 422 | `refused.recipient` |
| On acceptance, the role promised to the owner is no longer allowed | 422 | `refused.role` |
| The resource is already offered to someone | 409 | `refused.pending` |
| The recipient has fifty offers waiting | 409 | `refused.offer_limit` |
| The offer no longer waits: answered, cancelled or expired | 409 | `refused.not_pending` |

A second offer on a resource already offered is refused rather than replacing the first: its owner cancels that offer
before making another. The offer of a former owner does not count: the page leaves it out, and the new owner's offer
cancels it.

## Layout and translations

The pages extend `@PhilOwnershipTransfer/layout.html.twig`, a whole HTML page, unless `layout` names the application's
template, which defines the blocks `title` and `content`. The markup takes the classes of the PHIL UX kit (`isStack`,
`isBadge`) and its `data-slot="alert"`, and loads no script.

The messages are in the domain `phil_ownership_transfer`, in English and in French. A role the application adds to
`kept_roles` is shown through the key `role.<name>` of that domain, which the application translates.
