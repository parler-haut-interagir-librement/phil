<!-- phil-dev source-sha256=ee930c9103be5bbf3b65dea60d2c14860539859690969a099e2e821796a26778 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/identity-provider-microsoft-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2027-01-01

### Ajouté

- `MicrosoftProvider`, Microsoft comme fournisseur fédéré de phil/identity-provider-bundle, sur `MicrosoftSignIn` : le
  flux du code d'autorisation avec un état, un *nonce* et PKCE (S256), chaque réponse acceptée une seule fois, et
  aucun jeton conservé.
- `MicrosoftClaims` : le locataire et l'objet du compte comme sujet, l'adresse toujours remise comme non vérifiée, le
  nom avec `profile` ; la cible de fuzzing `microsoft-claims`.
- L'option `tenant`, et les vérifications qu'exige une application pour tous les locataires : l'émetteur du locataire
  du jeton, et `MicrosoftSigningKeys`, par lequel une clé ne signe que pour l'émetteur que Microsoft lui donne.
- La configuration `phil_identity_provider_microsoft` et sa recette Flex.
