<!-- phil-dev source-sha256=ce8e5fdeaa5756b8b6df628d5f96df92077e6e7c15d886579135e54c7f43024b -->
# Invitations

Une invitation fait entrer une personne, ou plusieurs, dans une **portée** que nomme l'application — `organization:42`,
`course:intro-php`, `group/7` — : 1 à 100 lettres, chiffres, `.`, `_`, `:`, `/` ou `-`. La **personne qui invite** et
celles qui acceptent sont des identifiants stables de l'application, de 1 à 191 octets, jamais des adresses courriel.

## Inviter une adresse

```php
$issued = $invitations->invite('course:intro-php', 'member-1842', 'ada@example.org', new Grant('learner', ['cohort-2027']));

$mailer->send($address, $issued->url);   // the application sends it
$issued->invitation->id;                 // keep it to resend or revoke
```

L'adresse est lue strictement : un seul `@`, une partie locale de 1 à 64 octets, un nom de domaine public, 254 octets
au plus ; les parties locales entre guillemets, les commentaires et les adresses IP littérales sont refusés. Elle est
comparée sous une seule forme — la partie locale en minuscules, le domaine en ASCII minuscule, un domaine
internationalisé en Punycode — et n'est gardée que par son condensé à clé.

Une adresse tient une seule invitation en attente par portée : l'inviter de nouveau lève `AlreadyInvited`, dont
`invitationId` est celle qui attend, à renvoyer plutôt. Une adresse qui a accepté n'est pas invitée de nouveau dans la
même portée. Une fois une invitation terminée — expirée, déclinée ou révoquée —, l'adresse peut être invitée de nouveau.

`IssuedInvitation` tient le jeton en clair pour ce seul appel : elle le cache des dumps et n'est jamais sérialisée, pour
qu'il n'atteigne jamais un journal ni une file. Le magasin n'en garde que le condensé.

## Partager un lien

```php
$issued = $invitations->share('organization:42', 'member-1842', new Grant('member'), maxUses: 30, allowedDomains: ['school.example']);
```

Un lien partagé est accepté par au plus `maxUses` personnes, de 1 à 10 000, la valeur par défaut de la politique quand
aucune n'est donnée. Avec des domaines permis — 16 au plus —, seule une personne dont l'adresse vérifiée est sur l'un
d'eux accepte ; sans domaine, quiconque tient le lien le fait. Chaque personne compte une fois : `acceptances()` liste
qui est entré par le lien, dans l'ordre où c'est arrivé.

## Ouvrir

```php
$opened = $invitations->open($token);   // null for a malformed or unknown link
$opened->status;                        // InvitationStatus::Pending, Accepted, Full, Declined, Revoked or Expired
$opened->invitation->grant;
```

Ouvrir ne change rien : l'aperçu d'un logiciel de courriel, ou un analyseur qui suit les liens, ne dépense aucun usage.
L'état est le premier qui tient parmi révoquée, déclinée, acceptée (une invitation personnelle une fois utilisée),
complète (un lien partagé utilisé autant de fois qu'il le permet), expirée, en attente. Une invitation expire à son
échéance, à la seconde.

## Accepter

```php
$connection->transactional(function () use ($invitations, $memberships, $token, $user): void {
    $accepted = $invitations->accept($token, new Acceptor('member-2077', verifiedAddress: $user->verifiedEmail()));

    if ($accepted->isNew) {
        $memberships->add('member-2077', $accepted->invitation->scope, $accepted->grant());
    }
});
```

La personne qui accepte est le compte créé pour l'invitation, ou un compte existant, et l'adresse que l'application a
**vérifiée** pour lui : la bibliothèque la prend pour preuve. Une invitation personnelle n'est acceptée que par une
personne dont l'adresse vérifiée se condense comme l'adresse invitée ; un lien partagé à domaines permis, que par une
personne dont le domaine vérifié est l'un d'eux. Accepter deux fois n'est pas une erreur : le second appel rend la
première acceptation avec `isNew` à faux, pour que les droits ne s'appliquent qu'une fois.

Les deux étapes se font dans une seule transaction de la connexion du magasin : si l'adhésion échouait après une
acceptation déjà validée, la personne cliquerait de nouveau, trouverait `isNew` à faux et ne recevrait rien. Quand les
adhésions sont gardées ailleurs, comparez-les de temps en temps à `acceptances()` et ajoutez celles qui manquent, par un
ajout sans effet quand l'adhésion est là ; à la main, révoquez l'invitation, puis invitez de nouveau. N'ignorez pas
`isNew` à la place : une acceptation est confirmée de nouveau même après la révocation de son invitation, et un membre
retiré depuis reviendrait par le même lien.

Un refus lève `AcceptanceRefused`, dont `reason` est un `Refusal` que la page peut montrer :

| Refus | Quand |
|---|---|
| `Ended` | Le lien est inconnu, ou l'invitation est révoquée, déclinée, expirée, ou acceptée par une autre personne. |
| `Full` | Le lien partagé a servi autant de fois qu'il le permet. |
| `AddressRequired` | L'invitation demande une adresse vérifiée et aucune n'a été donnée. |
| `AddressMismatch` | L'invitation personnelle est allée à une autre adresse. |
| `DomainNotAllowed` | L'adresse vérifiée est sur un domaine que le lien partagé ne permet pas. |
| `OwnInvitation` | La personne qui invite a tenté d'accepter sa propre invitation. |

`Ended` couvre chaque cas où le lien n'ouvre plus, pour qu'un lien ne dise rien de plus d'une invitation qu'il n'ouvre
pas.

## Décliner

```php
$invitations->decline($token);
```

Une invitation personnelle en attente est déclinée par quiconque tient son lien ; elle se lit ensuite `Declined` et
n'ouvre plus à l'acceptation. Un lien partagé ne se décline pas : qui n'en veut pas l'ignore.

## Renvoyer et révoquer

```php
$issued = $invitations->resend($invitationId, 'ada@example.org');   // a personal invitation: its own address again
$issued = $invitations->resend($invitationId);                      // a shared link
$invitations->revoke($invitationId);
```

Renvoyer tire un lien neuf et une validité neuve — expirée ou non —, et l'ancien lien n'ouvre plus, n'accepte ni ne
décline plus, même dans une requête qui l'a trouvé juste avant. Une invitation
personnelle n'est renvoyée qu'à l'adresse où elle est allée, que l'appelant redonne puisque le magasin ne la garde pas ;
une invitation épuisée, révoquée ou déclinée ne se renvoie pas, ni celle renvoyée autant de fois que la politique le
permet.

Une invitation personnelle ne se renvoie pas tant que son adresse en tient une autre dans la même portée, en attente ou
acceptée : l'appel lève `AlreadyInvited`, dont `invitationId` est l'autre. Une invitation expirée compte de nouveau
parmi celles en attente de la personne qui l'a envoyée, et ne se renvoie pas au-delà de `maxPending`. Le renvoi est
borné par `maxResends`, pas par la fenêtre. Comme les comptes plus bas, la recherche par adresse est lue avant
l'écriture. Révoquer met fin à une invitation pour de bon ; l'appel rend faux quand l'invitation était déjà révoquée.

`sentBy()` liste les invitations d'une personne qui invite, les plus récentes d'abord, 100 au plus : ce que montre une
page « invitations envoyées ».

## La politique

```php
new InvitationPolicy(
    validity: 'P7D',          // ISO 8601, ninety days at the most; each call may ask its own
    maxPending: 20,           // invitations of an inviter still pending
    maxPerWindow: 50,         // invitations an inviter creates per window
    windowDuration: 'P1D',
    maxResends: 3,            // 0 to 16
    defaultSharedUses: 50,
);
```

Inviter ou partager au-delà d'une limite lève `QuotaExceeded` ; `remainingFor($inviter)` dit combien d'invitations une
personne peut encore envoyer maintenant, pour que la page le montre avant qu'elle essaie. Une invitation compte dans la
fenêtre dès sa création, révoquée ou non, pour que révoquer n'achète pas d'envois de plus. Les comptes sont lus avant
l'écriture : deux requêtes de la même personne au même instant peuvent en faire passer une au-delà de la limite, ce que
ferme un limiteur de débit sur la route quand cela compte.
