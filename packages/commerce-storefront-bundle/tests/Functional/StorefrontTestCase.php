<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\CommerceStorefrontBundle\Tests\Fixtures\Shop;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestAccounts;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestDelivery;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestGateway;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestGroups;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestKernel;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A client on the test shop, its database created again and seeded before each test, with what the walks through the
 * pages share: adding to the cart, giving the details, reading a form's CSRF token.
 */
abstract class StorefrontTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        TestDelivery::$enabled = true;
        TestDelivery::$withdrawn = [];
        TestAccounts::$registered = [];
        TestAccounts::$byEmail = false;
        TestGateway::$started = 0;
        TestGroups::$groups = [];
        $this->client = static::createClient(static::kernelOptions());
        // The stateless CSRF check reads the browser's own word that the form comes from the same site.
        $this->client->setServerParameter('HTTP_SEC_FETCH_SITE', 'same-origin');

        $kernel = $this->client->getKernel();
        $this->assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();
        Shop::seed($this->entityManager());
    }

    /**
     * The options of the test kernel, such as its environment.
     *
     * @return array<string, mixed>
     */
    protected static function kernelOptions(): array
    {
        return [];
    }

    protected function entityManager(): EntityManagerInterface
    {
        $entityManager = static::getContainer()->get('test.entity_manager');
        $this->assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $id
     *
     * @return T
     */
    protected function service(string $id): object
    {
        $service = static::getContainer()->get($id);
        \assert($service instanceof $id);

        return $service;
    }

    protected function token(Crawler $page): string
    {
        return (string) $page->filter('input[name=_token]')->first()->attr('value');
    }

    /**
     * What the form of the review page posts.
     *
     * @return array{_token: string, idempotency_key: string, reviewed: string, payment_method: string}
     */
    protected function placement(Crawler $review, string $paymentMethod): array
    {
        return [
            '_token' => $this->token($review),
            'idempotency_key' => (string) $review->filter('input[name=idempotency_key]')->attr('value'),
            'reviewed' => (string) $review->filter('input[name=reviewed]')->attr('value'),
            'payment_method' => $paymentMethod,
        ];
    }

    protected function addToCart(string $sku, int $quantity = 1): void
    {
        $page = $this->client->request('GET', '/shop/products/'.('SHIRT-S' === $sku || 'SHIRT-M' === $sku ? 'SHIRT' : $sku));
        $this->client->request('POST', '/shop/cart/add', ['_token' => $this->token($page), 'sku' => $sku, 'quantity' => (string) $quantity]);
        self::assertResponseRedirects('/shop/cart', 303);
    }

    /**
     * @param array<string, string> $overrides
     */
    protected function giveDetails(array $overrides = []): void
    {
        $page = $this->client->request('GET', '/shop/checkout');
        $this->client->request('POST', '/shop/checkout', [
            '_token' => $this->token($page),
            'email' => 'buyer@example.com',
            'name' => 'Ada Lovelace',
            'line1' => '1 Main Street',
            'line2' => '',
            'locality' => 'Montreal',
            'region' => 'QC',
            'postal_code' => 'H2X 1Y4',
            'country' => 'ca',
            ...$overrides,
        ]);
    }
}
