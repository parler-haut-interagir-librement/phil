<!-- phil-dev source-sha256=aaae1319a9d328acbaba79da3bf7a79266bd1fdb504968d85852ed95e3bae092 -->
# phil/watched-words

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/watched-words/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/watched-words)

**Gardez les insultes, le pourriel et les expressions interdites hors des publications : des mots surveillés qui
bloquent, retiennent, signalent, censurent, remplacent, lient ou étiquettent, et qui voient à travers le leetspeak.**

phil/watched-words est une bibliothèque PHP simple. Un site garde une liste de mots surveillés, chacun avec ce qu'il
faut faire quand il apparaît, et y compare chaque publication, commentaire, message ou profil avant de le publier. Le
résultat dit si le texte est publié, retenu pour un modérateur ou refusé, quelles étiquettes il reçoit et comment ses
mots sont réécrits.

- **Sept actions** : bloquer le texte, le retenir pour approbation, le signaler aux modérateurs, censurer les mots, les
  remplacer, en faire un lien ou étiqueter le texte. Une même liste les mélange librement ; un blocage l'emporte sur
  une rétention, une rétention sur la publication.
- **Mots entiers par défaut** : `ass` ne correspond jamais au milieu de `class` ni de `assassin`. Un `*` remplace
  n'importe quelles lettres à l'intérieur d'un mot, si bien que `*spam*` attrape `spammers` ; une expression de
  plusieurs mots correspond à travers les espaces et la ponctuation, et un `*` seul remplace n'importe quel mot d'une
  expression.
- **Voit à travers l'évasion** : la casse, les accents, les lettres pleine chasse et mathématiques, les caractères
  invisibles de largeur nulle, le leetspeak (`$h!7`), les lettres étirées (`fuuuck`, tandis que `cool` exige toujours
  ses deux o) et les lettres cyrilliques ou grecques dessinées comme des lettres latines. Chaque astuce peut être
  désactivée.
- **Mots permis** : avec `scunthorpe` permis, une entrée `*cunt*` laisse la ville tranquille ; une correspondance
  située à l'intérieur d'un mot ou d'une expression permis est écartée.
- **La casse quand elle compte** : une entrée peut comparer le mot tel que tapé, de sorte que `NASA` est attrapé et
  `nasa` ne l'est pas.
- **Expressions régulières comprises** : une entrée peut être une expression PCRE, vérifiée à l'enregistrement ; une
  expression qui abandonne devant un texte piégé fait retenir le texte pour un modérateur au lieu de le laisser passer.
- **Un bouton d'essai** : `Scanner::test()` essaie une entrée en brouillon sur un exemple de texte et montre ce
  qu'elle attraperait.
- **Réécriture sûre** : les mots censurés, remplacés et liés reviennent en segments de texte brut et en liens http ou
  https normalisés, que le moteur de rendu échappe, jamais en balisage.
- **Borné et rapide** : les mots sont cherchés par leurs lettres repliées, si bien qu'une publication de quelques
  centaines de mots se balaie en environ une demi-milliseconde contre mille entrées ; les textes, les listes, les
  motifs et les correspondances ont tous des limites. Le scanner ne garde aucun état entre deux balayages, ce qui est
  sûr dans un *worker* à longue durée de vie.
- **JSON versionné** : une liste s'encode en un petit objet JSON avec sa version, pour une colonne de réglages ou une
  exportation ; le décodage vérifie chaque champ, dans une limite de taille.

## État

| Partie | État |
|---|---|
| Entrées : mots, expressions, jokers, expressions régulières, casse | Implémenté et testé |
| Les sept actions, le résultat d'un texte et ses étiquettes | Implémenté et testé |
| Évasion : casse, accents, formes de compatibilité, caractères invisibles, leetspeak, répétitions, sosies, et lettres espacées sur demande | Implémenté et testé |
| Mots permis | Implémenté et testé |
| Réécriture en segments de texte brut et de lien | Implémenté et testé |
| Le codec JSON des listes de surveillance | Implémenté, testé et soumis au fuzzing |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, un premier balayage. |
| [Motifs](doc/fr/patterns.md) | Mots, expressions, jokers, expressions régulières, casse et mots permis. |
| [Évasion](doc/fr/evasion.md) | Comment les mots sont repliés avant d'être comparés, et ce qui n'est pas déjoué. |
| [Actions et résultats](doc/fr/actions.md) | Ce que fait chaque action, le résultat d'un texte, la réécriture et ses segments. |
| [Stockage](doc/fr/storage.md) | Le codec JSON et les colonnes d'une entrée. |
| [Points d'extension](doc/fr/extension-points.md) | Ce qu'une application peut remplacer ou ajuster, et ce qui est stable. |
| [Tests](doc/fr/testing.md) | Les tests, la cible de fuzzing et le banc d'essai. |
| [Référence](doc/fr/reference.md) | Chaque type public, avec son rôle. |

## Démarrage rapide

```sh
composer require phil/watched-words
```

```php
use Phil\WatchedWords\Action;
use Phil\WatchedWords\Outcome;
use Phil\WatchedWords\Scanner;
use Phil\WatchedWords\WatchedWord;
use Phil\WatchedWords\WatchList;

$list = new WatchList([
    new WatchedWord('12', 'fuck', Action::Block),
    new WatchedWord('13', '*cunt*', Action::Censor),
    new WatchedWord('14', 'free crypto', Action::Hold),
    new WatchedWord('15', 'faq', Action::Link, 'https://example.com/faq'),
    new WatchedWord('16', 'spoiler*', Action::Tag, 'spoilers'),
], allowed: ['scunthorpe']);

$scanner = new Scanner($list);           // compile once, scan every text
$result = $scanner->scan($post->body);

match ($result->outcome()) {
    Outcome::Block => $form->addError('Please rephrase: '.$result->hitsFor(Action::Block)[0]->text),
    Outcome::Hold => $queue->holdForApproval($post->id),
    Outcome::Publish => $post->publish($result->segments(), $result->tags()),
};
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring` ; `phil/url` pour les adresses des liens, et
`symfony/polyfill-intl-normalizer` là où `ext-intl` manque.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
