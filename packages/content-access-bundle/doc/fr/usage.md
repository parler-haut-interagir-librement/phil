<!-- phil-dev source-sha256=113b4ab76f93e21cbf2dfd3592e9b91de6b2b15613b052f9a158be53616cc67c -->
# Utilisation

## Le visiteur

`TokenViewers`, le `ViewerProvider` du bundle, construit le visiteur de phil/content-access à partir de Symfony
Security :

- **qui** : l'utilisateur du jeton, par `AccessSubject::accessId()` quand la classe de l'utilisateur l'implémente, sinon
  par l'identifiant sous lequel Symfony le connaît ; un jeton sans utilisateur, ou l'absence de jeton, est un visiteur
  anonyme ;
- **rôles** : ceux que le jeton atteint par la hiérarchie des rôles ; un rôle qui n'est pas un identifiant de la
  bibliothèque — une lettre ou un chiffre, puis des lettres, des chiffres, `_`, `.`, `:`, `/` ou `-`, 128 octets au
  plus — est écarté, et seuls les cent premiers sont gardés ;
- **domaine de courriel vérifié** : ce que donne `AccessSubject::verifiedEmailDomain()`, null pour toute autre classe
  d'utilisateur ;
- **adresse** : l'adresse du client de la requête principale, derrière les proxies de confiance.

Un identifiant ou un domaine que la bibliothèque refuse lève `InvalidViewer`, qui nomme le champ et ne répète jamais la
valeur.

## Décider : `ContentAccess`

```php
use Phil\ContentAccessBundle\Application\ContentAccess;

$decision = $contentAccess->decide($episode);                          // the viewer of the request
$decision = $contentAccess->decide($episode, ['quiz.passed' => true]); // with the caller's own facts
$decision = $contentAccess->decide($policy, [], $viewer);              // another viewer, such as in a command
```

`decide()` prend un `ProtectedContent` ou une `AccessPolicy`. Pour un contenu protégé, les fournisseurs de faits qui le
prennent en charge ajoutent leurs faits ; un fait donné deux fois — par deux fournisseurs, ou par un fournisseur et
l'appelant — lève `ConflictingFact`, puisque la valeur qu'une règle lit n'est jamais laissée à l'ordre des services. Un
nom que la bibliothèque définit (`viewer.*`, `now`) lève `ReservedFact`.

Un contenu que tout le monde lit à l'instant de l'horloge — public, ou passé la fin de son accès anticipé — est décidé
sans le visiteur et sans les fournisseurs : rien ne lit la session de la requête, de sorte que la réponse reste
cachable.

`visibleBlocks($decision, $blocks)` donne les blocs d'un document UJO (Universal JSON Output) que la décision laisse
passer : tous sauf les coupures pour le contenu entier, ceux d'avant la première coupure pour un aperçu, aucun pour un
contenu verrouillé ou caché. `structuredData($content)` donne `isAccessibleForFree` et `hasPart` tels qu'un visiteur
anonyme rencontre la politique, les mêmes pour tous les visiteurs.

## Le *voter*

| Attribut | Accordé quand |
|---|---|
| `phil_content_access.read` (`ContentAccessVoter::READ`) | Le visiteur lit le contenu entier |
| `phil_content_access.view` (`ContentAccessVoter::VIEW`) | Le contenu apparaît au visiteur : en entier, en aperçu ou comme une entrée verrouillée |

Le sujet est un `ProtectedContent` ou une `AccessPolicy` ; le *voter* s'abstient pour tout le reste. Le visiteur est
l'utilisateur du jeton sur lequel le *voter* est interrogé, avec l'adresse du client de la requête courante. Un refus
ajoute au vote l'accès et le code de raison de la décision, comme `Content access: preview (rule-failed).`, jamais
l'explication de la règle.

```php
#[IsGranted(ContentAccessVoter::VIEW, subject: 'episode', statusCode: 404)]
public function show(Episode $episode): Response
```

Un contenu caché reçoit un 404, comme ci-dessus, jamais un 403 : un 403 dirait que le contenu existe.

## Les fonctions Twig

| Fonction | Donne |
|---|---|
| `content_access(content, facts = {})` | La `Decision` pour le visiteur de la requête |
| `content_visible_blocks(decision, blocks)` | Les blocs que la décision laisse passer |
| `content_access_structured_data(content)` | Les propriétés schema.org, à fusionner dans le JSON-LD |

```twig
{% set decision = content_access(episode) %}
<article>
    {% for block in content_visible_blocks(decision, episode.document.blocks) %}
        {{ include('blocks/' ~ block.type ~ '.html.twig') }}
    {% endfor %}
    {% if decision.access.value == 'locked' or decision.access.value == 'preview' %}
        {{ include('access/locked.html.twig', {explanation: decision.explanation}) }}
    {% endif %}
</article>
<script type="application/ld+json">
    {{ {'@context': 'https://schema.org', '@type': 'Article'}|merge(content_access_structured_data(episode))|json_encode|raw }}
</script>
```

La partie réservée n'est jamais dans la page d'un visiteur sans le droit : un gabarit ne produit que le rendu des blocs
que `content_visible_blocks()` donne, de sorte que rien n'est caché dans le CSS ni dans le JavaScript.

## Les réponses HTTP

```php
use Phil\ContentAccessBundle\Infrastructure\Http\DecisionResponses;

$decision = $contentAccess->decide($episode);
$responses->assertVisible($decision);       // a hidden content: NotFoundHttpException, without a message

$response = $this->render('episode.html.twig', ['episode' => $episode, 'decision' => $decision]);
$response->setPublic();
$response->setSharedMaxAge(3600);

return $responses->cache($response, $decision);
```

`assertVisible()` lève la même exception, sans message, que celle qu'un contrôleur lève pour un contenu qui n'existe
pas, de sorte que les deux réponses ne se distinguent pas. `cache()` rend privée et jamais stockée la réponse d'une
décision personnelle — `Cache-Control: private, no-store`, sans `s-maxage` —, et laisse les en-têtes d'une décision la
même pour tous tels que le contrôleur les a posés. Les décisions les mêmes pour tous — un contenu public, un accès
anticipé terminé — ne changent jamais ensuite ; celle qui change à la fin d'un accès anticipé est personnelle.

## La commande

```sh
php bin/console phil:content-access:lint-policy policies/gold.json policies/library.json
```

Chaque fichier est lu, `max_policy_bytes` octets au plus, et vérifié auprès du registre de l'application — les
comparaisons génériques, les types de condition d'accès et ceux que l'application a étiquetés — ; une politique valide
affiche son empreinte, le SHA-256 de sa forme JSON canonique : deux politiques qui veulent dire la même chose ont la
même empreinte. Un fichier illisible ou une politique refusée est signalé avec sa raison, et la commande échoue une
fois chaque fichier vérifié.
