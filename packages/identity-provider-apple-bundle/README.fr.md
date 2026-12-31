<!-- phil-dev source-sha256=97f041de702fbcd4f75ad2588e6bbbbd24f67fb13324766bf67411bc0cfb561b -->
# PHIL Identity Provider Apple Bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/identity-provider-apple-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/identity-provider-apple-bundle)

**Permettez la connexion avec Apple, relais privé compris, et liez-la au compte en toute sûreté ; les sessions prennent
fin quand la personne retire son accès ou efface son identifiant Apple.**

phil/identity-provider-apple-bundle est la connexion avec Apple (*Sign in with Apple*) comme fournisseur fédéré de
phil/identity-provider-bundle. Il se branche sur le module `external` du bundle : `/login/with/apple` envoie la
personne chez Apple, Apple la renvoie par un `POST` au rappel du bundle, et ce paquet lit la réponse ; le bundle
connecte, lie ou crée ensuite le compte selon ses propres règles.

Le protocole OpenID Connect est celui de Symfony Security : sa découverte des points de terminaison d'Apple, son client
du point de terminaison des jetons et sa vérification des revendications du jeton d'identité. Le paquet ajoute ce
qu'Apple fait autrement :

- un **secret client que l'équipe signe** : Apple n'a pas de secret fixe ; le paquet signe un JWT ES256 avec la clé de
  l'équipe à chaque requête, valide cinq minutes. La clé vient des secrets de Symfony — une clé collée dans la
  configuration est refusée à la compilation du conteneur — ou d'un service à vous qui signe dans un KMS ou un HSM ;
- une **réponse par `POST`** (`form_post`) depuis le site d'Apple, avec laquelle un cookie de session `SameSite=Lax`
  ne vient pas : la tentative est gardée dans un pool de cache sous le SHA-256 de son état, liée au navigateur par un
  cookie à elle, `__Host-phil_idp_apple`, et prise une seule fois ;
- les **clés d'Apple** lues à `https://appleid.apple.com/auth/keys`, gardées une heure, relues au plus une fois la
  minute pour une clé qu'Apple a fait tourner, et servies jusqu'à un jour pendant qu'Apple ne répond pas, avec un
  avertissement au journal ;
- une **liaison sûre** : l'adresse vient du seul jeton d'identité signé, et n'est remise au bundle comme vérifiée que
  si Apple en est l'autorité — une adresse du relais privé, ou une adresse `icloud.com`, `me.com` ou `mac.com` —, si
  bien que le bundle ne lie jamais un identifiant Apple à un compte existant sur une autre adresse ; le nom, qu'Apple
  ne donne qu'à la première connexion, est lu une fois le jeton vérifié, borné et nettoyé ;
- un **récepteur des notifications serveur à serveur d'Apple** : `consent-revoked` ferme les sessions du compte lié,
  `account-deleted` les ferme et dissocie l'identifiant Apple, `email-disabled` et `email-enabled` sont diffusés pour le
  courriel de l'application.

Chaque requête vers Apple passe par phil/safe-http : adresses vérifiées, réseaux privés refusés, aucune redirection,
durée et taille bornées.

## État

| Partie | État |
|---|---|
| `AppleProvider` et `AppleSignIn` : flux du code d'autorisation, `form_post`, état et *nonce*, tentative liée au navigateur | Implémenté et testé |
| `ClientSecret`, `PemTeamKey` et `TeamKeyInterface` : le secret client signé ES256 à chaque requête | Implémenté et testé |
| `AppleKeys` et `AppleTokenVerifier` : clés d'Apple en cache, renouvelées et servies pendant une panne ; `RS256` seulement | Implémenté et testé |
| `AppleClaims` : sujet, adresse fiable sur l'autorité d'Apple, nom de la première connexion | Implémenté, testé et soumis au fuzzing |
| `NotificationReceiver` et son point d'entrée : notifications signées, garde contre le rejeu sous verrou, sessions fermées, identifiants Apple dissociés | Implémenté et testé |
| Configuration et recette Flex | Implémenté et testé |
| Révocation des jetons d'Apple (`/auth/revoke`) et transfert d'équipe (`transfer_sub`) | Écartés à dessein : aucun jeton n'est gardé, et aucune liaison ne se fait sur `transfer_sub` ; voir [Notifications](doc/fr/notifications.md#ce-qui-nest-pas-fait) |

## Documentation

| Document | Ce qu'il couvre |
|---|---|
| [Installation](doc/fr/installation.md) | Prérequis, le Services ID et la clé chez Apple, le bundle, les routes et le pare-feu. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec sa valeur par défaut. |
| [Liaison des comptes](doc/fr/linking.md) | La connexion, le cookie de la réponse, la liaison, l'adresse à laquelle on se fie, le nom. |
| [Notifications](doc/fr/notifications.md) | Le récepteur des notifications serveur à serveur d'Apple, et ce que fait chacune. |
| [Points d'extension](doc/fr/extension-points.md) | Les ports, l'événement et les services qu'une application remplace. |
| [Tests](doc/fr/testing.md) | Les tests, l'Apple local et la cible de fuzzing. |
| [Référence](doc/fr/reference.md) | Chaque type public, route et service. |

## Démarrage rapide

```sh
composer require phil/identity-provider-apple-bundle
php bin/console secrets:set APPLE_TEAM_KEY AuthKey_FGHIJ67890.p8
```

```yaml
# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    modules:
        external: true

# config/packages/phil_identity_provider_apple.yaml
phil_identity_provider_apple:
    services_id: '%env(APPLE_SERVICES_ID)%'
    team_id: '%env(APPLE_TEAM_ID)%'
    key_id: '%env(APPLE_KEY_ID)%'
    team_key: '%env(APPLE_TEAM_KEY)%'
```

Un bouton « Lier avec Apple » apparaît alors sur la page des identités liées du bundle, et `/login/with/apple`
connecte une personne.

## Prérequis

PHP 8.5 ou plus récent avec `ext-mbstring`, `ext-openssl` et `ext-sodium`, Symfony 8.2.2, phil/identity-provider-bundle
avec son module `external`, un pool de cache et un magasin de verrous partagés par les serveurs, et
`web-token/jwt-library`, qui vérifie les signatures d'Apple.

Le bundle exige aussi `phil/ddd-bundle` 0.5, 0.6 ou 0.7, le vocabulaire commun des bundles qui ont une couche Domain,
qui amène `phil/ddd`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt PHIL : lisez le [guide de contribution](CONTRIBUTING.fr.md) et le
[code de conduite](CODE_OF_CONDUCT.fr.md). Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.fr.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
