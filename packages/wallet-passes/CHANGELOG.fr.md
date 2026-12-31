<!-- phil-dev source-sha256=ba371d65b492042a688ef402beb87eb6a5d09ab02a01dafeae01521a700040ad -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/wallet-passes` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est 0.1.0-alpha.

### Ajouté

- `ApplePass` et `PassPackager` : billets d'événement, coupons, cartes de magasin et passes génériques pour Apple
  Wallet, en plusieurs langues, dans un fichier `.pkpass` signé. Le code QR est toujours là, et en premier par défaut.
- `SigningIdentity` : le certificat, sa clé et l'intermédiaire WWDR, en PEM ou dans un fichier `.p12`, vérifiés
  ensemble.
- `UpdateService`, `PassRegistry` et `AuthenticationTokens` : le service web qu'Apple Wallet appelle, sans routes ni
  tables, avec des jetons qui survivent à un changement de secret. `InMemoryPassRegistry` pour les tests,
  `PassRegistryContract` pour le vôtre.
- `PushSender` et `UpdateNotifier` : dire aux téléphones qu'un passe a changé ; les appareils qu'Apple ne connaît plus
  sont oubliés.
- `WalletApi` : billets d'événement et passes génériques pour Google Wallet, créés, remplacés, annulés. Le nom du
  titulaire est absent s'il n'est pas donné.
- `SaveLinks` : le lien signé du bouton de Google, avec des identifiants seulement.
- La documentation dans `doc/`, avec son miroir français : les services, les routes et un registre pour MySQL et
  PostgreSQL sont prêts à copier dans une application Symfony, et ce sont ceux que les tests lancent.
