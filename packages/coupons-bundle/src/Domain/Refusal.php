<?php

declare(strict_types=1);

namespace Phil\CouponsBundle\Domain;

/**
 * Why a code is refused, told to the customer rather than a silent refusal: the translation of `translationKey()`, in
 * the `phil_coupons` domain, says it in their words.
 */
enum Refusal: string
{
    /** No coupon has this code, or the text typed cannot be one. */
    case Unknown = 'unknown';
    /** The coupon was withdrawn. */
    case Archived = 'archived';
    /** The coupon opens later. */
    case NotYetValid = 'not_yet_valid';
    /** The coupon closed. */
    case Expired = 'expired';
    /** The coupon was used as many times as it allows. */
    case Exhausted = 'exhausted';
    /** The coupon gave all the discount its budget allows. */
    case BudgetSpent = 'budget_spent';
    /** The coupon was given to another customer. */
    case OtherCustomer = 'other_customer';
    /** The customer used this code already, and it is once per customer. */
    case AlreadyUsed = 'already_used';
    /** The code is once per customer, and a guest cannot be told from another. */
    case SignInRequired = 'sign_in_required';
    /** The coupon is for a first purchase only. */
    case FirstPurchaseOnly = 'first_purchase_only';
    /** Nothing in the purchase is covered by the coupon's offer, or its currency differs. */
    case NotApplicable = 'not_applicable';

    public function translationKey(): string
    {
        return 'coupon.refused.'.$this->value;
    }
}
