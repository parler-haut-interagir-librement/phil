<!-- phil-dev source-sha256=8ae95db0f188ce8f099a6fce8eceb870066fdfc0dab0f5e90cac7238512b6bb3 -->
# Journal des modifications

[English](CHANGELOG.md)

Tous les changements notables de `phil/profiles-bundle` seront consignés dans ce fichier.

Les mises à jour devraient suivre les principes de [Keep a CHANGELOG](https://keepachangelog.com/).

## Non publié

La prochaine version est la 0.5.0-alpha.

### Sécurité

- Un effacement qui échoue en chemin laisse le profil entier, au lieu de garder seulement les anciens noms : le suivant
  retire tout et émet `ProfileErased`.

### Modifié

- **Rupture.** Les pronoms, la bio, les liens et les champs d'un nouveau profil commencent à `only_me` au lieu de
  `members`, comme le défaut de `default_audience`, et un changement sans audience garde celle de la partie. Les profils
  déjà là ne changent pas. Voir [Mise à niveau depuis 0.4](doc/fr/installation.md#mise-à-niveau-depuis-04).

### Corrigé

- Un champ vidé puis rempli de nouveau garde l'audience choisie par son membre, au lieu de prendre celle par défaut. Le
  champ vidé reste dans sa table, sans sa valeur, et `export()` le donne.
- L'annuaire trouve une valeur dont les accents sont écrits comme des caractères séparés, et classe les noms ainsi écrits
  avec les autres. Voir [Mise à niveau depuis 0.4](doc/fr/installation.md#mise-à-niveau-depuis-04) pour les lignes déjà
  gardées.
- Un nom ou une valeur qui s'allonge en minuscules ou une fois composé ne dépasse plus sa clé, ce que PostgreSQL et MySQL
  refusaient.

## 0.4.0-alpha - 2026-12-29

**À la mise à niveau** : sur MySQL et MariaDB, exécutez la migration que le prochain `doctrine:migrations:diff` écrit,
qui amène les clés à `utf8mb4_bin` et garde chaque ligne ; elle s'arrête si deux d'entre elles ne diffèrent que par des
espaces finales. Voir [Mise à niveau depuis 0.3](doc/fr/installation.md#mise-à-niveau-depuis-03). Sur PostgreSQL, il n'y
a rien à exécuter.

### Sécurité

- Sur MySQL et MariaDB, `ann` ne lit, ne change, n'exporte ni n'efface plus le profil, les champs et les anciens noms
  d'`Ann` : ces colonnes ne fixaient aucune collation, si bien qu'elles ignoraient la casse et les accents.
  `BinaryKeysListener` leur donne `utf8mb4_bin`.
- Ce qui est à un membre n'est jamais lu ni enlevé sous un identifiant qui ne diffère que par des espaces finales, que
  `utf8mb4_bin` ignore : créer le profil du second des deux lève la `UniqueConstraintViolationException` de Doctrine.

### Corrigé

- Les pages n'ont plus de style écrit dans leur code, qu'une politique de sécurité du contenu stricte refusait : leur
  apparence vient de `public/profiles.css`, que `assets:install` publie.
- Les pages suivent le thème sombre de la personne, et une longue adresse se coupe au lieu d'élargir une page de 320
  pixels.

## 0.3.0-alpha - 2026-12-26

### Modifié

- Les dépendances de développement acceptent `phil/privacy-bundle` 0.7, la version mineure qu'ouvre sa branche
  principale, ainsi que 0.6.4.
- Les dépendances de développement nomment `phil/bench`, qui exécute les bancs d'essai.

### Sécurité

- Les liens `rel="me"` d'une page dont l'arbre prendrait trop de mémoire ou de temps ne sont pas lus, comme `HtmlGuard`
  de `phil/safe-http` 0.6.0-alpha, maintenant exigé, le dit avant l'analyse : une telle page ne renvoie pas. Une page de
  9 Kio, 250 éléments de mise en forme laissés ouverts avant 1 700 paragraphes, prenait 180 Mio et tuait le processus
  qui vérifiait les liens d'un membre, ce qu'aucun `catch` ne voit ; des éléments imbriqués ou des attributs le
  retenaient des minutes.

### Ajouté

- `ProfilesPrivacy` : avec `phil/privacy-bundle` 0.6.4 ou plus récent, le profil, les champs et les anciens noms d'un
  membre font partie de ses demandes d'accès et d'effacement, qui les laissaient de côté tant que l'application
  n'écrivait pas les siens.
- `Profiles::export()` donne le profil, les champs et les anciens noms d'un membre, quelle qu'en soit l'audience.

### Corrigé

- `Profiles::erase()` supprime les champs et les anciens noms restés sans profil après un effacement interrompu : le
  suivant s'arrêtait au profil manquant et les gardait.

## 0.2.2-alpha - 2026-12-22

### Sécurité

- Refuse `twig/twig` avant la 3.32.1 quand il est installé : la version de sécurité de Twig du 2026-12-21 corrige les
  avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `CVE-2026-156287` (élevé),
  `CVE-2026-156288`, `CVE-2026-156285` et `CVE-2026-156286`.

## 0.2.1-alpha - 2026-12-18

### Modifié

- Accepte `phil/url` 0.3, la version mineure qu'ouvre sa branche principale, ainsi que 0.2.

## 0.2.0-alpha - 2026-12-16

### Modifié

- `ProfileRepositoryInterface::markVerified()` : marque vérifiés les liens du profil tel qu'il est gardé maintenant,
  lu et écrit en une seule étape atomique, et le rend, ou null quand il n'existe plus ; un dépôt de l'application
  l'implémente. `LinkVerifier` écrit ses marques par elle, et non plus par `save()`.
- Exige `doctrine/dbal` 4.6 directement, pour le mode de verrou de cette lecture ; `doctrine/orm` l'apportait déjà.
- Exige `phil/url` 0.2, la version mineure publiée le 2026-12-15, et aucune plus ancienne.

### Sécurité

- Une vérification de liens ne ramène plus un lien retiré pendant ses requêtes. `LinkVerifier` relisait le profil
  après les requêtes, mais Doctrine répondait de sa carte d'identité, avec les liens d'avant, et l'enregistrement les
  réécrivait : un lien public que le membre venait de retirer revenait sur sa page. Le dépôt Doctrine relit
  maintenant la ligne sous un verrou d'écriture, dans la transaction qui écrit les marques.
- Une redirection ne prête plus sa preuve au lien donné. `HttpLinkChecker` suivait jusqu'à trois redirections, puis
  attribuait à l'adresse donnée par le membre les liens `rel="me"` de la page où il aboutissait, où qu'elle soit, et
  résolvait ses liens relatifs à partir de l'adresse donnée. Une page servie depuis une autre origine que celle du
  lien — hôte, port ou schéma — ne renvoie maintenant vers rien ; seul le passage de `http` à `https` sur le même hôte
  est suivi. Ses liens relatifs sont résolus à partir de l'adresse d'où elle est servie.
- Exige `symfony/http-client` et `symfony/http-foundation` en 8.2.2 : les versions de sécurité de Symfony du 2026-12-16
  corrigent les avis sur les versions antérieures, qui ne sont plus acceptées. Les avis corrigés : `symfony/http-client`
  `CVE-2026-151740` (élevé), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`,
  `CVE-2026-149652`, `CVE-2026-151737`, `CVE-2026-151741` et `CVE-2026-149626` ; `symfony/http-foundation`
  `CVE-2026-149603` (élevé), `CVE-2026-149628` (élevé), `CVE-2026-151726` (élevé), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` et `CVE-2026-150267`.

## 0.1.1-alpha - 2026-12-08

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
