<!-- phil-dev source-sha256=53ff93773d2612ac575d47da11c811bcd66ab738d9b7fffc4847e34530af9ee6 -->
# Alignements Open Badges

Une réalisation Open Badges 3.0 peut nommer les compétences qu'elle reconnaît dans sa propriété `alignment`. La
bibliothèque donne ces entrées :

```php
use Phil\Competencies\OpenBadgesAlignment;

OpenBadgesAlignment::of($framework, 'search');
// [
//     'type' => ['Alignment'],
//     'targetName' => 'Search for information',
//     'targetUrl' => 'https://frameworks.example/c/search',
//     'targetDescription' => 'Uses search engines…',
//     'targetFramework' => 'Digital skills',
//     'targetCode' => '1.2',
//     'targetType' => 'ceasn:Competency',
// ]

OpenBadgesAlignment::ofAll($framework, ['browse', 'search']);
```

La description et le code sont omis quand ils sont vides. Le type est `CFItem` pour une compétence d'un référentiel lu
depuis un paquet CASE, `ceasn:Competency` pour toute autre. La norme exige une adresse : une compétence sans adresse n'a
pas d'alignement, et `InvalidFramework` le dit. `ofAll()` garde l'ordre donné et chaque compétence une seule fois.

Les entrées sont de simples tableaux : une application les ajoute à la réalisation qu'elle émet avec la bibliothèque Open
Badges qu'elle utilise.
