<!-- phil-dev source-sha256=cde8ca5dc6bd6413c0cc19449967c87331ca3fd25140fc5f0310286b2172d756 -->
# phil/profiles-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/profiles-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/profiles-bundle)

**Les pages de profil des membres dans Symfony : chaque partie montrée à l'audience que choisit son membre, des champs
déclarés, un annuaire sur adhésion, des liens vérifiés par rel="me".**

phil/profiles-bundle est un bundle Symfony pour la page publique d'un membre : le nom sous lequel il se présente, ses
pronoms, une bio, ses liens et les champs que l'application offre — une ville, un site Web, un niveau. Le membre décide
qui voit chaque partie ; la page ne montre à un lecteur que ce qui l'admet.

- **Une audience par partie** : la page, les pronoms, la bio, les liens et chaque champ ont la leur — `public`,
  `members` ou `only_me`. Une partie est montrée quand la page et la partie admettent toutes deux le lecteur ; un membre
  cache donc la page aux visiteurs non connectés en la réglant à `members`.
- **Les modérateurs voient la page, pas les parties privées** : un modérateur ouvre une page quelle que soit son
  audience, et ne lit jamais une partie que son membre garde pour lui.
- **Un profil caché aux membres que son propriétaire bloque** : avec `phil/user-blocks`, un blocage cache le profil au
  membre bloqué, qui lit qu'il n'y a aucun profil ; une sourdine ou un « ignorer » ne cache rien.
- **Des champs que l'application déclare** : une ligne, un texte, une adresse Web ou un choix, chacun avec sa borne et
  l'audience qu'une valeur reçoit par défaut. Une adresse est lue par `phil/url` et gardée sous sa forme canonique.
- **Un annuaire où le membre s'inscrit** : fermé tant qu'il ne l'ouvre pas, trié par nom, filtré seulement sur les
  champs que l'application rend filtrables et seulement à travers les valeurs que le lecteur peut voir. Rien n'y est
  trié par dernière visite ni par réputation.
- **Les pronoms dans une partie à part**, jamais mêlés au nom.
- **Des liens vérifiés par `rel="me"`** : un lien est marqué vérifié quand sa page renvoie vers la page du profil, lue
  comme un navigateur analyse le HTML ; les requêtes passent par le client HTTP de Symfony tenu à l'écart des réseaux
  privés.
- **schema.org `Person` pour une page publique seulement** : le nom, l'adresse de la page, la bio publique et les liens
  publics dont on a constaté le renvoi.
- **Les noms qu'un membre a portés, pour les modérateurs** : un changement de nom garde le nom quitté, jusqu'à une
  borne, lisible par un modérateur seulement.
- **Export et effacement** : `export()` donne le profil, ses champs et son historique de noms, `erase()` les supprime ;
  les deux se joignent aux demandes de `phil/privacy-bundle` quand il est installé.
- **Des événements qui ne portent que des identifiants**, PSR-14, et des services qui ne gardent rien d'une requête à
  l'autre.

## État

| Partie | État |
|---|---|
| Les profils, les parties et leurs audiences, l'audience de la page | Implémenté et testé |
| Les champs déclarés par l'application : ligne, texte, adresse, choix | Implémenté et testé |
| La page vue par un lecteur, l'annuaire et ses filtres | Implémenté et testé |
| Les blocages de `phil/user-blocks`, ou la règle d'accès de l'application | Implémenté et testé |
| Vérification des liens par `rel="me"`, schema.org `Person` | Implémenté et testé |
| Historique des noms pour les modérateurs, export et effacement | Implémenté et testé |
| Dépôts Doctrine et en mémoire, événements PSR-14 | Implémenté et testé |
| Gabarits Twig de la page et de l'annuaire, en anglais et en français | Implémenté et testé |
| Avatars, carte de profil au survol | Non écrit |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Profils](doc/fr/profiles.md) | Les audiences, les parties, les champs, la page, l'annuaire, l'historique des noms, l'effacement. |
| [Vérification des liens](doc/fr/link-verification.md) | Comment un lien est vérifié par `rel="me"`, ses bornes et où l'exécuter. |
| [Gabarits](doc/fr/templates.md) | Les gabarits Twig de la page et de l'annuaire, leurs variables et leurs blocs. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer et les événements. |
| [Tests](doc/fr/testing.md) | Les tests du bundle, et comment tester le code qui utilise des profils. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\ProfilesBundle\PhilProfilesBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_profiles.yaml
phil_profiles:
    fields:
        city: { type: line, max_length: 80, filterable: true }
        website: { type: url, default_audience: public }
    user_blocks: Phil\UserBlocks\UserBlocks
```

```php
use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\ProfilesBundle\Application\Profiles;
use Phil\ProfilesBundle\Domain\Enum\Audience;
use Phil\ProfilesBundle\Domain\ValueObject\Viewer;

$profiles->create('member-17', 'Ana Lopes', Audience::Public);
$profiles->changePronouns('member-17', 'she/her', Audience::Public);
$profiles->changeField('member-17', 'city', 'Laval');            // members only, by default
$profiles->list('member-17', true);                              // in the directory

$view = $pages->view('member-17', Viewer::visitor());            // the name, the pronouns, no city
$found = $pages->directory(Viewer::member('member-42'), ['city' => 'laval']);
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-dom` et `ext-mbstring`, Symfony 8.2.2 ou une version plus récente, et
Doctrine ORM 3.8 ou une version plus récente pour le dépôt Doctrine.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
