<!-- phil-dev source-sha256=a579a097ff949f21c0a797233107ac5e4a2e6bd9c093f36844e02dfb573fc572 -->
<!-- phil-dev source-sha256=0 -->
# Mise à niveau

[English](UPGRADE.md)

Ce qui change d'une version mineure de `phil/forms-bundle` à la suivante, et ce qu'une application en fait. Le
[journal des modifications](CHANGELOG.fr.md) liste chaque changement.

## De la 0.5 à la 0.6

1. **Exécutez la migration avec le déploiement.** `doctrine:migrations:diff` l'écrit : elle ajoute la colonne `sent_key`
   à `phil_form_entry`, nulle pour les entrées déjà conservées, avec un index unique. Sans elle, toute lecture d'une
   entrée échoue.
2. **Si votre application implémente `FormRepository`**, `about()` prend maintenant autant d'empreintes qu'il en faut :
   `about(string $subject, string ...$emailDigests): array`. Une entrée envoyée sans identifiant est trouvée par
   n'importe laquelle ; sans empreinte, seul l'identifiant est cherché. Un appel avec une seule empreinte ne change pas.
3. **Si `kernel.secret` ou `digest_key` a changé** pendant que des entrées étaient conservées, mettez la clé d'avant dans
   `previous_digest_keys` : les demandes par adresse retrouvent ces entrées. `phil:forms:rekey-addresses --write`
   recalcule ensuite leurs empreintes, et l'ancienne clé peut partir. Voir
   [Changer la clé](doc/fr/entries.md#changer-la-clé-des-adresses).
4. **Si votre application a sa propre copie de `_form.html.twig`**, affichez `replayed`, vrai quand la page a déjà été
   envoyée :

   ```twig
   {%- if replayed ?? false %}
       <p class="phil-form__replayed" role="status">{{ 'phil_forms.replayed'|trans({}, 'phil_forms') }}</p>
   {%- endif %}
   ```
