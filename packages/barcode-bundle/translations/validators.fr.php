<?php

declare(strict_types=1);

/*
 * The messages of the constraints Gtin, Upc, Code128 and Gs1 of phil/barcode-bundle, in French.
 */
return [
    'This value is not a GTIN of {{ lengths }} digits.' => 'Cette valeur n’est pas un GTIN de {{ lengths }} chiffres.',
    'The check digit of this GTIN is wrong.' => 'La clé de contrôle de ce GTIN est fausse.',
    'This value is not a UPC.' => 'Cette valeur n’est pas un code UPC.',
    'The check digit of this UPC is wrong.' => 'La clé de contrôle de ce code UPC est fausse.',
    'This value holds characters a Code 128 cannot.' => 'Cette valeur contient des caractères qu’un Code 128 ne peut pas porter.',
    'This value is too long for a Code 128: {{ limit }} characters at most.' => 'Cette valeur est trop longue pour un Code 128 : {{ limit }} caractères au plus.',
    'This value is not a valid GS1 element string.' => 'Cette valeur n’est pas une chaîne d’éléments GS1 valide.',
    'This GS1 element string lacks the identifier ({{ identifier }}).' => 'Il manque l’identifiant ({{ identifier }}) à cette chaîne d’éléments GS1.',
];
