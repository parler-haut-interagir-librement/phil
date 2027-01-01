<!-- phil-dev source-sha256=db2a87b1db2513a2f2a6e8df32dba95acd42e1e2b55567311fef2d3c2e8f9c8a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/identity-provider-x-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2027-01-01

### Ajouté

- `XProvider`, X comme fournisseur fédéré de phil/identity-provider-bundle, sur `XSignIn` : le flux du code
  d'autorisation avec un état et PKCE (S256), chaque réponse acceptée une seule fois, et aucun jeton conservé.
- `XProfile` : l'identifiant de l'utilisateur comme sujet, l'adresse toujours remise comme non vérifiée, le nom avec
  `profile` ; la cible de fuzzing `x-profile`.
- `SafeXApi`, les appels à X sur phil/safe-http, sans redirection et dans la limite de 64 Kio.
- La configuration `phil_identity_provider_x` et sa recette Flex.
