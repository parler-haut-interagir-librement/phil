<!-- phil-dev source-sha256=717273ef213eaa4323a507e66854356c743bb9664e21dd7c04e5cd3ea22b0723 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/secrets-rotation-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.0-alpha.

### Ajouté

- `phil:secrets-rotation:status` avertit d'un secret gardé pour toujours (`forever`) avec un `max_age` : son anneau se
  remplit, et ses rotations s'arrêtent après 23. La commande dit combien il en reste, `rotations_left` en JSON, puis
  qu'elles se sont arrêtées.

### Modifié

- Les dépendances de développement nomment `psr/event-dispatcher` 1.0, qu'emploient les essais.

## 0.2.0-alpha - 2026-12-26

### Sécurité

- `phil:secrets-rotation:compromise` s'arrêtait au premier secret en échec, et laissait aux suivants leurs clés qui
  avaient fui. Chaque secret est maintenant compromis pour soi ; la commande nomme ceux dont les clés servent encore et
  dit comment la relancer.
- Un magasin perdu à un déploiement se remplissait de clés neuves sans un mot. `phil:secrets-rotation:advance` et le
  calendrier quotidien refusent maintenant un magasin sans aucun anneau ; `--init` dit que l'installation est neuve.
- Le message d'une exception levée par un testeur ou un magasin de l'application arrivait au journal ou à la console, où
  il pouvait contenir la clé d'un fournisseur. Seuls sa classe et son endroit sont gardés.

### Ajouté

- `KeyRings::readingMaterials()` : chaque clé qui a déjà écrit, clés compromises comprises, pour déchiffrer ou chercher
  dans une liste. La documentation conseillait `materials()`, avec laquelle une compromission rendait ces données
  illisibles.
- `phil:secrets-rotation:compromise` rappelle ce que les clés compromises d'un secret `after_rewrap` ou `forever` ont
  écrit.
- `phil:secrets-rotation:status` avertit d'un secret qui tourne plus vite que ses clés précédentes ne se retirent.

### Modifié

- **Une première installation lance `phil:secrets-rotation:advance --init`**, une seule fois : voir la
  [mise à niveau](doc/fr/upgrading.md).
- Exige `phil/secrets-rotation` 0.2 : aucune rotation ne commence dans un anneau de 24 clés ou plus.
- `phil:secrets-rotation:status` montre les autres secrets quand un anneau ne se lit pas, et échoue. En JSON, un tel
  secret n'a que `secret` et `error`.

### Corrigé

- Un testeur, un suivi de rechiffrement ou un magasin qui levait une exception à lui arrêtait l'avance des secrets
  suivants.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `phil:secrets-rotation:status --format=json` : un objet par secret, sa version, son âge, son échéance, sa
  rotation en cours et ses nombres de clés, jamais une clé ; le code de sortie est inchangé.
- Une extension de Symfony AI Mate, par l'`extra.ai-mate` de `composer.json` : l'outil
  `phil-secrets-rotation-status` donne ce rapport à un agent de code, lu par la console de l'application.
  `symfony/ai-mate` est suggéré, 1.0 bêta ou plus récente. Voir `doc/commands.md`.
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
