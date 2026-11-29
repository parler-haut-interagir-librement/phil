<!-- phil-dev source-sha256=c4c05ad413ef493d4759141b73a54dfbc3147d579c8e43e2e933cbc8d02251b6 -->
# Visibilité

`phil/custom-fields` décide qui voit chaque champ — public, interne, restreint à une permission, ou secret — pour une
audience : `Audience::Public` pour les membres et les visiteurs, `Audience::Staff` pour les gens qui font fonctionner le
site. Le bundle lui donne la personne de la requête.

## Permissions

`SecurityPermissions` implémente `PermissionCheckerInterface` au-dessus de Symfony Security : la permission d'un champ
restreint est demandée au vérificateur d'autorisation, comme un rôle ou comme un attribut que l'un de vos voters
décide. Sans SecurityBundle, personne ne détient aucune permission, et les champs restreints ne sont montrés à personne.
Créez un alias de `PermissionCheckerInterface` vers un service à vous pour en décider autrement.

## L'audience du personnel

Une page choisit son audience — l'option `audience` du formulaire, le dernier argument de `custom_field_values()` —, et
le bundle n'accorde l'audience du personnel qu'à qui détient `staff_permission`, `ROLE_ADMIN` par défaut. Tous les autres
reçoivent l'audience publique, de sorte qu'un formulaire ou un gabarit qui a oublié de vérifier ne montre jamais un
champ interne à un membre et ne lui laisse jamais écrire un secret.

```yaml
phil_custom_fields:
    staff_permission: ROLE_COURSE_MANAGER
```

`staff_permission: null` désactive la vérification : chaque page choisit alors son audience, et l'application vérifie
l'accès aux pages qui demandent celle du personnel. `Exposures::audience()` donne l'audience que la personne de la
requête reçoit, et `Exposures::for()` l'`Exposure` de la bibliothèque pour elle.

## Secrets

Un champ secret — un code d'accès, une clé de licence — est écrit par l'audience du personnel et jamais relu : le
formulaire montre un champ de mot de passe vide, une valeur laissée vide garde celle qui est stockée, et
`custom_field_values()` ne la donne jamais. Gardez les secrets à part des autres valeurs, dans un stockage chiffré,
comme le montre [Formulaires](forms.md#une-soumission).
