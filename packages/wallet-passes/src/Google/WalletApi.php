<?php

declare(strict_types=1);

namespace Phil\WalletPasses\Google;

use Phil\SafeHttp\Exception\SafeHttpException;
use Phil\SafeHttp\Limits;
use Phil\SafeHttp\ReadRule;
use Phil\SafeHttp\SafeHttpClient;
use Phil\SafeHttp\SafeResponse;
use Phil\WalletPasses\Exception\ServiceRefused;
use Phil\WalletPasses\Exception\Unreachable;
use Phil\WalletPasses\Internal\GoogleAccessTokens;
use Phil\WalletPasses\Internal\Json;
use Psr\Clock\ClockInterface;

/**
 * Creates and updates the passes kept at Google. An update replaces the whole class or object: what is no longer given,
 * a name say, is removed there. Google then updates the phones itself.
 */
final readonly class WalletApi
{
    private const string ENDPOINT = 'https://walletobjects.googleapis.com/walletobjects/v1/';

    private GoogleAccessTokens $tokens;

    /**
     * @param SafeHttpClient $client made with `limits()`
     */
    public function __construct(
        private SafeHttpClient $client,
        ServiceAccount $account,
        ClockInterface $clock,
    ) {
        $this->tokens = new GoogleAccessTokens($client, $account, $clock);
    }

    /**
     * What a request to Google may cost.
     */
    public static function limits(): Limits
    {
        return new Limits(timeout: 10.0, maxDuration: 20.0, maxRedirects: 0, userAgent: 'PhilWalletPasses/0.1');
    }

    /**
     * Creates the class, or replaces it.
     *
     * @throws Unreachable    when the same call may succeed later
     * @throws ServiceRefused when Google refuses the class or the account
     */
    public function putClass(EventTicketClass|GenericClass $class): void
    {
        $this->put($class::COLLECTION, $class->id, $class->toArray(), []);
    }

    /**
     * Creates the object, or replaces it. Its class exists already.
     *
     * @param bool $notify tells the person about this change: keep it for a new date, time or gate, since Google limits
     *                     the notifications
     *
     * @throws Unreachable    when the same call may succeed later
     * @throws ServiceRefused when Google refuses the object or the account
     */
    public function putObject(EventTicketObject|GenericObject $object, bool $notify = false): void
    {
        $this->put($object::COLLECTION, $object->id, $object->toArray(), $notify ? ['notifyPreference' => 'NOTIFY_ON_UPDATE'] : []);
    }

    /**
     * Changes the state of an object, and nothing else. To erase a person's data, replace the object with
     * `putObject()` instead, without the name and inactive.
     *
     * @throws Unreachable    when the same call may succeed later
     * @throws ServiceRefused when Google does not know the object, or refuses the account
     */
    public function setState(EventTicketObject|GenericObject $object, ObjectState $state): void
    {
        $this->checkAccepted($this->call('PATCH', $object::COLLECTION.'/'.$object->id, ['state' => $state->value]));
    }

    /**
     * @param array<string, mixed>  $content
     * @param array<string, string> $onUpdate what goes with an update only
     */
    private function put(string $collection, string $id, array $content, array $onUpdate): void
    {
        $response = $this->call('PUT', $collection.'/'.$id, $content + $onUpdate);

        if (404 === $response->status) {
            $response = $this->call('POST', $collection, $content);

            // Another process created it in between.
            if (409 === $response->status) {
                $response = $this->call('PUT', $collection.'/'.$id, $content + $onUpdate);
            }
        }

        $this->checkAccepted($response);
    }

    /**
     * @param array<string, mixed> $content
     */
    private function call(string $method, string $path, array $content): SafeResponse
    {
        $response = $this->send($method, $path, $content);

        // The token was revoked before its time: one more try, with a new one.
        if (401 === $response->status) {
            $this->tokens->forget();
            $response = $this->send($method, $path, $content);
        }

        if (429 === $response->status || $response->status >= 500) {
            throw Unreachable::because(\sprintf('Google Wallet asks to come back later: status %d.', $response->status));
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $content
     */
    private function send(string $method, string $path, array $content): SafeResponse
    {
        $headers = ['Authorization' => 'Bearer '.$this->tokens->token(), 'Content-Type' => 'application/json'];

        try {
            return $this->client->send($method, self::ENDPOINT.$path, $headers, json_encode($content, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE), new ReadRule('application/json'));
        } catch (SafeHttpException $safeHttpException) {
            throw Unreachable::because('Google Wallet did not answer.', $safeHttpException);
        }
    }

    private function checkAccepted(SafeResponse $response): void
    {
        if (!$response->isSuccessful()) {
            throw ServiceRefused::answered($response->status, Json::text($response->body, ['error', 'status']));
        }
    }
}
