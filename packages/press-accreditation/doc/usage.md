# Usage

A `PressDesk` holds the accreditations of one event. It is always valid: every change returns a new desk, or throws
`InvalidAccreditation` with the place of the part that breaks a rule, such as `requests[3]`. A decision the state of a
request does not allow throws `RefusedTransition`; a decision about a person without a request throws
`UnknownApplicant`.

## The policy

`AccreditationPolicy` sets what the desk accredits and asks: the roles, every role by default; how many links to
published work an applicant shows, 0 to 5, one by default; the last day to ask, read where it was given; and the places
of a role, by its value.

```php
$policy = new AccreditationPolicy([Role::Reporter, Role::Photographer], minProofs: 2, closesOn: new DateTimeImmutable('2027-05-31'), capacity: ['photographer' => 12]);
```

`withPolicy()` changes it for the requests to come; the requests already made stay as they are.

## Requests

```php
$desk = $desk->submit('u-104', 'Ana Silva', 'Le Devoir', Role::Photographer, [Medium::Online], ['https://www.ledevoir.com/culture/123', 'https://www.ledevoir.com/culture/124'], $now);
```

A person is named by the application's opaque id, and by the name for their badge. The outlet and the name are texts on
one line, 150 and 100 characters at most. Each link is read by phil/url and kept in its normal form, so the same page
given twice is refused. A person has one request; once they cancel it, they may ask again.

## Decisions

```php
$desk = $desk->approve('u-104', 'staff-7', $now);
$desk = $desk->refuse('u-205', 'staff-7', Reason::NoProofOfPublication, $now);
$desk = $desk->withdraw('u-104', 'staff-9', Reason::BadgeMisuse, $now);
$desk = $desk->cancel('u-306', $now);
```

Only a pending request is approved or refused; only an approved one is withdrawn; the applicant cancels a pending
request or an accreditation, and a cancellation is final. A refusal or a withdrawal gives its reason, from a closed
list the applicant is told. Each change adds a `Step` to the request: the status it reached, when, to the second with
its offset, and which reviewer decided it; a step never comes before the one it follows.

An approval gives the next badge number, never given twice, even after a request is erased. A role with places is
accredited up to them: a cancellation or a withdrawal frees a place.

## Appeals

```php
$desk = $desk->appeal('u-205', ['https://example.com/portfolio'], $now);
```

A refusal or a withdrawal is appealed once, after the last day to ask too, with as many links as the policy asks. The
request is pending again, and is decided by another reviewer than the one appealed. An accreditation withdrawn then
approved on appeal gets its badge back.

## Reading the desk

| Method | What it gives |
|---|---|
| `reviewQueue()` | The pending requests, with their links, the longest waiting first. |
| `badges()` | One `Badge` per accredited person, by number: name, outlet, role. |
| `hasAccess()` | Whether a person is accredited now: what opens the press kit and the press areas. |
| `counts()` | How many requests stand at each status. |
| `request()` | A person's request and its trail. |

## Coverage

```php
$desk = $desk->withCoverage('u-104', 'https://www.ledevoir.com/culture/456', Medium::Online);
```

An accredited person adds what their outlet published; the coverage names the outlet, never the person. The same link
again replaces it; `withoutCoverage()` removes one. A desk holds 2 000 requests and 2 000 pieces of coverage at most.

## Storage

`PressDeskJson::encode()` writes the desk as JSON, for one column; `decode()` reads it back strictly, refusing an
unknown key, a wrong type or a broken rule with its place. A stored desk is 32 MiB at most, refused before it is read.
