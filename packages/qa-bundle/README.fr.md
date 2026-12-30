<!-- phil-dev source-sha256=73f0edf7d2f36810740b20f6ada9b58307d2c78a3cbc3f052a4931aab18356d2 -->
# phil/qa-bundle

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/qa-bundle/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/qa-bundle)

**Questions et réponses dans une application Symfony : des votes sans votes contre, une seule réponse acceptée, des
doublons fermés vers leur question canonique, un ordre Hot que la base de données sait trier, et la reconnaissance des
membres utiles.**

phil/qa-bundle est un bundle Symfony. Un membre pose une question dans une **section** — un cours, un groupe, une
catégorie —, d'autres y répondent et votent pour les messages utiles, et l'auteur accepte la réponse qui a réglé son
problème. Les modérateurs ferment les questions qui en répètent une autre, et la page montre d'abord la réponse
acceptée, puis les autres par votes.

- **Des votes pour, jamais contre** : un vote par membre et par message, jamais pour le sien ; un message que personne
  ne trouve utile reste en bas. Le compte est relu à partir des votes après chaque changement, de sorte que deux votes
  simultanés n'en perdent jamais un.
- **Une seule réponse acceptée**, par l'auteur de la question ou par un modérateur à sa place ; en accepter une autre
  remplace la première.
- **Des doublons fermés vers leur question canonique**, jamais vers une chaîne de doublons ; des motifs de fermeture
  que le membre peut lire.
- **Des ordres communs aux autres pages communautaires** : Newest, Active, Unanswered, Top et Hot — la clé de
  `phil/ranking`, stockée et rafraîchie par lots bornés, de sorte que la base de données trie ; les réponses selon le
  tri Best, où quelques votes comptent moins que beaucoup.
- **Reconnaissance** : un vote ou une réponse acceptée reconnaît son auteur par une seule interface ; avec
  `phil/reputation`, elle devient de la réputation sous son plafond quotidien, et le retrait reprend exactement ce qui
  a été donné.
- **Blocages**, avec `phil/user-blocks` : deux membres dont l'un bloque l'autre ne répondent ni ne votent sur les
  messages l'un de l'autre.
- **Données structurées** : le `QAPage` de schema.org d'une page, échappé pour son élément `<script>`.
- **Effacement** : les votes d'un membre effacé sont retirés et ses messages confiés à un remplaçant, de sorte que les
  réponses des autres gardent leur question.
- **Sûr et borné** : les membres sont des identifiants, jamais des adresses courriel ; les titres, les corps, les
  réponses par question, les listes et les lots sont bornés ; les événements ne portent que des identifiants ; les
  services ne gardent aucun état entre deux appels.

## État

| Partie | État |
|---|---|
| Questions : poser, réviser, fermer avec un motif, doublons vers la question canonique, rouvrir, supprimer | Implémenté et testé |
| Réponses : une par membre par défaut, réviser, supprimer, la réponse acceptée | Implémenté et testé |
| Votes sans votes contre, et les reconnaissances qu'ils donnent | Implémenté et testé |
| Listes par Newest, Active, Unanswered, Top et Hot ; la page avec les réponses par votes | Implémenté et testé |
| Clés Hot stockées et rafraîchies par lots ; un rappel pour accepter une réponse | Implémenté et testé |
| Le `QAPage` de schema.org | Implémenté et testé |
| Oublier un membre effacé | Implémenté et testé |
| Intégrations de `phil/reputation` et de `phil/user-blocks` | Implémenté et testé |
| Gabarits Twig de la liste et de la page, en anglais et en français | Implémenté et testé |
| Magasins Doctrine et mémoire ; la configuration du bundle `phil_qa` | Implémenté et testé |
| Les questions, les réponses et les votes d'un membre dans l'export et l'effacement de ses données, avec phil/privacy-bundle | Implémenté et testé |

## Documentation

| Document | Contenu |
|---|---|
| [Installation](doc/fr/installation.md) | Les prérequis, l'installation, les tables, la modération, la réputation et les tâches planifiées. |
| [Configuration](doc/fr/configuration.md) | Chaque option, avec un exemple. |
| [Questions et réponses](doc/fr/questions-and-answers.md) | Qui fait quoi, les réponses, la réponse acceptée, la fermeture et les doublons, les pages, les données structurées, la politique, les événements, les tâches planifiées, l'effacement. |
| [Votes et réputation](doc/fr/votes-and-reputation.md) | Les votes, les reconnaissances qu'ils donnent, et `phil/reputation`. |
| [Gabarits](doc/fr/templates.md) | Les gabarits Twig de la liste et de la page, leurs variables et leurs blocs. |
| [Points d'extension](doc/fr/extension-points.md) | Les services à remplacer, les événements à écouter, et quand c'est stable. |
| [Tests](doc/fr/testing.md) | Les tests et le banc d'essai du bundle, et le test du code qui l'utilise. |
| [Référence](doc/fr/reference.md) | Chaque classe et chaque service du bundle. |

## Démarrage rapide

```php
// config/bundles.php
Phil\QaBundle\PhilQaBundle::class => ['all' => true],
```

```yaml
# config/packages/phil_qa.yaml
phil_qa:
    moderators: [member-1]
```

```php
use Phil\QaBundle\Application\Answers;
use Phil\QaBundle\Application\QaPages;
use Phil\QaBundle\Application\Questions;
use Phil\QaBundle\Application\Votes;

$question = $questions->ask('member-7', 'course-12', 'How do I read a stack trace?', 'It prints forty lines.');
$answer = $answers->answer($question->id(), 'member-3', 'Read it from the bottom up.');
$votes->vote($answer->id(), 'member-9');
$answers->accept($answer->id(), 'member-7');

$page = $pages->page($question->id());   // the accepted answer first, then the others by votes
```

## Prérequis

PHP 8.5 ou une version plus récente avec `ext-mbstring`, Symfony 8.2 ou une version plus récente, et Doctrine ORM 3.8
ou une version plus récente pour le magasin Doctrine.

## Contribuer

Les contributions sont les bienvenues sur le monodépôt de PHIL : lisez le [guide de contribution](CONTRIBUTING.md) et
le [code de conduite](CODE_OF_CONDUCT.md), en anglais. Signalez une vulnérabilité en privé, comme l'explique la
[politique de sécurité](SECURITY.md), jamais dans un ticket public.

## Licence

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. Voir [LICENSE](LICENSE).
