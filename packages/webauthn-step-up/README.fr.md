<!-- phil-dev source-sha256=179892a73351bb41b5f5f9ba7c3f37cff857ca67a7192d6c77c47edb32263003 -->
# phil/webauthn-step-up

**Redemander la clé d'accès avant une action sensible, sur le mode sudo de Symfony 8.2.**

phil/webauthn-step-up confirme que la personne au clavier est toujours la titulaire du compte avant une action qu'on
ne peut pas défaire : supprimer un site, changer l'adresse de connexion, envoyer de l'argent. La personne est déjà
connectée ; le site redemande sa clé d'accès, avec la vérification de l'utilisateur exigée, pour que toucher une clé
de sécurité ne suffise pas, ni un ordinateur déverrouillé laissé seul.

Chaque confirmation est liée à une action. Le défi porte un condensé SHA-256 du nom et des paramètres de l'action :
une confirmation de « supprimer le site 42 » ne sert ni à « supprimer le site 43 », ni à une autre action. Chaque
action dit quelle fraîcheur elle exige : cinq minutes pour changer une adresse, une confirmation à chaque fois pour
supprimer un compte.

Il s'adresse à un site autonome qui garde ses propres clés d'accès, quoi qui les ait enregistrées : le paquet les lit
par une petite interface, en clés COSE ou en SubjectPublicKeyInfo comme le navigateur les donne, et vérifie les
assertions ES256, RS256 et EdDSA avec `phil/webauthn`, la vérification qu'il partage avec
`phil/identity-provider-bundle`, sans bibliothèque WebAuthn tierce. Un site dont la connexion est
`phil/identity-provider-bundle` emploie plutôt la confirmation de ce bundle.

Sur Symfony 8.2, le voteur `PASSKEY_CONFIRMED` refuse une action non confirmée en demandant une nouvelle
authentification, pour que le pare-feu lance son `re_authentication_entry_point` plutôt que de répondre 403 ; et une
confirmation peut s'inscrire comme preuve d'authentification du jeton, ce qui fait tenir `IS_AUTHENTICATED_RECENTLY`
pour tout le site, comme un mode sudo. Hors de la sécurité de Symfony, la bibliothèque fonctionne seule.

## État

| Partie | État |
|---|---|
| `StepUp` : options, vérification de la réponse, confirmations liées à une action, fraîcheur, consommation | Implémenté et testé |
| Vérification de la réponse par `phil/webauthn` : clés ES256, RS256 et EdDSA lues en COSE ou en SPKI | Implémenté et testé |
| `SensitiveAction`, `RelyingParty` : condensés, fraîcheur, origines vérifiées à la construction | Implémenté et testé |
| `Symfony\PasskeyConfirmationVoter`, `Symfony\AuthenticationProofs` : le mode sudo de Symfony 8.2 | Implémenté et testé |
| `Symfony\SessionStore`, `Memory\InMemoryStore` : défis et confirmations | Implémenté et testé |
| `Symfony\LockedStore` : un magasin partagé sous verrou, pour que deux requêtes simultanées ne consomment jamais deux fois une confirmation | Implémenté et testé |
| `Cache\CacheStore` : défis et confirmations dans un pool de cache PSR-6 partagé par tous les serveurs | Implémenté et testé |
| Cibles de fuzz des réponses du navigateur et des clés publiques | Implémenté |
| Demander plutôt à un fournisseur d'identité (RFC 9470, `acr_values` et `max_age`) | Non prévu pour la 0.1 |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, installation et services à déclarer. |
| [Confirmer une action](doc/fr/confirmation.md) | Les deux requêtes d'une confirmation, le côté navigateur, la fraîcheur et la consommation. |
| [Le mode sudo de Symfony](doc/fr/symfony.md) | Le voteur, le point d'entrée de nouvelle authentification, les preuves du jeton, le magasin de session, le magasin en cache, le magasin verrouillé. |
| [Sécurité](doc/fr/security.md) | Ce qui est vérifié, dans quel ordre, ce qu'un refus dit, et les limites. |
| [Mise à niveau](doc/fr/upgrading.md) | Ce qu'il faut changer d'une version à la suivante. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests du paquet et ses cibles de fuzz. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/webauthn-step-up
```

```php
use Phil\WebauthnStepUp\RelyingParty;
use Phil\WebauthnStepUp\SensitiveAction;
use Phil\WebauthnStepUp\StepUp;

$stepUp = new StepUp(new RelyingParty('example.com', ['https://example.com']), $passkeys, $store, $store, $clock);
$action = new SensitiveAction('site.delete', ['site' => 42]);

// First request: the options of navigator.credentials.get(), sent as JSON.
$options = $stepUp->options($userId, $action);

// Second request: the browser's answer, the JSON of PublicKeyCredential.toJSON().
$stepUp->confirm($userId, $action, $request->getContent());

// When acting: a confirmation for each use is spent once.
if ($stepUp->spend($userId, $action)) {
    // Delete site 42.
}
```

## Prérequis

PHP 8.5 ou une version plus récente ; `phil/webauthn`, avec `ext-mbstring`, `ext-openssl` et `ext-sodium` ; `psr/clock`
1, et `symfony/security-core` et `symfony/http-foundation` 8.2 pour le côté Symfony ; `psr/cache` 3 pour
`Cache\CacheStore` ; `symfony/lock` 8.2 pour `Symfony\LockedStore`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
