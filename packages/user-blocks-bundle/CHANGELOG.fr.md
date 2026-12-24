<!-- phil-dev source-sha256=d80621b175fd54917d7159d78859b48bb1fde020ac3af3fe81aeaa58d87d89f8 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/user-blocks-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.0-alpha.

### Ajouté

- `PhilUserBlocksBundle` et sa configuration `phil_user_blocks` : le magasin, la connexion et le préfixe des tables,
  l'horaire de la purge, l'export et l'effacement des demandes de vie privée ; une valeur fautive arrête la
  construction du conteneur.
- `UserBlocks` de `phil/user-blocks` comme service public, sur le magasin configuré, l'horloge et le répartiteur
  d'événements de Symfony ; `UserBlocksStoreInterface` comme alias public, du magasin Doctrine ou de
  `InMemoryUserBlocksStore`.
- `DbalUserBlocksStore` : les mesures et les filtres de mots des membres dans deux tables Doctrine DBAL sous un
  préfixe, une requête par question de la librairie, des lignes numérotées dans l'ordre de leur première sauvegarde,
  une sauvegarde qui survit à une insertion concurrente dans un point de sauvegarde, des instants en UTC, des clés
  comparées octet par octet sur MySQL et MariaDB, des filtres en JSON relus par `FilterDefinition::fromArray()`, les
  lignes que le bundle n'a pas écrites refusées avec `StoredBlockUnreadable`.
- `UserBlocksTables` et `UserBlocksSchemaListener` : les tables et leurs index — propriétaire et cible, cible, fin —
  décrits une fois et ajoutés au schéma que génère l'ORM pour leur connexion.
- La purge des mesures et des filtres finis : le message `PurgeExpiredRestrictions`, qui ne porte rien, et son
  gestionnaire ; l'horaire `phil_user_blocks` de symfony/scheduler ; la commande `phil:user-blocks:purge`.
- `UserBlocksPrivacy`, avec phil/privacy-bundle et le magasin Doctrine : le module `user_blocks` exporte les mesures que
  tient un membre et ses filtres de mots, jamais les mesures tenues sur lui ; son effacement, idempotent, supprime
  celles-ci, les mesures tenues sur lui comme membre, et ses filtres.
- Les mesures de l'instance (`InstanceBlocks`, `InstanceBlock`) : les administrateurs mettent en sourdine ou ignorent
  un groupe ou un domaine pour tous les membres, jamais un membre ni par un blocage, 1 000 au plus ; chaque membre en
  lève une pour lui-même et la reprend. `InstanceAwareUserBlocksStore` les ajoute à `viewerFilter()` et à
  `recipientsToNotify()`, la mesure propre d'un membre sur la même cible l'emportant ; leurs deux tables
  `<prefix>instance_block` et `<prefix>instance_lift`, magasins Doctrine et en mémoire, l'option `instance.enabled` et
  la commande `phil:user-blocks:instance`.
- La page de réglages du membre, `settings.enabled` : ses mesures levées une à une, ses filtres de mots ajoutés et
  retirés, les mesures de l'instance levées pour lui-même ; jeton CSRF et `Sec-Fetch-Site` vérifiés, 303 après un
  changement, 422 avec ce qui ne va pas pour un filtre refusé, jamais en cache ; textes en anglais et en français. Le
  membre est l'identifiant d'utilisateur du jeton, ou celui que donne le service `settings.current_member`.
- Les vérifications de gabarits `user_blocks_can_interact()`, `user_blocks_verdict()` et `user_blocks_measure()`, le
  filtre du lecteur compilé une fois par requête ; un membre bloqué ne se voit plus offrir de répondre à un message
  envoyé avant le blocage ni d'y réagir (Lemmy CVE-2026-54741).
- `SeverOnBlock` et `SeversOnBlockInterface` : quand un membre en bloque un autre, chaque fonctionnalité étiquetée
  `phil_user_blocks.severs_on_block` défait ce qui les lie, comme un suivi.
- `UserBlocksPrivacy` exporte les mesures de l'instance qu'un membre a levées, sous `instance_lifts`, et les efface.
- La recette Flex `recipe/0.1` : le bundle inscrit, sa configuration avec la purge quotidienne, et les lignes qui
  allument la page de réglages, en commentaire.
- La suite d'intégration sur MySQL 8.4 et PostgreSQL 17 : instants, une sauvegarde qui ne change rien dans une
  transaction, des clés distinctes par la casse et l'accent, la collation binaire sur MySQL, un filtre avec des
  accents, les trois questions de la librairie et la purge, un membre exporté et effacé.
- La documentation dans `doc/` : installation, configuration, stockage, purge, vie privée, points d'extension, tests et
  référence.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
- Un banc d'une mention, d'un avis à 1 000 destinataires et de la page d'un membre sur le magasin Doctrine dans SQLite.
