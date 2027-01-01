<!-- phil-dev source-sha256=95d7a7bee8a85fee8d45cf84f6f4f141b8108ac211030fe1113639c5caecbd94 -->
# phil/identity-provider-microsoft-bundle

**Permettre de se connecter avec Microsoft — comptes professionnels, scolaires ou personnels — à une application qui
exécute phil/identity-provider-bundle, et lier le compte Microsoft au compte que la personne a déjà, jamais fusionné
sur une adresse dont Microsoft ne répond pas.**

phil/identity-provider-microsoft-bundle est Microsoft comme fournisseur fédéré de phil/identity-provider-bundle. Il se
branche sur le module `external` du bundle : `/login/with/microsoft` envoie la personne chez Microsoft, et la fonction
de rappel du bundle la relit par ce paquet, puis connecte, lie ou crée le compte selon les règles du bundle.

Le protocole OpenID Connect est celui de Symfony Security : sa découverte, son client du point de terminaison des
jetons, sa vérification de la signature du jeton d'identité et de ses revendications. Le paquet ajoute :

- la **requête d'autorisation** : un état (*state*), un *nonce* et un défi PKCE (S256) gardés dans la session,
  plusieurs onglets à la fois, chaque réponse acceptée une seule fois ;
- le **locataire** (*tenant*) : une application sert toutes les organisations, donc l'émetteur du jeton d'identité est
  vérifié contre son propre locataire (`tid`), et la clé qui l'a signé contre l'émetteur que Microsoft donne à cette
  clé ;
- **les comptes de qui** : tout le monde, les comptes professionnels et scolaires, les comptes personnels, ou un seul
  locataire ;
- une **liaison sûre** : l'identité est le locataire et l'objet du compte, `tid:oid`, qui ne changent jamais ;
  l'adresse est toujours remise comme non vérifiée.

Chaque requête vers Microsoft passe par phil/safe-http : adresses vérifiées, réseaux privés refusés, aucune
redirection, durée et taille bornées.

## État

| Partie | État |
|---|---|
| `MicrosoftProvider` et `MicrosoftSignIn` : le flux du code d'autorisation | Implémenté et testé contre un Microsoft local ; pas encore contre Microsoft lui-même |
| `MicrosoftSettings`, `MicrosoftClaims` : locataires acceptés, sujet, adresse et nom | Implémenté, testé et soumis au fuzzing |
| `MicrosoftSigningKeys` : chaque clé ne signe que pour son émetteur | Implémenté et testé |
| Configuration et recette Flex | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'application chez Microsoft, le bundle et le pare-feu. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec sa valeur par défaut. |
| [Liaison des comptes](doc/fr/linking.md) | La connexion, l'identité remise, la liaison et la dissociation. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application remplace, et ce qui reste fermé. |
| [Tests](doc/fr/testing.md) | Les tests, le Microsoft local et la cible de fuzzing. |
| [Référence](doc/fr/reference.md) | Chaque type public et chaque service. |

## Démarrage rapide

```sh
composer require phil/identity-provider-microsoft-bundle
php bin/console secrets:set MICROSOFT_CLIENT_SECRET
```

```yaml
# config/packages/phil_identity_provider.yaml
phil_identity_provider:
    modules:
        external: true

# config/packages/phil_identity_provider_microsoft.yaml
phil_identity_provider_microsoft:
    client_id: '%env(MICROSOFT_CLIENT_ID)%'
    client_secret: '%env(MICROSOFT_CLIENT_SECRET)%'
```

Un bouton « Link with Microsoft » apparaît alors sur la page des identités liées du bundle, et `/login/with/microsoft`
connecte une personne.

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, `ext-openssl` et `ext-sodium`, Symfony 8.2.2, et
phil/identity-provider-bundle avec son module `external`.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir
[LICENSE](LICENSE).
