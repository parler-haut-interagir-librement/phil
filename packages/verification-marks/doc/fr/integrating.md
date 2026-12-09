<!-- phil-dev source-sha256=704ad4049f17f681b485fca56481bc52dd2bdf66815db6d5d724197a5ce0e22d -->
# Intégrer une fonctionnalité

## Confirmer un site

Le formulaire du profil prend l'adresse du site du compte. L'application récupère la page avec son propre client HTTP,
qui suit les redirections et refuse les réseaux privés, puis la transmet :

```php
$author = new SubjectRef('author', $authorId);
$page = $httpClient->request('GET', $siteUrl, ['max_redirects' => 3])->getContent();

try {
    $mark = $marks->confirmLink($author, $profileUrl, $siteUrl, $page);
} catch (ProofNotFound) {
    // Tell the author to add <a rel="me" href="…their profile…"> to the site, then try again.
}
```

L'adresse du profil est celle vers laquelle le site renvoie, telle que l'application la sert. Passez comme adresse du
site celle d'où la page a finalement été servie, après les redirections : les liens relatifs sont résolus d'après elle.

## Confirmer un domaine

```php
$challenge = $marks->startDomainProof($organization, 'city.example');

$challenge->proof->recordName();    // _verification-mark.city.example
$challenge->proof->value();         // verification-mark=<token>, for the TXT record or the file
$challenge->proof->wellKnownUrl();  // https://city.example/.well-known/verification-mark.txt
$challenge->expiresAt;              // seven days from now
```

Une fois la valeur publiée par l'organisme, l'application lit les enregistrements TXT, le fichier, ou les deux, et
demande la vérification :

```php
$records = array_column(dns_get_record($challenge->proof->recordName(), DNS_TXT) ?: [], 'txt');
$body = $httpClient->request('GET', $challenge->proof->wellKnownUrl())->getContent(false);

$mark = $marks->confirmDomain($organization, 'city.example', $records, $body);
```

`Exception\ChallengeNotFound` signifie qu'aucun défi n'est en attente ou qu'il a expiré : lancez-en un nouveau.
`Exception\ProofNotFound` signifie que ni les enregistrements ni le fichier ne contiennent encore la valeur ; le DNS
peut prendre un moment avant de répondre avec le nouvel enregistrement.

## Accorder et reconnaître

```php
$marks->grant('editor-1', $author, 'Author of the book');
$marks->recognizeMember('press-officer', $journalist, new SubjectRef('organization', 'city'));
```

Un refus de la règle donne `Exception\NotAllowed`, sans raison.

## Les robots

Un compte déclaré automatisé par son propriétaire, l'application agissant pour lui, ou par un vérificateur :

```php
$marks->declareAutomated($account);              // the owner ticked "this account is a robot"
$marks->declareAutomated($account, 'editor-1');  // a verifier marked it

$marks->isAutomated($account);                   // to show "automated account" beside its name
$marks->subjectsWith(Kind::Automated, 1000);     // to leave the robots out of a list, a page at a time
```

## Vérifier de nouveau

Une tâche planifiée lit les liens et les domaines qui n'ont pas été vérifiés depuis un moment, les récupère de nouveau
et vérifie chacun :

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

Une preuve trouvée rafraîchit la vérification de la marque ; une preuve perdue révoque la marque, et
`Event\MarkRevoked` permet à l'application de prévenir le compte. Un site injoignable est une erreur du client HTTP :
attrapez-la et réessayez au prochain passage plutôt que de révoquer la marque au premier échec.

## Montrer une marque

`marksOf()` donne les marques en vigueur d'un compte, dans l'ordre où elles ont été données. Montrez chacune avec ce
qu'elle prouve, qui l'a donnée et quand, jamais « vérifié » tout court :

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

`historyOf()` donne toutes les marques, révoquées comprises, pour une page d'administration ou pour le compte lui-même.

## Les données d'un membre et l'effacement

- `exportOf($member)` donne les marques que le membre a données ou révoquées, pour l'export de ses données ;
  `historyOf()` donne les marques d'un compte qui lui appartient. `Mark::toArray()` donne chacune en valeurs simples.
- `forgetSubject($account)` retire toutes les marques et tous les défis en attente d'un compte supprimé.
- `forgetMember($member)` retire le nom d'un membre supprimé des marques qu'il a données ou révoquées : les marques
  restent, avec un émetteur ou un révocateur null.
