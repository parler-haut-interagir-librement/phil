<!-- phil-dev source-sha256=25ebf59615977c2ba597159cb911d23b364f719956b8e8ab423e9306a59dafce -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/announcement-bar` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.2-alpha.

### Modifié

- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.
- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.1.1-alpha - 2026-12-01

### Sécurité

- Exige `phil/url` 0.1.2-alpha, qui lit un chemin comme l'ouvre un navigateur, pour que `..` et ses encodages ne passent
  plus un préfixe permis ; les versions antérieures ne sont plus acceptées.

## 0.1.0-alpha - 2026-11-29

### Ajouté

- `Announcement` : un message de la barre — un identifiant, une ligne de texte brut sans caractères de contrôle ni de
  remplacement bidirectionnel, un niveau, un lien, une période de son début à sa fin exclue, un public et la
  possibilité de la fermer —, avec l'empreinte de ce que lit le visiteur et sa clé de fermeture.
- `AnnouncementLink` : un chemin du site ou une adresse `http` ou `https` lue par `phil/url`, et son libellé.
- `Level` : info, avertissement ou urgent, leur ordre et le rôle ARIA de la barre, `alert` pour une annonce urgente
  seulement.
- `Audience` et `Visitors` : visiteurs connectés ou invités, rôles, chemins inclus et exclus aux frontières de segment,
  et étiquettes de langue avec leurs variantes.
- `Visitor` : le chemin, la connexion, les rôles, la langue et les fermetures du visiteur d'une page.
- `Board` : les annonces dans l'ordre des éditeurs, placées avant ou après les autres ; l'annonce affichée à un
  visiteur, le niveau le plus pressant d'abord, toutes les annonces affichées, et le prochain instant où la barre peut
  changer.
- `Dismissals` : les annonces qu'un visiteur a fermées, par version, au plus 50, conservées en un court texte relu dans
  une limite de taille sans jamais échouer.
- Les exceptions `InvalidAnnouncement` et `InvalidPlacement`, sous `AnnouncementBarExceptionInterface`.
- La cible de fuzzing des fermetures conservées, et le banc d'essai d'une page sur un tableau de 500 annonces.
- Le squelette du paquet : `composer.json`, `phil-dev.php` et `composer-dependency-analyser.php`.
- La documentation dans `doc/`, un fichier par sujet, indexée par le README.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
