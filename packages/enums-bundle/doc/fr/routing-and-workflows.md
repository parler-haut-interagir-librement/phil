<!-- phil-dev source-sha256=3d9ca448b6fd5b77c7df6919bdbe65d87a3f0ab140c157a0953420f9151dda7c -->
# Routage, expressions et workflows

Hors des formulaires et des gabarits, les déclarations d'une enum comptent à trois endroits : un argument de contrôleur
lu à partir de la route, les expressions de la sécurité, du routage et de la validation, et Symfony Workflow.

## Arguments de contrôleur : #[ParseEnum]

Symfony lit une enum à valeurs dans un attribut de route par sa valeur exacte. `#[ParseEnum]` la lit comme le fait
`parse()` (par valeur, puis par nom, puis par `#[Alias]`), pour qu'une URL continue de fonctionner après le renommage
d'une valeur :

```php
use Phil\EnumsBundle\Infrastructure\Http\ParseEnum;

#[Route('/orders/{status}')]
public function list(#[ParseEnum(ignoreCase: true)] OrderStatus $status): Response
```

| Option | Valeur par défaut | Signification |
|---|---|---|
| `attribute` | le nom de l'argument | L'attribut de route à lire. |
| `ignoreCase` | `false` | Compare sans tenir compte de la casse des lettres ASCII. |

- **Une valeur qui n'est aucun cas donne une erreur 404**, comme une ressource absente. Il en va de même pour une valeur
  manquante, sauf si l'argument est nullable : il reçoit alors `null`.
- **N'importe quelle enum**, pure ou à valeurs, avec ou sans `AsParsableEnumTrait`.
- **Un argument qui n'est pas typé par une enum est une erreur** du contrôleur et lance une `LogicException`.

Il est enregistré avec `symfony/http-kernel`, sous forme de résolveur que l'attribut cible par son nom : il ne s'exécute
jamais pour un argument sans l'attribut.

## Fonctions d'expression

Elles sont enregistrées avec `symfony/expression-language` pour les expressions de la sécurité (`is_granted` avec une
expression), du routage (`condition`), de la validation (`Expression`), des attributs de contrôleur (`#[Cache]`,
`#[RateLimit]`, `#[Lock]`) et des gardes de workflow :

| Fonction | Retourne |
|---|---|
| `enum_meta(case, 'App\\Enum\\Color')` | La valeur d'une méta-propriété sur le cas. |
| `enum_in_group(case, 'staff', …)` | Si le cas appartient à l'un des groupes ; `false` pour `null`. |
| `enum_from(value, 'App\\Enum\\OrderStatus')` | Le cas d'une valeur (un nom pour une enum pure), ou `null`. |

```php
$routes->add('open_orders', '/orders/{status}')
    ->condition("enum_in_group(enum_from(params['status'], 'App\\\\Enum\\\\OrderStatus'), 'open')");
```

**`enum_from()` et `enum_meta()` ne prennent que les classes d'une liste.** Leur classe est une chaîne, qu'une
expression peut lire dans une variable ou une requête : une classe hors de la liste lève une `RuntimeException` du
composant avant d'être chargée. La liste contient `App\Enum\*` par défaut, et `*` correspond à tout caractère sauf
`::` : les enums de chaque espace de noms sous `App\Enum` sont donc permises. Les méta-propriétés de `phil/enums` et du
bundle — `Label`, `Group`, `Color`, `Icon`… — sont toujours permises à `enum_meta()`.

```yaml
phil_enums:
    expression_language:
        allowed_classes: ['App\Enum\*', 'App\Billing\InvoiceStatus']
```

**Un cas par sa constante** se lit par la fonction `enum()` du `ConstantFunctionProvider` de Symfony, que les langages
d'expression du framework enregistrent : `enum('App\\Enum\\OrderStatus::Paid')`. Le `enum()` natif du langage est
déprécié depuis Symfony 8.2. Dans un `ExpressionLanguage` à vous, enregistrez le fournisseur à côté de celui du bundle,
avec la même liste : une entrée écrite pour les constantes, `App\Enum\*::*`, est lue par `EnumsExpressionProvider`
comme sa partie de classe.

```php
use Phil\EnumsBundle\Infrastructure\ExpressionLanguage\EnumsExpressionProvider;
use Symfony\Component\ExpressionLanguage\ConstantFunctionProvider;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

$allowed = ['App\Enum\*::*'];
$language = new ExpressionLanguage(null, [new ConstantFunctionProvider($allowed), new EnumsExpressionProvider($allowed)]);
$language->evaluate("enum_from(status, 'App\\\\Enum\\\\OrderStatus') === enum('App\\\\Enum\\\\OrderStatus::Paid')", ['status' => 'paid']);
```

Le `bin/console lint:expressions` de Symfony connaît ces fonctions partout où il vérifie une expression — les attributs
des contrôleurs, le `allow_if` d'`access_control`, les gardes des workflows — : une expression qui les appelle passe, et
une qui les orthographie mal échoue en indiquant l'endroit où elle est écrite.

## Workflows tirés des transitions

Une enum dont les cas déclarent `#[TransitionsTo]` décrit déjà une machine à états. Le bundle la donne à
FrameworkBundle, pour que les gardes, les événements, l'historique et la piste d'audit de Symfony Workflow s'y
appliquent :

```yaml
phil_enums:
    workflows:
        order:
            enum: App\Order\OrderStatus
            supports: [App\Order\Order]
            property: status          # the default
```

```php
$workflow = $registry->get($order, 'order');
$workflow->can($order, 'pending_to_paid');
$workflow->apply($order, 'pending_to_paid');   // $order->status is now OrderStatus::Paid
```

| Partie du workflow | Tirée de l'enum |
|---|---|
| `type` | `state_machine` : un cas à la fois. |
| `places` | Les valeurs des cas, sous forme de chaînes. |
| `transitions` | Une par mouvement déclaré, nommée `<from>_to_<to>` d'après les valeurs. |
| `initial_marking` | Les cas vers lesquels aucun cas ne mène. |
| `marking_store` | `method` sur `property` ; Symfony écrit le cas lui-même dans une propriété typée par l'enum. |

L'enum doit être à valeurs (une place est une chaîne) et déclarer au moins une transition ; sinon, la configuration la
refuse. Le workflow est enregistré avec `symfony/workflow`. Un workflow a besoin de plus que ce que dit l'enum (des
gardes, des métadonnées, d'autres noms de transition) ? Déclarez-le plutôt dans la configuration de FrameworkBundle ; le
`AsStatefulEnumTrait` de l'enum répond toujours aux mêmes questions dans les gabarits.
