<!-- phil-dev source-sha256=5babd1f7d97d45d7fc7c02fa8d5517d97be50398d7cd01c3e9ae9b6e992c704c -->
# phil/identity-provider-facebook-bundle

**Permettre de se connecter avec Facebook à une application qui exécute phil/identity-provider-bundle, et lier le
compte Facebook au compte que la personne a déjà, jamais fusionné sur une adresse.**

phil/identity-provider-facebook-bundle est Facebook comme fournisseur fédéré de phil/identity-provider-bundle. Il se
branche sur le module `external` du bundle : `/login/with/facebook` envoie la personne chez Facebook, et la fonction
de rappel du bundle la relit par ce paquet, puis connecte, lie ou crée le compte selon les règles du bundle.

Facebook connecte les gens avec OAuth 2.0 : le paquet exécute le flux du code d'autorisation, puis lit qui est la
personne dans l'API de Facebook. Il apporte :

- la **requête d'autorisation** : un état (*state*) et un défi PKCE (S256) gardés dans la session, plusieurs onglets à
  la fois, chaque réponse acceptée une seule fois ;
- des **données minimales** : l'identifiant et l'adresse, le nom quand la configuration le demande, et aucun jeton
  conservé une fois le profil lu ;
- une **liaison sûre** : l'adresse est toujours remise comme non vérifiée, de sorte que le bundle ne lie jamais un
  compte Facebook à un compte existant sur elle.

Chaque requête vers Facebook passe par phil/safe-http : adresses vérifiées, réseaux privés refusés, aucune
redirection, durée et taille bornées.

## État

| Partie | État |
|---|---|
| `FacebookProvider` et `FacebookSignIn` : le flux du code d'autorisation | Implémenté et testé contre un Facebook local ; pas encore contre Facebook lui-même |
| `FacebookProfile` : sujet, adresse et nom | Implémenté, testé et soumis au fuzzing |
| `SafeFacebookApi` : les deux appels à Facebook sur phil/safe-http | Implémenté et testé |
| Configuration et recette Flex | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'application chez Facebook, le bundle et le pare-feu. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec sa valeur par défaut. |
| [Liaison des comptes](doc/fr/linking.md) | La connexion, l'identité remise, la liaison et la dissociation. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application remplace, et ce qui reste fermé. |
| [Tests](doc/fr/testing.md) | Les tests, le Facebook local et la cible de fuzzing. |
| [Référence](doc/fr/reference.md) | Chaque type public et chaque service. |

## Démarrage rapide

```sh
composer require phil/identity-provider-facebook-bundle
php bin/console secrets:set FACEBOOK_CLIENT_SECRET
```

```yaml
# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    modules:
        external: true

# config/packages/phil_identity_provider_facebook.yaml
phil_identity_provider_facebook:
    client_id: '%env(FACEBOOK_CLIENT_ID)%'
    client_secret: '%env(FACEBOOK_CLIENT_SECRET)%'
```

Un bouton « Link with Facebook » apparaît alors sur la page des identités liées du bundle, et `/login/with/facebook`
connecte une personne.

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring` et `ext-sodium`, Symfony 8.2.2, et
phil/identity-provider-bundle avec son module `external`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
