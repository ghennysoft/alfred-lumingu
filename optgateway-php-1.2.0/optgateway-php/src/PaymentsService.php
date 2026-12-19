<?php

namespace Enywork\OPTGateway;

/**
 * Paiements directs.
 */
class PaymentsService
{
    /** @var Client */
    private $client;

    public function __construct(Client $client) { $this->client = $client; }

    /** Rejouable sans risque : meme reference = meme paiement. */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/v1/payments', $params, true);
    }

    public function retrieve(string $id): array
    {
        return $this->client->request('GET', '/v1/payments/' . rawurlencode($id));
    }

    public function all(array $params = []): array
    {
        $q = $params ? '?' . http_build_query($params) : '';
        return $this->client->request('GET', '/v1/payments' . $q);
    }

    /** Moyens de paiement actifs sur le compte, dans le mode de la cle (illicocash, mobile_money, card). */
    public function methods(): array
    {
        return $this->client->request('GET', '/v1/payment-methods');
    }

    /** Wallets du compte : codes a passer dans le champ « wallet » (obligatoire si plusieurs wallets pour un moyen). */
    public function wallets(): array
    {
        return $this->client->request('GET', '/v1/wallets');
    }

    /** Jamais rejoue automatiquement : chaque essai d'OTP compte. */
    public function confirm(string $id, string $otp): array
    {
        return $this->client->request('POST', '/v1/payments/' . rawurlencode($id) . '/confirm', ['otp' => $otp], false);
    }
}
