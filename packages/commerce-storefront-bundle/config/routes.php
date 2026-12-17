<?php

declare(strict_types=1);

use Phil\CommerceStorefrontBundle\Infrastructure\Http\AccountController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CartController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CatalogueController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CheckoutController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\ClaimController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\PaymentRetryController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\PrivatePages;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * The storefront's pages, imported under the prefix the application chooses (`/shop` in the recipe). GET pages change
 * nothing; every change is a POST with the CSRF token. The pages of a person — cart, checkout, account, claim, payment
 * link — are private and never stored by a cache.
 */
return static function (RoutingConfigurator $routes): void {
    $private = [PrivatePages::ROUTE_DEFAULT => true];

    $routes->add(CatalogueController::LIST, '/')
        ->controller([CatalogueController::class, 'list'])
        ->methods(['GET', 'HEAD']);
    $routes->add(CatalogueController::PRODUCT, '/products/{sku}')
        ->controller([CatalogueController::class, 'product'])
        ->requirements(['sku' => '[\x21-\x2E\x30-\x7E]{1,128}'])
        ->methods(['GET', 'HEAD']);

    $routes->add(CartController::SHOW, '/cart')
        ->controller([CartController::class, 'show'])
        ->defaults($private)
        ->methods(['GET', 'HEAD']);
    $routes->add(CartController::ADD, '/cart/add')
        ->controller([CartController::class, 'add'])
        ->defaults($private)
        ->methods(['POST']);
    $routes->add(CartController::UPDATE, '/cart/update')
        ->controller([CartController::class, 'update'])
        ->defaults($private)
        ->methods(['POST']);

    $routes->add(CheckoutController::DETAILS, '/checkout')
        ->controller([CheckoutController::class, 'details'])
        ->defaults($private)
        ->methods(['GET', 'HEAD', 'POST']);
    $routes->add(CheckoutController::DELIVERY, '/checkout/delivery')
        ->controller([CheckoutController::class, 'delivery'])
        ->defaults($private)
        ->methods(['GET', 'HEAD', 'POST']);
    $routes->add(CheckoutController::REVIEW, '/checkout/review')
        ->controller([CheckoutController::class, 'review'])
        ->defaults($private)
        ->methods(['GET', 'HEAD']);
    $routes->add(CheckoutController::PLACE, '/checkout/place')
        ->controller([CheckoutController::class, 'place'])
        ->defaults($private)
        ->methods(['POST']);
    $routes->add(CheckoutController::COMPLETE, '/checkout/complete')
        ->controller([CheckoutController::class, 'complete'])
        ->defaults($private)
        ->methods(['GET', 'HEAD']);
    $routes->add(CheckoutController::SEND_CLAIM, '/checkout/claim')
        ->controller([CheckoutController::class, 'sendClaim'])
        ->defaults($private)
        ->methods(['POST']);

    $routes->add(CheckoutController::ACKNOWLEDGE, '/checkout/acknowledge')
        ->controller([CheckoutController::class, 'acknowledge'])
        ->defaults($private)
        ->methods(['POST']);
    $routes->add(CheckoutController::PAY_AGAIN, '/checkout/pay-again')
        ->controller([CheckoutController::class, 'payAgain'])
        ->defaults($private)
        ->methods(['POST']);
    $routes->add(PaymentRetryController::SHOW, '/pay')
        ->controller(PaymentRetryController::class)
        ->defaults($private)
        ->methods(['GET', 'HEAD', 'POST']);

    $routes->add(ClaimController::SHOW, '/claim')
        ->controller(ClaimController::class)
        ->defaults($private)
        ->methods(['GET', 'HEAD', 'POST']);

    $routes->add(AccountController::ORDERS, '/account/orders')
        ->controller([AccountController::class, 'orders'])
        ->defaults($private)
        ->methods(['GET', 'HEAD']);
    $routes->add(AccountController::ORDER, '/account/orders/{number}')
        ->controller([AccountController::class, 'order'])
        ->requirements(['number' => '[\x21-\x2E\x30-\x7E]{1,64}'])
        ->defaults($private)
        ->methods(['GET', 'HEAD']);
    $routes->add(AccountController::PAY_AGAIN, '/account/orders/{number}/pay-again')
        ->controller([AccountController::class, 'payAgain'])
        ->requirements(['number' => '[\x21-\x2E\x30-\x7E]{1,64}'])
        ->defaults($private)
        ->methods(['POST']);
};
