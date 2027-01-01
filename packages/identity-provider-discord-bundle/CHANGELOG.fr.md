<!-- phil-dev source-sha256=9d05e79760245afc1a0431e1d78e2e019da238da5fcf39a145a322b3d60963f9 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/identity-provider-discord-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2027-01-01

### Ajouté

- `DiscordProvider`, Discord comme fournisseur fédéré de phil/identity-provider-bundle, sur `DiscordSignIn` : le flux
  du code d'autorisation avec un état et PKCE (S256), l'`iss` de chaque réponse vérifié (RFC 9207), chacune acceptée une seule fois, et
  aucun jeton conservé.
- `DiscordProfile` : l'identifiant de l'utilisateur comme sujet, l'adresse toujours remise comme non vérifiée, le nom
  avec `profile` ; la cible de fuzzing `discord-profile`.
- `SafeDiscordApi`, les appels à Discord sur phil/safe-http, sans redirection et dans la limite de 64 Kio.
- La configuration `phil_identity_provider_discord` et sa recette Flex.
