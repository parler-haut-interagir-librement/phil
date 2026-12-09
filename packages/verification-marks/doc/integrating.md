# Integrating a feature

## Confirming a site

The profile form takes the address of the account's site. The application fetches the page with its own HTTP client,
which follows redirects and refuses private networks, then hands it over:

```php
$author = new SubjectRef('author', $authorId);
$page = $httpClient->request('GET', $siteUrl, ['max_redirects' => 3])->getContent();

try {
    $mark = $marks->confirmLink($author, $profileUrl, $siteUrl, $page);
} catch (ProofNotFound) {
    // Tell the author to add <a rel="me" href="…their profile…"> to the site, then try again.
}
```

The profile address is the one the site links to, as the application serves it. Pass the address the page was
finally served from, after redirects, as the site address: relative links are resolved against it.

## Confirming a domain

```php
$challenge = $marks->startDomainProof($organization, 'city.example');

$challenge->proof->recordName();    // _verification-mark.city.example
$challenge->proof->value();         // verification-mark=<token>, for the TXT record or the file
$challenge->proof->wellKnownUrl();  // https://city.example/.well-known/verification-mark.txt
$challenge->expiresAt;              // seven days from now
```

Once the organization has published the value, the application reads the TXT records, the file, or both, and asks for
the check:

```php
$records = array_column(dns_get_record($challenge->proof->recordName(), DNS_TXT) ?: [], 'txt');
$body = $httpClient->request('GET', $challenge->proof->wellKnownUrl())->getContent(false);

$mark = $marks->confirmDomain($organization, 'city.example', $records, $body);
```

`Exception\ChallengeNotFound` means no challenge is pending or it expired: start a new one. `Exception\ProofNotFound`
means neither the records nor the file hold the value yet; DNS may take a while to answer the new record.

## Granting and recognizing

```php
$marks->grant('editor-1', $author, 'Author of the book');
$marks->recognizeMember('press-officer', $journalist, new SubjectRef('organization', 'city'));
```

A refusal of the policy is `Exception\NotAllowed`, without a reason.

## Robots

An account declared automated by its owner, the application acting on its behalf, or by a verifier:

```php
$marks->declareAutomated($account);              // the owner ticked "this account is a robot"
$marks->declareAutomated($account, 'editor-1');  // a verifier marked it

$marks->isAutomated($account);                   // to show "automated account" beside its name
$marks->subjectsWith(Kind::Automated, 1000);     // to leave the robots out of a list, a page at a time
```

## Checking again

A scheduled task reads the links and domains not checked for a while, fetches them again, and rechecks each:

```php
foreach ($marks->dueForRecheck($clock->now()->modify('-30 days'), 100) as $mark) {
    if (Kind::Link === $mark->kind) {
        $marks->recheckLink($mark->id, $httpClient->request('GET', $mark->claim)->getContent(false));
    } else {
        $proof = $marks->domainProofOf($mark->id);
        $records = array_column(dns_get_record($proof->recordName(), DNS_TXT) ?: [], 'txt');
        $marks->recheckDomain($mark->id, $records, $httpClient->request('GET', $proof->wellKnownUrl())->getContent(false));
    }
}
```

A proof found refreshes the mark's check; a proof lost revokes the mark, and `Event\MarkRevoked` lets the application
tell the account. An unreachable site is an error of the HTTP client: catch it and try again on the next run rather
than revoke the mark at the first failure.

## Showing a mark

`marksOf()` gives the standing marks of an account, in the order they were issued. Show each with what it proves, who
gave it and when, never "verified" alone:

```php
foreach ($marks->marksOf($author) as $mark) {
    $label = match ($mark->kind) {
        Kind::Link => 'Site confirmed: '.$mark->claim,
        Kind::Domain => 'Domain confirmed: '.$mark->claim,
        Kind::Granted => $mark->claim.', confirmed by '.($mark->issuer ?? 'a former verifier'),
        Kind::Membership => 'Member of '.$organizations->name(SubjectRef::fromKey($mark->claim)),
        Kind::Automated => 'Automated account',
    };
}
```

`historyOf()` gives every mark, revoked ones included, for an administration page or the account itself.

## A member's data and erasure

- `exportOf($member)` gives the marks the member issued or revoked, for the export of their data; `historyOf()` gives
  the marks of an account they own. `Mark::toArray()` gives each as plain values.
- `forgetSubject($account)` removes every mark and pending challenge of an account that is deleted.
- `forgetMember($member)` takes a deleted member's name off the marks they issued or revoked: the marks stay, their
  issuer or revoker null.
