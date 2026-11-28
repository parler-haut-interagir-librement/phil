# Open Badges alignments

An Open Badges 3.0 achievement may name the competencies it recognizes in its `alignment` property. The library gives
those entries:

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

The description and the code are left out when they are empty. The type is `CFItem` for a competency of a framework
read from a CASE package, `ceasn:Competency` for any other. The standard requires a URL: a competency without one has
no alignment, and `InvalidFramework` says so. `ofAll()` keeps the order given and each competency once.

The entries are plain arrays: an application adds them to the achievement it issues with the Open Badges library it
uses.
