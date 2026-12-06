<!-- phil-dev source-sha256=ef52d0d08f4830b0e63e4400caf43ef530bd98f222007744a8f5f4f39e360998 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/wiki-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## 0.1.0-alpha - 2026-12-08

### Ajouté

- Des pages dans des wikis que l'application nomme, avec titres, slugs translittérés par symfony/string (un titre écrit
  en ASCII seul reçoit le même slug en quelques appels de chaînes, sans lui), et leur contenu en documents UJO
  (Universal JSON Output) vérifiés par `phil/ujo`, d'au plus 1 Mio.
- Des révisions complètes : chaque enregistrement garde la page entière, son auteur, son titre et un résumé ; une
  modification nomme la révision sur laquelle elle a été faite et est refusée quand une plus récente est venue
  entre-temps.
- Des enregistrements automatiques qui modifient la dernière révision de l'auteur dans une fenêtre, pour les éditeurs
  collaboratifs.
- L'historique d'une page, les comparaisons de deux révisions par `phil/text-diff`, en changements ou en HTML, et la
  restauration d'une révision comme une nouvelle.
- Des renommages qui laissent l'ancien slug rediriger vers la page.
- Un arbre libre : pages avant ou après leurs frères, déplacées avec leur sous-arbre, enfants confiés au parent quand
  une page est supprimée, une profondeur maximale et des noms de niveaux facultatifs.
- Des pages protégées, et des catégories trouvées quelle que soit leur casse.
- Des liens `[[Titre]]`, `[[Titre|libellé]]` et `[[Titre#ancre]]`, indexés à chaque enregistrement : rétroliens, pages
  voulues, orphelines, et suggestions pour un titre mal tapé.
- `TitleLinker` : les titres des autres pages proposés et liés sur demande, hors des intertitres, du code et des liens.
- `WikiLinkRenderer` : les liens d'un HTML rendu changés en ancres, les pages manquantes marquées `is-wanted`.
- Des listes qui ne portent que les pages que la politique laisse lire au lecteur ; `WikiPolicyInterface` et
  `OpenWikiPolicy`.
- Des événements PSR-14 aux identifiants seulement : `PageCreated`, `PageRevised`, `PageMoved`, `PageProtected`,
  `PageDeleted`.
- Les révisions d'un compte effacé données à un membre de remplacement.
- `DoctrineWikiRepository`, mappé par attributs, et `InMemoryWikiRepository`.
- `WikiBlockStore` : le magasin de blocs de `phil/edit-lock-bundle`, quand il est installé.
- La configuration `phil_wiki`, la documentation dans `doc/`, une cible de fuzzing et un banc d'essai.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
- Instants gardés en UTC : chaque colonne de date est associée au type `datetime_utc_immutable` et les requêtes qui
  comparent des instants passent le même type, quel que soit le fuseau du processus PHP.
