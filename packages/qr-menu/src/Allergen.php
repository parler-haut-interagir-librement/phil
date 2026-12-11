<?php

declare(strict_types=1);

namespace Phil\QrMenu;

/**
 * The fourteen allergens EU Regulation 1169/2011 (Annex II) requires a menu to declare; they also cover the priority
 * allergens of Health Canada, wheat and triticale falling under gluten. The cases are in the order of the annex,
 * which is the order a menu lists them in.
 */
enum Allergen: string
{
    case Gluten = 'gluten';
    case Crustaceans = 'crustaceans';
    case Eggs = 'eggs';
    case Fish = 'fish';
    case Peanuts = 'peanuts';
    case Soy = 'soy';
    case Milk = 'milk';
    case TreeNuts = 'tree-nuts';
    case Celery = 'celery';
    case Mustard = 'mustard';
    case Sesame = 'sesame';
    case Sulphites = 'sulphites';
    case Lupin = 'lupin';
    case Molluscs = 'molluscs';
}
