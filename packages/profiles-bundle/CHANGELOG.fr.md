<!-- phil-dev source-sha256=342cb854ef936a1dc430313d1f4632ce15efad093715284ba04b7ee256c63c7f -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/profiles-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.1.1-alpha.

### Ajouté

- Les gabarits Twig `@PhilProfiles/profile.html.twig` et `directory.html.twig`, avec leur propre mise en page et
  leurs messages anglais et français dans le domaine `phil_profiles` : seuls les liens vérifiés sont marqués
  `rel="me"`, le propriétaire voit à qui chaque champ se montre, les étiquettes des champs viennent du domaine
  `phil_profiles_fields` de l'application, et la `Person` de schema.org est encodée pour qu'aucun texte d'un membre
  ne ferme son élément script.

### Modifié

- Exige `phil/url` 0.1.6-alpha, publiée en même temps que cette version ; les versions antérieures ne sont plus
  acceptées.

## 0.1.0-alpha - 2026-12-02

### Ajouté

- Un profil par membre : le nom sous lequel il se présente, des pronoms dans une partie à part, une bio en texte brut
  et jusqu'à dix liens, chaque partie avec son audience — `public`, `members` ou `only_me` — et la page avec la sienne ;
  une partie est montrée quand les deux admettent le lecteur.
- Des champs que l'application déclare dans `fields` : une ligne, un texte, une adresse Web lue par `phil/url` ou un
  choix, chacun avec sa borne, l'indication que l'annuaire filtre dessus et l'audience qu'une valeur reçoit par
  défaut ; cinquante au plus.
- `ProfilePages::view()` : la page vue par un lecteur — un visiteur, un membre, son propriétaire ou un modérateur, qui
  ouvre n'importe quelle page mais ne lit jamais une partie gardée pour son propriétaire.
- Un profil caché à un lecteur au-delà de son audience par `ProfileAccessInterface` : par les blocages de
  `phil/user-blocks` avec `user_blocks`, ou par la règle propre à l'application.
- `ProfilePages::directory()` : les profils que leurs membres inscrivent, par nom, filtrés sur cinq champs filtrables
  au plus, comparés sans tenir compte de la casse, seulement à travers les valeurs que le lecteur voit.
- `ProfilePages::personJsonLd()` : le schema.org `Person` d'une page publique, avec sa bio publique et ses liens
  publics dont on a constaté le renvoi.
- La vérification des liens par `rel="me"` avec `LinkVerifier`, activée par `link_verification` : la page liée est
  récupérée par le client HTTP de Symfony tenu à l'écart des réseaux privés, lue jusqu'à 512 Kio, son HTML analysé
  comme le fait un navigateur ; un lien qui ne renvoie plus perd sa marque. Le lecteur des liens `rel="me"` a une cible
  de fuzzing.
- Les noms qu'un membre a portés, gardés à chaque changement de nom jusqu'à `name_history` et lisibles par un
  modérateur seulement.
- `Profiles::erase()` : le profil, ses champs et son historique de noms supprimés.
- Des dépôts Doctrine et en mémoire, avec le mapping d'attributs Doctrine ajouté à l'ORM : `phil_profiles_profile`,
  `phil_profiles_field` et `phil_profiles_name_change`.
- Des événements PSR-14 qui ne portent que des identifiants : `ProfileCreated`, `ProfileUpdated`,
  `DisplayNameChanged`, `ProfileErased`.
- Un banc d'essai de la page à cinquante champs, d'une page de l'annuaire parmi 2 000 profils et de la lecture d'une
  page de 512 Kio.
- `CONTRIBUTING.md`, `SECURITY.md` et `CODE_OF_CONDUCT.md`, chacun avec son jumeau français à côté.
