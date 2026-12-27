<!-- phil-dev source-sha256=ca2ef4dbfb9cbd730fd24d19c6117d9024290392851ba138b0cc5386d977a1f5 -->
# Intégrations

## Niveaux de confiance

Avec phil/trust-levels-bundle, la réputation rejoint l'activité que votre source mesure, sous le nom `reputation` : un
niveau demande `at_least: {reputation: 200}` à côté de comptes d'actes. La réputation seule n'ouvre aucun droit.

```yaml
phil_trust_levels:
    evaluation:
        activity_source: App\Trust\ActivitySource
```

Un membre que votre source ne mesure pas reste sans mesure. Quand les points d'un membre changent, son niveau est
évalué, par le message `EvaluateMember` si l'application a un bus. Un échec est consigné au journal et la reconnaissance
reste.

## Modération

Un pair dont les reconnaissances d'un même membre atteignent le seuil dans une journée les voit annulées. Nommez le type
de cible sous lequel votre application a enregistré ses membres comme `ModerationTarget`, et le pair entre dans la file
de phil/moderation-bundle :

```yaml
phil_reputation:
    moderation:
        target_type: member
        reason: other
```

Le signalement porte la source `watched_words`, celle que la modération lit comme une détection automatique. Il nomme le
pair et non le membre qu'il a reconnu, que montre la page des votes en série. Rien n'est sanctionné sans une personne.

## Questions et réponses

phil/qa-bundle donne de la réputation pour les votes et les réponses acceptées dès qu'il connaît le service :

```yaml
phil_qa:
    reputation:
        service: Phil\Reputation\Reputation
```

Le bundle fait alors passer ces reconnaissances sous son verrou et dans une seule transaction, et leurs événements
partent après la validation, comme avec `Recognitions`. Une implémentation de `RecognitionsInterface` à vous est laissée
telle quelle : appelez-y `Recognitions`.
