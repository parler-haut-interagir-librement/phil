<!-- phil-dev source-sha256=795c736b3b1ad2ea0b934d7bf4c4d569084c3844b072cb06843b490ebdab35d2 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/secrets-rotation-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilSecretsRotationBundle` et sa configuration `phil_secrets_rotation` : l'inventaire de `phil/secrets-rotation`
  déclaré sous `secrets`, chaque secret avec son retrait, sa fenêtre de retrait, son âge maximal, son délai de
  propagation, son générateur et sa longueur, son impact, sa pose, ses testeurs et la progression de son
  rechiffrement ; les durées vérifiées en ISO 8601 à la lecture de la configuration.
- Les anneaux de clés dans les fichiers de `directory`, `var/secrets-rotation` par défaut, créé au premier usage pour
  son seul propriétaire ; ou, avec `store`, dans un `KeyRingStoreInterface` propre à l'application.
- `KeyRings`, public : les matériaux d'un secret, le courant d'abord, lus dans le magasin à chaque appel et jamais
  écrits.
- `SecretsAdvancer` : les secrets avancés un à un, les étapes journalisées sur le canal `secrets_rotation` par nom et
  version, un refus en avertissement, un échec en erreur par sa classe et son message, jamais un matériau ni une pile
  d'appels.
- Avec `symfony/scheduler`, le calendrier quotidien `phil_secrets_rotation`, avec état, qui envoie `AdvanceSecrets` ;
  `schedule: false` l'écarte.
- Avec `symfony/console`, les commandes `phil:secrets-rotation:advance`, `rotate` (avec `--step`), `compromise` (avec
  `--whole-ring`, `--all` et `--force`, qui demande d'abord) et `status`, qui échoue quand une rotation est en retard.
