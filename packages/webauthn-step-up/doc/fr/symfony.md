<!-- phil-dev source-sha256=2f1be6f9c84a01a604b008796f66026b8bb1f363b93934eb19ba7d2bb9777505 -->
# Le mode sudo de Symfony

Symfony 8.2 permet à un voteur de refuser un attribut en demandant une nouvelle authentification, et inscrit sur le
jeton quelles méthodes d'authentification la personne a prouvées, et quand. Le paquet se branche sur les deux.

## Le voteur

`Symfony\PasskeyConfirmationVoter` décide `PASSKEY_CONFIRMED` sur un sujet `SensitiveAction`. Il accorde l'attribut
quand la personne connectée a confirmé cette action, avec ces paramètres, assez récemment pour son `maxAge`. Sinon, il
le refuse et appelle `Vote::requestReAuthentication()`, pour que le pare-feu lance son `re_authentication_entry_point`
au lieu de répondre 403. Il s'abstient sur tout autre attribut ou sujet.

```php
use Phil\WebauthnStepUp\SensitiveAction;
use Phil\WebauthnStepUp\Symfony\PasskeyConfirmationVoter;

$action = new SensitiveAction('account.email', ['address' => $address], 300);
$this->denyAccessUnlessGranted(PasskeyConfirmationVoter::ATTRIBUTE, $action);
```

Le voteur ne fait que lire : une action confirmée à chaque fois est encore consommée par `StepUp::spend()` dans le
contrôleur, comme le montre [Confirmer une action](confirmation.md).

## Le point d'entrée de nouvelle authentification

Le `re_authentication_entry_point` du pare-feu reçoit la requête et le jeton. Pour `PASSKEY_CONFIRMED`, il envoie la
personne à la page de confirmation de l'application, qui sait quelle action elle confirme :

```php
use Phil\WebauthnStepUp\Symfony\PasskeyConfirmationVoter;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\EntryPoint\ReAuthenticationEntryPointInterface;

final readonly class ConfirmationEntryPoint implements ReAuthenticationEntryPointInterface
{
    public function startReAuthentication(Request $request, TokenInterface $token): Response
    {
        if (PasskeyConfirmationVoter::ATTRIBUTE === $request->attributes->get(SecurityRequestAttributes::RE_AUTHENTICATION_ATTRIBUTE)) {
            return new RedirectResponse($this->urls->generate('confirm_action', ['back' => $request->getRequestUri()]));
        }

        return new RedirectResponse($this->urls->generate('login'));
    }
}
```

```yaml
security:
    firewalls:
        main:
            re_authentication_entry_point: App\Security\ConfirmationEntryPoint
```

## Les preuves du jeton

Après une confirmation, `Symfony\AuthenticationProofs::record()` l'ajoute aux preuves d'authentification du jeton :

```php
use Phil\WebauthnStepUp\Symfony\AuthenticationProofs;

$confirmation = $stepUp->confirm($user, $action, $request->getContent());
AuthenticationProofs::record($tokenStorage->getToken(), $confirmation);
```

Il inscrit les méthodes de la RFC 8176 qu'une clé d'accès avec vérification de l'utilisateur prouve : une clé
détenue, `hwk`, ou `swk` pour une clé d'accès synchronisée entre appareils ; la présence de l'utilisateur, `user` ;
et deux facteurs, `mfa`, la clé et la vérification. Les preuves que le jeton tient déjà restent, l'heure la plus
récente l'emportant. `IS_AUTHENTICATED_RECENTLY` et `IS_AUTHENTICATED_VERY_RECENTLY` tiennent alors pour tout le site,
comme un mode sudo, jusqu'à la fin de leurs durées. Symfony garde le jeton dans la session à la fin de la requête. Un
jeton sans `setAuthenticationProofs()`, que Symfony n'exige qu'à partir de la 9.0, ne garde rien : `record()` rend
`false`.

Ce paquet et `phil/identity-provider-bundle` suivent une seule règle, `VerifiedAssertion::keyMethod()` de la
bibliothèque commune `phil/webauthn` : `swk` pour une clé d'accès synchronisée, `hwk` pour une clé que son seul
authentificateur détient, comme la RFC 8176 les distingue par l'indicateur de sauvegarde de l'authentificateur. Tous
deux comptent l'une et l'autre parmi les preuves fortes, et tous deux inscrivent `mfa` pour une clé d'accès vérifiée,
ce que leurs voteurs cherchent.

Les deux niveaux s'emploient ensemble : le mode sudo pour les pages du compte, `PASSKEY_CONFIRMED` pour les actions à
confirmer une par une.

## Le magasin de session

`Symfony\SessionStore` garde les défis et les confirmations dans la session de la requête courante. Ils finissent
avec la session, à la déconnexion entre autres, et ne servent jamais dans un autre navigateur. La session garde les 32
derniers défis et les 32 dernières confirmations, les plus anciens oubliés d'abord ; ses clés sont des condensés, elle
ne garde donc aucune action en clair.

Chaque requête travaille sur une copie de la session, réécrite à sa fin. Deux requêtes simultanées qui consomment la
même confirmation la voient toutes deux, à moins que le gestionnaire de session ne verrouille la session le temps
d'une requête : le gestionnaire natif de fichiers de PHP et `PdoSessionHandler`, par défaut, le font ;
`RedisSessionHandler` et `MemcachedSessionHandler`, non.

## Le magasin verrouillé

`Symfony\LockedStore` place un magasin partagé par tous les serveurs, sur un cache ou une base de données, sous un
verrou symfony/lock par personne et par action. De deux requêtes qui consomment la même confirmation au même moment,
la seconde attend, puis la trouve partie ; de même pour un défi auquel on répond deux fois. Les écritures prennent le
verrou aussi ; les lectures, non. Chaque verrou vit 30 secondes au plus si son processus meurt en le tenant.

Ici, `App\Security\StepUpStore` est le magasin de l'application, sur son cache ou sa base de données :

```yaml
services:
    App\Security\StepUpStore: ~
    Phil\WebauthnStepUp\Symfony\LockedStore:
        arguments:
            $challenges: '@App\Security\StepUpStore'
            $confirmations: '@App\Security\StepUpStore'
            $locks: '@lock.factory'
    Phil\WebauthnStepUp\Contract\ChallengeStore: '@Phil\WebauthnStepUp\Symfony\LockedStore'
    Phil\WebauthnStepUp\Contract\ConfirmationStore: '@Phil\WebauthnStepUp\Symfony\LockedStore'
```

Il demande `symfony/lock`, que le paquet suggère, et un magasin de verrous que tous les serveurs joignent, comme Redis
ou la base de données ; un `FlockStore` ne sert qu'un serveur. Sur la session, le verrou n'ajoute rien : chaque requête
lit sa propre copie.
