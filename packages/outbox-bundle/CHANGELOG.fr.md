<!-- phil-dev source-sha256=a4e364a0b51a13d7b9a3b0bf56dc3f6c8dc5caa203bc4c36c2b0f46ab11ea47a -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/outbox-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.3.1-alpha.

**À la mise à niveau** : rien à exécuter sur MySQL ou PostgreSQL, où les index sont déjà là sous les mêmes noms. Si une
migration qui les retirait a été exécutée sur MySQL, supprimez les doublons écrits depuis, puis le prochain diff les
rajoute. Sur SQLite, le prochain diff écrit une migration qui reconstruit la table avec ses lignes ; d'ici là, les
anciennes contraintes refusent toujours les doublons.

### Corrigé

- `doctrine:migrations:diff` n'écrit plus de migration qui retire les index uniques qui empêchent d'écrire deux fois un
  enregistrement, `phil_outbox_id` et `phil_outbox_idempotency` : chaque diff après le premier le faisait, et cette
  migration les enlevait sur MySQL et échouait sur PostgreSQL. La table les déclare maintenant comme des index uniques,
  ce que Doctrine relit.

## 0.3.0-alpha - 2026-12-18

### Ajouté

- `phil:outbox:dead:show --format=json` écrit les comptes par état et les enregistrements morts — identifiant, type,
  tentatives, mort — sans charge utile, clés ni erreur ; refusé avec un identifiant.
- Une extension de Symfony AI Mate, par l'`extra.ai-mate` de `composer.json` : l'outil `phil-outbox-state` donne ce
  document à un agent de code, exécuté par la console de l'application. `symfony/ai-mate` est suggéré, 1.0 bêta ou plus
  récente. Voir `doc/console.md`.

## 0.2.2-alpha - 2026-12-08

### Modifié

- La colonne `id` de la table de l'outbox contient 36 octets au lieu de 32 : `phil/outbox` 0.3.1
  identifie un enregistrement par un UUID v7. Une migration élargit la colonne d'une table existante ; les lignes déjà
  là gardent leurs 32 chiffres hexadécimaux, que `phil/outbox` lit toujours.

## 0.2.1-alpha - 2026-12-01

### Modifié

- Exige `phil/outbox` 0.3, la version mineure publiée le 2026-12-01, et aucune plus ancienne.
- La planification `phil_outbox` garde son état par défaut : le bundle ajoute en tête `stateful: true` et
  `process_only_last_missed_run: true` à `scheduler.schedules.phil_outbox` de Symfony 8.2, pour qu'un *worker* qui
  redémarre reprenne là où le dernier s'est arrêté, envoie une seule fois une exécution manquée, et tourne sous le verrou
  `scheduler_phil_outbox` de `lock.factory` quand ce service existe. Le `scheduler.schedules.phil_outbox` propre à
  l'application passe outre ces options ; la doc dit comment partager le pool et le verrou entre les hôtes.

## 0.2.0-alpha - 2026-11-24

Sur phil/outbox 0.2.0-alpha : les enregistrements sautés et le délai de grâce des types inconnus.

Pour mettre à jour : la table garde ses colonnes ; `state` prend la valeur `skipped`, qui tient dans ses 16 octets,
aucune migration n'est donc nécessaire. Réglez `relay.unknown_type_grace: 0` pour continuer d'enterrer aussitôt les
enregistrements d'un type inconnu. Un script qui lit la sortie de `phil:outbox:relay` ou de `phil:outbox:dead:show` y
trouve les enregistrements sautés comptés.

### Ajouté

- La recette Flex dans `recipe/0.2`, dont la configuration nomme `relay.unknown_type_grace` ; `recipe/0.1` continue de
  servir les versions 0.1.
- `DbalOutboxStore::markSkipped()` : un enregistrement dont l'état a été effacé est réglé comme `skipped`, laisse partir
  les enregistrements suivants de sa clé d'ordre, et est purgé avec les enregistrements livrés.
- `relay.unknown_type_grace`, 3 600 secondes par défaut, de 0 à 604 800 : combien de temps après qu'il s'est produit un
  enregistrement d'un type qu'aucun codec ne reconstruit est réessayé avant d'être mort.
- Les enregistrements sautés dans le sommaire de `phil:outbox:relay` et dans les comptes de `phil:outbox:dead:show`.

### Modifié

- Exige phil/outbox 0.2.0-alpha, pour `OutboxRecord::OWN_EXCEPTIONS`, `RecordState::Skipped` et le délai de grâce des
  types inconnus.
- `phil:outbox:purge` retire les enregistrements sautés avec les enregistrements livrés.
- Exige la dernière mineure de chaque dépendance (`doctrine/dbal` 4.6), et de chaque dépendance de développement
  (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4).

## 0.1.1-alpha - 2026-11-20

### Ajouté

- `phil:outbox:errors:clear` et `DbalOutboxStore::clearErrorMessages()` : les messages retirés des erreurs déjà
  gardées, leur classe laissée, les erreurs des exceptions propres à l'outbox intactes.

### Modifié

- Exige phil/outbox 0.1.1-alpha, pour `OutboxRecord::OWN_EXCEPTIONS`.

### Sécurité

- Confidentialité : les erreurs écrites avant phil/outbox 0.1.1-alpha gardent le message de toute exception, comme le
  refus d'un serveur de courrier qui cite une adresse, montré par `phil:outbox:dead:show`. Lancez
  `phil:outbox:errors:clear` une fois après la mise à jour.

## 0.1.0-alpha - 2026-11-17

### Ajouté

- `DbalOutboxStore` : les enregistrements de phil/outbox dans une table de la connexion DBAL de l'application, ajoutés
  dans la transaction de l'appelant, une clé d'idempotence gardée sans l'interrompre, une réclamation qui loue ses
  enregistrements en un seul `UPDATE` ; testé sur SQLite, MySQL 8.4 et PostgreSQL 17.
- `OutboxTable`, `OutboxSchemaListener` et `phil:outbox:schema` : la table, ses clés comparées octet par octet, ajoutée
  au schéma que génère l'ORM ou créée par la commande.
- La configuration `phil_outbox` : le magasin, la connexion, la table, l'horloge, le répartiteur, les types
  d'événements génériques, le lot, le bail, les tentatives, les délais et le verrou du relais, et la conservation.
- Les codecs de l'outbox enregistrés par l'étiquette `phil_outbox.codec`, autoconfigurés sur `EventCodec`.
- `RelayRunner` et `phil:outbox:relay` : des lots bornés, `--limit`, `--stop-when-empty`, `--time-limit`, `--sleep`, un
  verrou pour une exécution à la fois, et SIGINT et SIGTERM qui terminent une exécution après son lot.
- `phil:outbox:dead:show`, `phil:outbox:dead:retry`, `phil:outbox:dead:remove` et `phil:outbox:purge`.
- Le déclencheur planifié : la planification `phil_outbox`, son message `RelayOutbox` et `RelayOutboxHandler`.
- `MessengerDispatcher` : les événements de l'outbox relayés vers un bus Messenger.
- La recette Flex dans `recipe/0.1`.
- Un banc d'essai d'un lot de relais sur le magasin DBAL.
- La documentation dans `doc/` : l'installation, la configuration, la console, les *workers* et Messenger.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`.
