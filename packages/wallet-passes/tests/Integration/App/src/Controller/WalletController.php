<?php

declare(strict_types=1);

namespace App\Controller;

use Phil\WalletPasses\Apple\UpdateService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Attribute\RateLimit;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The addresses Apple Wallet calls. The token of the pass protects them, not a session.
 */
#[AsController]
#[RateLimit('wallet')]
#[Route('/wallet/v1', stateless: true)]
final readonly class WalletController
{
    public function __construct(
        private UpdateService $updates,
    ) {
    }

    #[Route('/devices/{device}/registrations/{passType}/{serial}', methods: ['POST'])]
    public function register(Request $request, string $device, string $passType, string $serial): Response
    {
        return $this->updates->register($request, $device, $passType, $serial);
    }

    #[Route('/devices/{device}/registrations/{passType}/{serial}', methods: ['DELETE'])]
    public function unregister(Request $request, string $device, string $passType, string $serial): Response
    {
        return $this->updates->unregister($request, $device, $passType, $serial);
    }

    #[Route('/devices/{device}/registrations/{passType}', methods: ['GET'])]
    public function changed(Request $request, string $device, string $passType): Response
    {
        return $this->updates->changed($request, $device, $passType);
    }

    #[Route('/passes/{passType}/{serial}', methods: ['GET'])]
    public function pass(Request $request, string $passType, string $serial): Response
    {
        return $this->updates->pass($request, $passType, $serial);
    }

    #[Route('/log', methods: ['POST'])]
    public function log(Request $request): Response
    {
        return $this->updates->log($request);
    }
}
