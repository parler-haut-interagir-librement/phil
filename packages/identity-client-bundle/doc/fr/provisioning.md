<!-- phil-dev source-sha256=9b9b51ad6b6963a7431eff676d03b1ad99ae6c7799b1ec76983802d9d7f2e4e3 -->
# Approvisionnement

Le bundle connecte un utilisateur sur la seule revendication `sub`. L'application décide de ce que cela signifie dans
ses propres termes, par un seul port :

```php
use Phil\IdentityClientBundle\Application\Contract\UserProvisioner;
use Phil\IdentityClientBundle\Application\Identity\VerifiedIdentity;

final class AccountProvisioner implements UserProvisioner
{
    public function provision(VerifiedIdentity $identity): UserInterface
    {
        // find or create the account of ($identity->issuer, $identity->subject)
    }

    public function find(string $subject): ?UserInterface
    {
        // the account on a later request; null ends the session
    }
}
```

```yaml
services:
    Phil\IdentityClientBundle\Application\Contract\UserProvisioner: '@App\Security\AccountProvisioner'
```

Sans port à elle, l'application reçoit `StatelessUserProvisioner` : un utilisateur connu par son sujet, avec le rôle
`ROLE_USER`.

`find()` a le dernier mot sur les sessions que ce bundle a ouvertes. Symfony interroge tous les fournisseurs
d'utilisateurs de l'application, et garde la session dès que l'un d'eux trouve l'utilisateur : un fournisseur `entity`
sur la même classe garderait donc connecté un compte suspendu. `AccountCheckListener` met fin à la session malgré tout.
Pour les sessions des autres authentificateurs, activez `user_checker_on_refresh` dans le pare-feu, avec un vérificateur
d'utilisateurs qui refuse les comptes suspendus.

## L'identité

`VerifiedIdentity` porte l'émetteur, le sujet et les revendications nommées dans `claims`. Tout le reste de ce
qu'affirme le fournisseur s'arrête au bundle.

Un `email` n'apparaît que si `email_verified` vaut exactement `true`, et un `phone_number` seulement avec
`phone_number_verified`. Lier un compte existant passe donc par `verifiedEmail()`, et une adresse non vérifiée ne peut
pas atteindre le code qui la ferait correspondre. Indexez le compte sur l'émetteur et le sujet, pour que deux
fournisseurs n'en partagent jamais un.

Avec `saml` activé, les connexions des fournisseurs d'identité SAML parviennent au même port, avec l'identifiant
d'entité du fournisseur d'identité comme émetteur et `<key>|<identifier>` comme sujet ; voir [Comptes SAML](saml.md).

## Ce que garde la session

Le jeton de sécurité garde l'identifiant de session du fournisseur, la classe d'authentification, les preuves
d'authentification et le début de la session. Les jetons ne sont gardés que si quelque chose les lit :

| Jeton | Gardé quand |
|---|---|
| Jeton de renouvellement | `refresh.enabled` |
| Jeton d'accès et son expiration | `refresh.enabled` ou `tokens.keep_access_token` |
| Jeton d'identité | `refresh.enabled`, `end_session.enabled` ou `tokens.keep_id_token` |

Activez `keep_access_token` quand l'application appelle une API au nom de l'utilisateur.
