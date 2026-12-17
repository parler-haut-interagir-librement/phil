<!-- phil-dev source-sha256=5982ed025d18b0241e9b5ec5a413fc5d823d8e2802294a73bdec9cc6a2043ee9 -->
# Ko-fi

Ko-fi n'a aucune API pour lister les soutiens, et son webhook ne parle que des paiements : jamais d'une annulation, ni
du prochain paiement. L'adaptateur lit donc chaque paiement d'abonnement comme un mois payé, et ne promet rien après.

## Un paiement

`KofiPayment` lit le document JSON que Ko-fi envoie dans le champ `data` de son webhook.

| `type` | Lu comme |
|---|---|
| `Subscription` | Une adhésion `Cancelled` dont la période payée dure un mois à partir de `timestamp` |
| `Donation`, `Commission`, `Shop Order`, tout autre | Aucune adhésion : null |

Un mois ajouté au 31 finit le dernier jour d'un mois plus court. Le paiement mensuel suivant prolonge les droits d'un
autre mois ; sans lui, ils prennent fin d'eux-mêmes. Un paiement reçu après son mois n'accorde rien, si bien qu'un
vieux corps rejoué n'ouvre jamais un droit sans fin.

L'état est `Cancelled` plutôt que `Active` à dessein : une adhésion active dont la fin est passée garde ses droits
ouverts, comme Patreon le fait pendant qu'il réessaie un paiement, ce que Ko-fi n'annonce jamais.

## Le membre

Ko-fi ne nomme un soutien que par son adresse courriel. Qui il est, l'application le dit par le port
`Contract\EmailMembers`, donné à `KofiWebhook` ou à `KofiPayment::fromJson()` : son `memberId()` donne l'identifiant de
membre d'une adresse. L'adresse d'un paiement n'est que la parole du soutien : faites-la correspondre à une adresse que
le compte a confirmée, jamais à une adresse non confirmée, sinon n'importe qui pourrait payer sous l'adresse d'un autre
compte et lui donner des droits. L'identifiant de membre ne doit pas contenir l'adresse en clair, puisque le magasin le
garde.

```php
use Phil\ExternalEntitlements\Contract\EmailMembers;
use Phil\ExternalEntitlements\HashedEmailMembers;

final readonly class ConfirmedAccounts implements EmailMembers
{
    public function __construct(private UserRepository $users)
    {
    }

    public function memberId(string $email): string
    {
        return $this->users->findOneByConfirmedEmail($email)?->getId()
            ?? new HashedEmailMembers()->memberId($email);
    }
}

$membership = new KofiWebhook($verificationToken, members: new ConfirmedAccounts($users))->receive($data);
```

Sans port, `HashedEmailMembers` s'applique : l'identifiant de membre est `sha256:` suivi du SHA-256 de l'adresse, sans
espaces autour et en minuscules, si bien que le magasin ne garde aucune adresse. L'application calcule le même
identifiant à partir de l'adresse confirmée de son utilisateur, avec `KofiPayment::memberId()`, pour retrouver ses
droits. Un soutien qui paie avec une autre adresse est un autre membre.

## Le niveau

Un palier de Ko-fi n'a qu'un nom. Son niveau est le nom en minuscules, chaque suite de caractères autres que les
lettres et chiffres ASCII changée en tiret, sans tiret à l'un ou l'autre bout, 191 caractères au plus : `Gold Tier`
devient `gold-tier`. `KofiPayment::level()` donne le niveau d'un nom, pour bâtir la table de fonctions. Un abonnement
sans palier, ou dont le nom n'a ni lettre ni chiffre, n'a aucun niveau et ne détient que les fonctions de tout soutien
qui paie.

## Un changement de palier

Ko-fi n'annonce un nouveau palier qu'avec le paiement de ce palier. Le changement prend effet à ce paiement : les
fonctions du nouveau palier tiennent pendant le mois qu'il paie, et celles de l'ancien palier gardent la fin du mois que
l'ancien paiement a payé, jamais prolongée par le nouveau. Les fonctions que les deux paliers accordent courent jusqu'à
la fin du nouveau mois.

## Le webhook

Ko-fi ne signe rien. Il envoie un formulaire dont le champ `data` est le document, avec le jeton de vérification
affiché à côté du webhook dans son champ `verification_token`. `KofiWebhook` compare le jeton en temps constant avant
de lire le paiement, et rejette un champ manquant, un champ qui n'est pas un objet JSON et un jeton qui ne concorde pas.

```php
use Phil\ExternalEntitlements\Exception\RejectedWebhook;
use Phil\ExternalEntitlements\Kofi\KofiWebhook;

try {
    $membership = new KofiWebhook($verificationToken)->receive($request->request->get(KofiWebhook::FIELD));
} catch (RejectedWebhook) {
    return new Response('', 403);
}
```

Quiconque a vu un corps pourrait le rejouer : recevez le webhook seulement par HTTPS. Ko-fi attend une réponse 200.
