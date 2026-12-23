<!-- phil-dev source-sha256=0e9eafe067d0c2b6f71153d40ccb19b10bc63c016e62d8389f159f0665dc5619 -->
# Fournisseurs fédérés

Le module `external` lie aux comptes des identités de fournisseurs fédérés — Google, GitHub, un autre fournisseur
OpenID Connect. Un paquet par fournisseur implémente le port `ExternalProvider` et est étiqueté
`phil_identity_provider.external_provider` ; le bundle garde le sujet que le fournisseur donne à la personne, jamais ses
jetons.

## Le port

```php
use Phil\IdentityProviderBundle\Application\ExternalIdentity;
use Phil\IdentityProviderBundle\Infrastructure\Federation\Contract\ExternalProvider;
use Phil\IdentityProviderBundle\Infrastructure\Federation\ExternalStart;

final class ExampleProvider implements ExternalProvider
{
    public function name(): string { return 'example'; }
    public function label(): string { return 'Example'; }

    public function start(Request $request, string $callbackUrl): ExternalStart
    {
        // Redirect to the provider with a new random state and a PKCE challenge, both kept in the session.
        return new ExternalStart(new RedirectResponse($url), $state);
    }

    public function state(Request $request): ?string
    {
        // The state of the answer, as it came; in the query here, in the body for a provider that posts it.
        return $request->query->has('state') ? $request->query->getString('state') : null;
    }

    public function finish(Request $request, string $callbackUrl): ExternalIdentity
    {
        // Check the state, exchange the code, read the identity; throw Refused::because('external.failed') otherwise.
        return new ExternalIdentity('example', $subject, $email, $emailVerified, $name);
    }
}
```

`/login/with/{provider}` appelle `start()` ; le fournisseur revient à `/login/with/{provider}/callback`, auquel
l'`ExternalAuthenticator` du pare-feu répond en appelant `finish()`. Le fournisseur vérifie lui-même son état dans
`finish()` ; le bundle le lit aussi, par `state()`, pour savoir à quel départ une liaison appartient.

## Les règles

`ExternalIdentities` décide, dans l'ordre :

1. une identité déjà liée connecte son compte — et est refusée avec `external.linked_elsewhere` quand quelqu'un d'autre
   est connecté ;
2. quelqu'un de connecté lie l'identité à son propre compte, seulement s'il l'a demandé depuis la page de son compte —
   refusée avec `external.link_unconfirmed` sinon ;
3. une identité dont un compte a déjà l'adresse est refusée avec `external.email_known` : la personne se connecte à ce
   compte et lui lie l'identité. Les comptes ne sont jamais fusionnés sur une adresse que le fournisseur n'a pas
   vérifiée, et sur une adresse vérifiée seulement quand `external.link_verified_email` est activé et que le compte l'a
   vérifiée aussi ;
4. sinon, avec `external.register`, un nouveau compte sans mot de passe est créé et lié, son adresse étant vérifiée
   quand le fournisseur l'a vérifiée.

Une connexion externe n'indique aucune méthode : un compte qui a une application d'authentification se voit demander son
code ensuite.

## La page

`/account/identities` liste les identités liées au compte, offre les fournisseurs installés, et en délie une après une
preuve récente — jamais la dernière façon de se connecter d'un compte sans mot de passe ni clé d'accès.

Une nouvelle identité est liée depuis sa propre page, `GET /account/identities/link/{provider}`, qui demande une preuve
récente (`PHIL_STEP_UP`) — la personne y revient une fois qu'elle l'a donnée — et dit ce que la liaison permet. Son
bouton, `POST /account/identities/link/{provider}`, exige la preuve récente et le jeton CSRF : il lance le fournisseur et
garde dans la session l'intention de lier ce fournisseur à ce compte, avec le `state` de ce départ, dix minutes
(`LinkIntents`). Le retour prend l'intention, une fois, et ne lie que pour le compte et le fournisseur qu'elle nomme,
quand la réponse rapporte le même `state` : une liaison laissée en plan chez le fournisseur ne sert pas la réponse d'un
autre départ. Une session seule qui atteint le retour — une page d'un autre site qui envoie
la personne connectée chez un fournisseur, avec une identité à lui — ne lie rien.
