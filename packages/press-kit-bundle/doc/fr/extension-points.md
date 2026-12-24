<!-- phil-dev source-sha256=d5e91bcf9404ea9c5f8fd473915534a74c1d64536fc966f5eb58a085ab753fc3 -->
# Points d'extension

Le paquet est en `0.x` : ses points d'extension sont stables seulement à partir de sa version 1.0. D'ici là, une
version mineure peut les changer, et son CHANGELOG dit comment.

| Pour | Faites |
|---|---|
| Garder les trousses ailleurs | Implémentez `Phil\PressKitBundle\Domain\Contract\PressKitStore` et créez un alias vers votre service |
| Servir les fichiers des médias d'ailleurs | Implémentez `Phil\PressKitBundle\Application\Contract\KitFiles` et créez un alias vers votre service |
| Changer la page d'une trousse | Donnez votre gabarit par l'option `template`, ou remplacez `@PhilPressKit/kit.html.twig` |
| Traduire l'archive | Donnez les intertitres de `press-kit.md` par l'option `archive.headings` |
| Laisser des journalistes lire un communiqué avant son embargo | Donnez-leur un lien à vous, avec `phil/share-links`, vers une page qui lit la trousse dans `PressKitStore` |
