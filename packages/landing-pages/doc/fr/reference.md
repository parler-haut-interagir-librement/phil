<!-- phil-dev source-sha256=cd9f08aa052efcfdefa130dd7d987a29df252ccedfc406af5a9d489da3d5de52 -->
# Référence

Chaque type public du paquet, avec son rôle.

| Type | Rôle |
|---|---|
| `LandingPage` | Une page : son slug, son titre, sa description, ses sections, son calendrier, son noindex, son adresse après expiration et sa campagne. |
| `Schedule` | Quand une page est en ligne : de sa publication jusqu'à son expiration. |
| `PageState` | À venir, en ligne ou expirée. |
| `Limits` | Les bornes d'une page et d'un document, et leur vérification. |
| `LandingPageJson` | Lit et écrit une page en JSON, dans les limites. |
| `LandingPageStore` | Où l'application garde ses pages, par slug. |
| `InMemoryLandingPageStore` | Des pages gardées le temps d'un processus. |
| `LandingPageResolver` | Répond à une visite selon le calendrier de la page, ou la montre en aperçu. |
| `Resolution` | Le statut de la réponse, la page à montrer ou l'adresse où renvoyer. |
| `Section\Section` | Une section d'une page. |
| `Section\SectionKind` | Héros, preuves, avantages, appel à l'action, questions ou formulaire. |
| `Section\Hero` | Le titre principal, un chapeau, l'action principale et une image. |
| `Section\Proof` | Des témoignages signés. |
| `Section\Testimonial` | Une citation, son auteur et le rôle de l'auteur. |
| `Section\Benefits` | Ce que le visiteur gagne, en liste. |
| `Section\Benefit` | Le titre et le texte d'un avantage. |
| `Section\CallToAction` | L'action de nouveau, avec un titre et une note. |
| `Section\Faq` | Des questions, chaque réponse repliée sous sa question. |
| `Section\Question` | Une question et sa réponse. |
| `Section\Form` | Un formulaire du site, nommé par son identifiant. |
| `Section\Action` | Un lien : un libellé et une adresse sûre. |
| `Section\Image` | Une image : son adresse, son texte de remplacement et sa taille. |
| `Rendering\LandingPageRenderer` | Écrit une page en HTML simple aux classes du thème. |
| `Rendering\RenderedPage` | Le corps, l'en-tête et les en-têtes de réponse d'une page rendue. |
| `Rendering\FormEmbedder` | Montre un formulaire du site dans une page. |
| `Exception\LandingPagesException` | Toutes les exceptions du paquet. |
| `Exception\InvalidLandingPage` | Une page, une section ou un document qui enfreint le format ou une limite. |
| `Exception\FormsUnavailable` | Une page montre un formulaire et le rendu n'a pas de `FormEmbedder`. |
| `Exception\UnsupportedSection` | Une section propre à l'application est arrivée au format JSON ou au rendu. |
