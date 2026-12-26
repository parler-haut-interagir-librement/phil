<!-- phil-dev source-sha256=8ebd7913b2397feed8d1cfde3a212c5bbca8c16e5bd1f1563631a328dff99c5e -->
<!-- phil-dev source-sha256=0 -->
# Mise à niveau

## De la 0.1 à la 0.2

- **Se connecter ailleurs.** Un adaptateur du port `Delegations` de phil/identity-provider-bundle écrit dans
  l'application répond à `allows()` par `may($actorId, $subjectId, DelegatedAccounts::SIGN_IN_RIGHT, $at)`, comme le
  montre [Utilisation](usage.md) ; `phil/delegated-accounts-bundle` 0.2 le fait. Les délégations déjà accordées, celles
  des tuteurs comprises, ne nomment pas ce droit : accordez de nouveau, avec `identity.sign-in` et sans contexte, celles
  qui doivent servir à se connecter ailleurs. D'ici là, leurs titulaires reçoivent `access_denied`, et les jetons déjà
  émis sous elles cessent de valoir.
- **Les droits retenus.** Une application qui passe sa propre liste `withheldRights` y ajoute `identity.sign-in` ;
  sinon, un octroi par défaut le transmet.
- **Une délégation sans droit.** `grant()` la refuse, et celles déjà gardées ne tiennent plus. Nommez un droit, même un
  qui dit seulement pourquoi la personne bascule, comme `account.switch`.
- **Deux révocations.** La plus proche l'emporte. La bibliothèque ne lit pas d'horloge : `revoke()` avec un moment
  d'avant une révocation passée la remplace ; donnez donc le moment présent.
