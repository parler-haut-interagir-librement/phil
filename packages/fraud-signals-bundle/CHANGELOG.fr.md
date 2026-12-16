<!-- phil-dev source-sha256=9e9ef2c05b1b3d4caf64327e82c3416e77760deeb5b19d77a43b84ee35379c27 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/fraud-signals-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/). Jusqu'au lancement public
du paquet, scindé vers son dépôt public, ce fichier garde une seule section « Ajouté » qui décrit l'état actuel.

## 0.1.0-alpha - 2026-12-18

### Ajouté

- `PhilFraudSignalsBundle` et sa configuration `phil_fraud_signals` : la politique, ses scores de revue et de retenue
  et ce qui est observé ; écarts de pays, essais de carte, vélocité par fait, listes d'adresses IP et de domaines de
  courriel, chacun vérifié au chargement ; les signaux propres à l'application par autoconfiguration.
- `CacheCounterStore` : les compteurs de vélocité dans un pool de cache que partagent tous les workers, chaque clé
  hachée, comptée sous son verrou quand l'application a une fabrique de verrous, et qui expire avec sa fenêtre.
- `ListFiles` et `ListSource` : une liste lue depuis son fichier, vide avec un avertissement tant qu'elle n'est pas
  téléchargée ; un fichier remplacé d'un bloc, par un fichier de son dossier renommé par-dessus.
- `FetchListsCommand`, `phil:fraud-signals:fetch-lists` : chaque liste à adresse HTTPS téléchargée, 4 Mio au plus,
  vérifiée comme son signal la lit, puis écrite ; une liste en échec garde son fichier.
- La recette Flex : le bundle et une configuration qui observe.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
