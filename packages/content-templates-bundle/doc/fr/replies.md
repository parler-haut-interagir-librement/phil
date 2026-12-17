<!-- phil-dev source-sha256=e2af1fcf7e43c26f292af9647a6a53e204b3c2d8f81bd55f3ea8f4137a713401 -->
# Réponses du soutien et de la modération

Deux intégrations facultatives tirent des réponses des gabarits : les réponses types de `phil/helpdesk-bundle` et les
explications de `phil/moderation-bundle`. Chacune n'est enregistrée que si son bundle est installé et enregistré dans le
noyau ; le bundle n'exige ni l'un ni l'autre.

Les deux destinations sont du texte brut : seul un gabarit en `Format::Text` est proposé ou écrit. Une réponse déclare
les variables que l'adaptateur remplit à côté des variables standard : construisez-la avec
`TemplateCannedReplies::variables()` ou `TemplateModerationReplies::variables()`. `today` et `now` sont écrits dans
`replies.timezone`.

## Soutien

`Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies` implémente le port `CannedReplies` du service
d'aide. Nommez-le comme source de ses réponses types :

```yaml
# config/packages/phil_helpdesk.yaml
phil_helpdesk:
    canned_reply_source: Phil\ContentTemplatesBundle\Integration\Helpdesk\TemplateCannedReplies
```

Une demande de la file `billing` se voit proposer les gabarits d'usage `SupportReply` du conteneur
`helpdesk-queue:billing`, puis les gabarits globaux. La personne du soutien choisit une réponse et ne remplit rien : un
gabarit qui a un champ obligatoire n'est pas proposé ; un champ facultatif reste vide.

```php
$store->save(Template::of(
    'refund',
    'Refund on its way',
    Purpose::SupportReply,
    ['en' => 'Your refund left on {{ today }}.', 'fr' => 'Votre remboursement est parti le {{ today }}.'],
    scope: Scope::container(TemplateCannedReplies::SCOPE_TYPE, 'billing'),
    format: Format::Text,
    variables: TemplateCannedReplies::variables(),
));
```

| Variable | Valeur |
|---|---|
| `ticket.queue` | La file de la demande. |
| `ticket.status` | `new`, `open`, `waiting`, `resolved` ou `closed`. |

La réponse est écrite dans la langue de la page de la personne du soutien. Un gabarit inconnu, d'une autre file, qui
n'est pas en texte brut ou qui a un champ obligatoire donne `CannedReplyNotFound`, que le service d'aide affiche comme
une erreur.

## Modération

`Phil\ContentTemplatesBundle\Integration\Moderation\TemplateModerationReplies` écrit l'explication d'un exposé des
motifs. Le bundle de modération n'a pas de port pour cela : l'application appelle le service depuis son propre
formulaire de décision.

```php
$replies->offered();  // the replies of the current moderator's role, then the global ones

$decisions->decide(
    $target,
    DecisionAction::Remove,
    grounds: $replies->grounds('spam', 'spam', $target, ['facts' => $request->getPayload()->getString('facts')], $locale),
);
```

Les gabarits d'usage `ModerationReply` du conteneur `moderation-role:<rôle>` sont proposés aux personnes modératrices de
ce rôle, puis les gabarits globaux ; personne d'autre ne s'en voit proposer. La personne modératrice remplit les champs
du gabarit dans le formulaire de l'application : `write()` et `grounds()` prennent leurs valeurs, et donnent
`MissingFields` quand un champ obligatoire est vide.

| Variable | Valeur |
|---|---|
| `reason` | Le code du motif, tiré du catalogue des signalements. |
| `target.type` | Le type du contenu visé par la décision, comme `forum.post`. |
| `moderator.role` | Le rôle sous lequel agit la personne modératrice. |

`write()` et `grounds()` donnent `ModerationRefused` quand personne n'est modérateur ou que son rôle ne couvre pas le
type de la cible, et `UnknownTemplate` quand la réponse ne lui est pas proposée ou n'est pas en texte brut. L'exposé des
motifs garde une explication d'au plus 2 000 caractères ; une plus longue est refusée au moment de la décision.
