<!-- phil-dev source-sha256=c3a2dc494500e2381a0437bd374bc69afc53758a564cc3a3bbe0527323c4acb6 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/identity-provider-facebook-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2027-01-01

### Ajouté

- `FacebookProvider`, Facebook comme fournisseur fédéré de phil/identity-provider-bundle, sur `FacebookSignIn` : le
  flux du code d'autorisation avec un état et PKCE (S256), chaque réponse acceptée une seule fois, et aucun jeton
  conservé.
- `FacebookProfile` : l'identifiant de l'utilisateur comme sujet, l'adresse toujours remise comme non vérifiée, le nom
  avec `profile` ; la cible de fuzzing `facebook-profile`.
- `SafeFacebookApi`, les appels à Facebook sur phil/safe-http, sans redirection et dans la limite de 64 Kio, avec
  un client à lui : celui de l'application écrirait dans son journal le secret et le jeton que Facebook prend dans
  l'adresse.
- La configuration `phil_identity_provider_facebook` et sa recette Flex.
