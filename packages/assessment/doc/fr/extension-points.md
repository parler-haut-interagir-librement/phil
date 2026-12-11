<!-- phil-dev source-sha256=cf9b0ec81f1fb25c9b261ffc8be146d524c7ec7a1eb34019925ffc528b14f859 -->
# Points d'extension

La bibliothèque est dans ses versions `0.x` : les ports, les objets-valeurs et les exceptions peuvent changer dans une
version mineure, ce que dit le journal des modifications. Ils sont destinés à être stables à partir de la `1.0`.

| Port | Implémenté par | Rôle |
|---|---|---|
| `Bank\QuestionRepository` | `InMemoryQuestionRepository`, ou le stockage de l'application | garde les versions des questions et des stimuli |
| `Interaction\Interaction` | les neuf interactions, ou une interaction propre à l'application | lit, note et montre un genre de question |
| `ImportWizard\Contract\ImportTarget` | `Import\QuestionImportTarget` | écrit les lignes du fichier CSV dans la banque |

## Le dépôt

Un stockage implémente `QuestionRepository` : la dernière version d'une question et d'un stimulus, une version par son
numéro, et l'ajout d'une version. Il refuse une version qui existe — une clé unique sur l'identifiant et le numéro y
suffit —, de sorte que deux corrections enregistrées en même temps ne s'écrasent jamais. Un stockage qui garde une
question par ligne écrit `QuestionFormat::toArray()` et la relit avec `QuestionFormat::fromArray()`.

```php
use Phil\Assessment\Bank\QuestionRepository;
use Phil\Assessment\Format\QuestionFormat;
use Phil\Assessment\Question\Question;

final readonly class SqlQuestionRepository implements QuestionRepository
{
    public function add(Question $question): void
    {
        $this->insert('questions', ['id' => $question->id, 'version' => $question->version, 'definition' => json_encode(QuestionFormat::toArray($question), \JSON_THROW_ON_ERROR)]);
    }

    // latest(), find(), latestStimulus(), findStimulus(), addStimulus()…
}
```

## Les tentatives

La bibliothèque ne garde aucune tentative : une application stocke ce qu'écrit `AttemptFormat::toArray()` et le relit
avec `AttemptFormat::fromArray()`, avec les colonnes selon lesquelles elle cherche — l'évaluation, la personne,
l'échéance, la fin. Une tentative est immuable ; deux requêtes qui modifient la même tentative en même temps se
distinguent par le stockage, avec une révision comparée à chaque écriture.

## Une interaction maison

Un type de question au-delà des neuf implémente `Interaction`. Le format d'échange ne lit que les neuf ; l'interaction
propre à une application circule dans son propre format, ou par un adaptateur. Une interaction tient les promesses des
autres : `answer()` lance `InvalidAnswer` avec un court code, `score()` est déterministe et expliqué par ses étapes,
`presentation()` ne contient jamais les réponses attendues.

## Un adaptateur QTI

QTI 3.0 est la liste de contrôle du vocabulaire. Un adaptateur qui lit ou écrit QTI associe ses éléments aux neuf
interactions et ses tests aux évaluations, et vit dans un paquet à part, nommé d'après ce qu'il adapte.
