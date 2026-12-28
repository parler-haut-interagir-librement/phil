<!-- phil-dev source-sha256=116385ea829f79d287d726a635febd4ada87e699da68a3a537a2578b64d387eb -->
# Contenus

## Donner vos contenus

Un contenu est un document UJO de votre application. Un `DocumentProvider` par sorte de contenu les énumère et les
trouve ; l'autoconfiguration l'inscrit. Ici, `ArticleRepository` et ses articles sont les vôtres :

```php
use Phil\TranslationBundle\Application\SourceDocument;
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\Contract\DocumentProvider;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;

final readonly class ArticleDocuments implements DocumentProvider
{
    public function __construct(private ArticleRepository $articles)
    {
    }

    public function references(): iterable
    {
        foreach ($this->articles->ids() as $id) {
            yield 'article:'.$id;
        }
    }

    public function find(string $reference): ?SiteDocument
    {
        $article = str_starts_with($reference, 'article:') ? $this->articles->find(substr($reference, 8)) : null;

        return null === $article ? null : new SiteDocument(
            $reference,
            new SourceDocument($article->content(), LanguageTag::of('en'), $article->title()),
            isPublished: $article->isPublished(),
        );
    }
}
```

`references()` est lue en entier pour numéroter les pages des listes, jusqu'à 10 000 contenus : donnez les
identifiants par une seule requête légère. Une référence compte 1 à 255 lettres, chiffres, `_`, `.`, `:` ou `-`. Un
quatrième argument de `SiteDocument`, `languages`, limite les langues où un contenu est publié.

## Les pages

| Page | À quoi elle sert |
|---|---|
| Traductions | Tous les contenus, avec l'avancement de chaque langue |
| Un contenu | Ses textes, un par ligne, jusqu'à trois langues côte à côte |
| Un texte | La source, la traduction, les autres langues, le glossaire, la mémoire et les vérifications |
| Aperçu | Le contenu affiché avec ses traductions, le texte d'où vous venez surligné, un lien à côté de chaque texte |
| À relire | Les textes qui attendent quelqu'un dans une langue, de tous les contenus |
| Avant de publier | Les contenus qui ne se lisent pas en entier dans une langue |

Chaque page fonctionne sans JavaScript.

## Où en est un texte

| État | Sens |
|---|---|
| Manquant | Aucune traduction |
| Proposé | Par la mémoire, une machine ou une personne, sans que personne l'ait accepté |
| Source changée | La traduction a été écrite pour une source plus ancienne |
| Identique à la source | La traduction répète la source, et personne n'a dit que c'était voulu |
| Identique et voulu | Un nom, par exemple : quelqu'un l'a dit, ou une relecture l'a approuvé |
| Traduit | En attente d'une relecture |
| Relu | Approuvé |

Une langue régionale qui hérite de sa langue parente, comme `fr-CA` de `fr`, montre ce que le public lit : la page dit
*Lu en : français* là où `fr-CA` n'a pas sa propre traduction. La liste *Lus dans une autre langue* rassemble ces
textes, qu'aucun visiteur ne peut signaler puisque la page semble complète.

## Un texte déplacé

Une traduction est rangée avec la place de son texte. Quand un paragraphe est déplacé, ou qu'un autre est ajouté avant
lui, les pages de ce paquet retrouvent sa traduction, mais votre page publique montre la source jusqu'à ce que le contenu
soit préparé : ses textes rangés prennent alors leur nouvelle place. Le premier texte que quelqu'un traduit dans cette
langue le prépare.

Le moment de préparer est au choix de votre site :

- **dès que la source est enregistrée ou publiée**, pour qu'aucun visiteur ne lise la langue d'origine là où une
  traduction existe. Appelez ceci depuis votre application, une langue à la fois ; il écrit dans la base de données :

  ```php
  use Phil\TranslationBundle\Application\Translations;
  use Phil\TranslationMemory\LanguageTag;
  use Phil\TranslationUi\Domain\ValueObject\SiteDocument;

  function prepare(Translations $translations, SiteDocument $document): void
  {
      foreach (['fr', 'fr-CA'] as $language) {
          $translations->prepare($document->reference, $document->source->content, $document->source->language, LanguageTag::of($language));
      }
  }
  ```

- **tout seul**, à la première traduction : rien à écrire, et les textes déplacés sont lus dans la langue d'origine
  jusque-là.

## Deux personnes en même temps

Un formulaire transporte ce que la personne regardait. Si la source ou la traduction a changé depuis, rien n'est
enregistré : la page répond 409, montre ce que dit le texte maintenant, et garde ce que la personne a écrit. *Approuver*
enregistre le texte du champ s'il a été corrigé, puis l'approuve.

## Avant de publier

Le rapport énumère les contenus incomplets dans une langue, ceux qui sont complets seulement grâce à la langue parente,
ceux qui répètent leur source, et ceux qui ne sont pas prévus dans cette langue. Un contenu écrit dans la langue, quelle
que soit sa région, n'y est pas. Il peut se limiter aux contenus pas encore publiés. Il compte des textes ; il ne dit
pas si une loi s'applique.

Demandez-le pour un seul contenu, avant que votre application le publie :

```php
use Phil\TranslationMemory\LanguageTag;
use Phil\TranslationUi\Application\PublicationReport;
use Phil\TranslationUi\Domain\ValueObject\SiteDocument;

function missingInFrench(PublicationReport $report, SiteDocument $document): int
{
    return $report->line($document, LanguageTag::of('fr'))->missing ?? 0;
}
```
