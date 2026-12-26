<!-- phil-dev source-sha256=dda1d6fab8cbf27e0a6a1ef6ce3e32e6b50ab9e47373c63ae636427e6ebe940d -->
<!-- phil-dev source-sha256=0 -->
# Mise à niveau

## De la 0.1 à la 0.2

- **Se connecter ailleurs.** Avec phil/identity-provider-bundle, une délégation ne donne un jeton que si elle nomme le
  droit `identity.sign-in` et aucun contexte. Les délégations déjà accordées, celles des tuteurs comprises, ne le font
  pas : accordez de nouveau celles qui doivent servir à se connecter ailleurs. D'ici là, leurs titulaires reçoivent
  `access_denied`, et les jetons déjà émis sous elles cessent de valoir. `sign_in_right` nomme ce droit autrement.
- **Les droits retenus.** Une configuration qui donne sa propre liste `withheld_rights` y ajoute `identity.sign-in`.
- **Sur MySQL et MariaDB**, `doctrine:migrations:diff` donne aux identifiants de `phil_delegation` la collation
  `utf8mb4_bin`. Deux comptes dont les identifiants ne diffèrent que par la casse ou un accent sont déjà distingués
  sans elle.
- `phil/delegated-accounts` 0.2 est exigé : lisez son propre
  [guide de mise à niveau](https://github.com/ph-il/delegated-accounts/blob/main/doc/fr/upgrading.md).
