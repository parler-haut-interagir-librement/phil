<!-- phil-dev source-sha256=1762a13f0d64426e37da506652f583d187a723f8b4bc0777fed80ba9dd702e52 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `Phil\PressKitBundle\PhilPressKitBundle` | Le bundle : sa configuration `phil_press_kit` et ses services. |
| `Phil\PressKitBundle\Domain\PressKit` | Une trousse de presse et ses parties ; `fromArray()` et `toArray()`, `media()`, `release()`, `withoutPerson()`. |
| `Phil\PressKitBundle\Domain\Fact` | Une ligne de la fiche : un libellé et sa valeur. |
| `Phil\PressKitBundle\Domain\Logo`, `LogoVariant` | Un logo, un média, et le fond pour lequel il est dessiné : clair, foncé, d'une couleur ou icône ; son libellé facultatif. |
| `Phil\PressKitBundle\Domain\Photo` | Une photo, un média, avec une légende facultative. |
| `Phil\PressKitBundle\Domain\Biography` | Une personne de l'équipe : nom, rôle, texte, portrait facultatif. |
| `Phil\PressKitBundle\Domain\PressRelease` | Un communiqué, sa date et son embargo en UTC ; `isOut()`. |
| `Phil\PressKitBundle\Domain\Quote` | Ce qu'a dit la presse, qui l'a dit, et où. |
| `Phil\PressKitBundle\Domain\Link` | Un lien : un libellé et une adresse HTTPS ou un chemin du site. |
| `Phil\PressKitBundle\Domain\Contract\PressKitStore` | Où les trousses sont gardées ; un alias de service public. |
| `Phil\PressKitBundle\Domain\Exception\InvalidPressKit` | Une trousse, ou une partie, qui ne peut être gardée. |
| `Phil\PressKitBundle\Domain\Exception\PressKitException` | Ce que chaque exception du bundle implémente. |
| `Phil\PressKitBundle\Application\PressKits` | Les trousses comme le public les lit ; un service public. |
| `Phil\PressKitBundle\Application\ShownPressKit` | Une trousse publiée et ses communiqués hors embargo, le plus récent d'abord ; `newsArticles()`. |
| `Phil\PressKitBundle\Application\NewsArticles` | Les communiqués montrés, comme éléments `NewsArticle` de schema.org, en JSON-LD sûr dans un élément script. |
| `Phil\PressKitBundle\Application\PressKitArchive` | L'archive ZIP d'une trousse ; un service public. |
| `Phil\PressKitBundle\Application\PressKitText` | Le Markdown de l'archive. |
| `Phil\PressKitBundle\Application\Contract\KitFiles`, `KitFile`, `KitMedium` | Les fichiers des médias, leur nom, leur type et leurs octets ; leur taille, leur crédit et leur licence sans les lire. |
| `Phil\PressKitBundle\Application\Exception\ArchiveFailed` | Une archive trop lourde, ou qui ne peut être écrite. |
| `Phil\PressKitBundle\Infrastructure\Doctrine\DbalPressKitStore`, `PressKitTables`, `PressKitSchemaListener` | La table et son magasin. |
| `Phil\PressKitBundle\Infrastructure\Memory\InMemoryPressKitStore` | Les trousses en mémoire. |
| `Phil\PressKitBundle\Infrastructure\Media\MediaLibraryKitFiles` | Les fichiers de `phil/media-bundle`. |
| `Phil\PressKitBundle\Infrastructure\Http\PressKitController` | Les routes `phil_press_kit_page`, `phil_press_kit_archive` et `phil_press_kit_file`. |
