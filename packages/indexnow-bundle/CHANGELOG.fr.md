<!-- phil-dev source-sha256=4eac38f0339ce46bc3a49243c46b9cb771b8a41ed78c58f7868892525a69ebf3 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/indexnow-bundle` sont consignés dans ce fichier.

Les mises à jour suivent les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.0-alpha.

### Ajouté

- `PhilIndexnowBundle` et sa configuration `phil_indexnow` : les sites et leurs clés, lues dans les secrets à
  l'exécution, le point d'accès, l'attente et le client HTTP de `HttpSubmissionSender` ; le service `IndexNow` public,
  journalisé sur le canal Monolog `indexnow`.
- `KeyFileController` et `config/routes.php` : le fichier de clé de l'hôte demandé à `/{key}.txt`, ou sous le préfixe
  d'un `key_location`, en `text/plain` gardé un jour ; 404 pour toute autre clé, tout autre hôte ou chemin.
- `IndexNowListener` de `phil/indexnow` sur `PagePublished` et `PageRetired` de `phil/publishing`.
- `FlushIndexNow` : la file envoyée après la réponse (`kernel.terminate`), une commande et chaque message qu'un
  travailleur Messenger traite, en dernier parmi les écouteurs, seulement quand elle contient une adresse ; après un
  échec, une minute plus tard, puis de moins en moins souvent jusqu'à une heure ; ce qui tourne mal est journalisé et ne
  fait échouer ni la commande ni le message.
- La recette Flex `recipe/0.1` : le bundle, sa configuration éteinte en `dev` et en `test`, la route et
  `INDEXNOW_KEY`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README, avec son miroir français.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
