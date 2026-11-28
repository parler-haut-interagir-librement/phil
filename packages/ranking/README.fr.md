<!-- phil-dev source-sha256=7036d6c75b9ef399020c6ff375de14a4c3a6db5b134ef2da1513de2d3c7f5d7c -->
# phil/ranking

**Triez fils, idées et questions équitablement, avec des clés explicables qu'une base de données peut stocker : Populaire, Actif, Normalisé, Controversé, Meilleur par période, Meilleur et Nouveaux commentaires.**

phil/ranking est une bibliothèque PHP pure, sans dépendances. Elle transforme les signaux publics d'une entrée — ses
votes, sa publication, sa dernière activité, la taille de sa communauté — en une clé pour chaque tri, trie une liste
selon cette clé et explique la clé terme par terme. Un forum, une boîte à idées, une section de questions et réponses et
une feuille de route publique partagent les mêmes tris, de sorte que les membres retrouvent partout les mêmes ordres.

- **Huit tris aux formules publiées** : Populaire (le score sur un logarithme, réduit de moitié à chaque demi-vie),
  Actif (Populaire à partir de la dernière activité), Normalisé (Populaire divisé par la taille de la communauté, pour
  que les petites communautés ressortent dans une liste mixte), Controversé (beaucoup de votes également partagés), Top
  (le score, généralement sur une période), Meilleur (la borne inférieure de la part des votes pour, de sorte que peu de
  votes comptent moins que beaucoup), Nouveau et Nouveaux commentaires.
- **Aucun signal caché** : seuls les votes, les dates et la taille de la communauté entrent dans une clé. Le temps passé
  sur une page, le survol ou la réputation d'un auteur n'y entrent jamais.
- **Un commentaire tardif ne remet pas une vieille entrée en tête** : une activité ne compte que dans une fenêtre de
  remontée après la publication, deux jours par défaut.
- **Des clés qu'une base de données peut stocker** : une clé est un nombre à virgule flottante qui ne dépend que de
  l'entrée, de la politique et de l'instant donné comme maintenant. Une application la stocke dans une colonne et trie en
  SQL ; une clé décroissante tombe à zéro après un horizon, de sorte qu'un rafraîchissement par lots ne lit que les
  entrées qui n'y sont pas encore.
- **Expliqué aux membres** : `explain()` nomme chaque terme de la formule avec sa valeur.
- **Déterministe et borné** : les égalités reviennent à la publication la plus récente, puis à l'identifiant comparé
  octet par octet ; un appel trie au plus 100 000 entrées par défaut, et les nombres de votes sont bornés pour qu'aucune
  somme ne déborde.

## État

| Partie | État |
|---|---|
| Les huit tris et leurs clés | Implémenté et testé |
| Le tri d'une liste, avec une période | Implémenté et testé |
| L'explication d'une clé | Implémenté et testé |
| Les clés stockées et leur horizon de rafraîchissement | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, une première liste triée. |
| [Tris](doc/fr/sorts.md) | Chaque tri, sa formule, et la politique qui le règle. |
| [Clés stockées](doc/fr/stored-keys.md) | Les clés dans une colonne de base de données, les périodes en SQL, le rafraîchissement par lots. |
| [Points d'extension](doc/fr/extension-points.md) | La politique, un tri à vous, ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests et le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/ranking
```

```php
use Phil\Ranking\Entry;
use Phil\Ranking\Period;
use Phil\Ranking\Ranker;
use Phil\Ranking\Sort;

$ranker = new Ranker();
$now = new DateTimeImmutable();

$entries = [
    new Entry('thread-1', upvotes: 42, downvotes: 3, publishedAt: new DateTimeImmutable('-5 hours')),
    new Entry('thread-2', upvotes: 7, downvotes: 0, publishedAt: new DateTimeImmutable('-1 hour'),
        lastActivityAt: new DateTimeImmutable('-10 minutes')),
];

foreach ($ranker->rank(Sort::Hot, $entries, $now) as $ranked) {
    echo $ranked->position, '. ', $ranked->entry->id, PHP_EOL;
}

$week = $ranker->rank(Sort::Top, $entries, $now, Period::Week);
$why = $ranker->explain(Sort::Hot, $entries[0], $now)->terms;   // ['score' => 39, 'weight' => …, 'age_hours' => …, 'decay' => …]
```

## Prérequis

PHP 8.5 ou une version plus récente.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
