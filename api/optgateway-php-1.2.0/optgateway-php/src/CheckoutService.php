<?php

namespace Enywork\OPTGateway;

/**
 * Page de paiement hebergee.
 */
class CheckoutService
{
    /** @var Client */
    private $client;

    public function __construct(Client $client) { $this->client = $client; }

    public function createSession(array $params): array
    {
        return $this->client->request('POST', '/v1/checkout/sessions', $params, true);
    }

    public function retrieveSession(string $id): array
    {
        return $this->client->request('GET', '/v1/checkout/sessions/' . rawurlencode($id));
    }
}
