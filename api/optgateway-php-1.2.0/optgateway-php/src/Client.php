<?php

namespace Enywork\OPTGateway;

use Enywork\OPTGateway\Exception\OPTGatewayException;

/**
 * Client de l'API OPTGateway.
 *
 *   $optg = new Client('sk_test_...', ['base_url' => 'https://…']);
 *   $session = $optg->checkout->createSession([...]);
 */
class Client
{
    public const VERSION = '1.2.0';

    /** @var string */
    private $apiKey;
    /** @var string */
    private $baseUrl;
    /** @var int */
    private $timeout;
    /** @var int */
    private $maxRetries;

    /** @var PaymentsService */
    public $payments;
    /** @var CheckoutService */
    public $checkout;

    /**
     * @param string $apiKey  cle secrete sk_test_... ou sk_live_...
     * @param array  $options base_url (obligatoire sauf variable OPTGATEWAY_BASE_URL), timeout (s), max_retries
     */
    public function __construct(string $apiKey, array $options = [])
    {
        if (!preg_match('/^sk_(test|live)_/', $apiKey)) {
            throw new OPTGatewayException('Cle API invalide : elle doit commencer par sk_test_ ou sk_live_', null, 'invalid_api_key');
        }
        $base = $options['base_url'] ?? getenv('OPTGATEWAY_BASE_URL');
        if (!$base) {
            throw new OPTGatewayException('base_url manquant (option base_url ou variable OPTGATEWAY_BASE_URL)', null, 'missing_base_url');
        }
        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim((string) $base, '/');
        $this->timeout = (int) ($options['timeout'] ?? 30);
        $this->maxRetries = (int) ($options['max_retries'] ?? 2);
        $this->payments = new PaymentsService($this);
        $this->checkout = new CheckoutService($this);
    }

    public function getMode(): string
    {
        return strpos($this->apiKey, 'sk_live_') === 0 ? 'live' : 'test';
    }

    public function getBalance(): array
    {
        return $this->request('GET', '/v1/balance');
    }

    public function listPayouts(): array
    {
        return $this->request('GET', '/v1/payouts');
    }

    /**
     * @internal
     * @param bool|null $retry rejouer en cas d'erreur reseau / 5xx / 429 (par defaut : GET uniquement)
     */
    public function request(string $method, string $path, ?array $body = null, ?bool $retry = null): array
    {
        $canRetry = $retry ?? ($method === 'GET');
        $attempt = 0;
        while (true) {
            $attempt++;
            $ch = curl_init($this->baseUrl . $path);
            $headers = [
                'Authorization: Bearer ' . $this->apiKey,
                'Accept: application/json',
                'User-Agent: optgateway-php/' . self::VERSION,
            ];
            $opts = [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeout,
                CURLOPT_CONNECTTIMEOUT => 10,
            ];
            if ($body !== null) {
                $headers[] = 'Content-Type: application/json';
                $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $opts[CURLOPT_HTTPHEADER] = $headers;
            curl_setopt_array($ch, $opts);
            $raw = curl_exec($ch);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            

            if ($raw === false || $errno) {
                if ($canRetry && $attempt <= $this->maxRetries) {
                    usleep(300000 * (2 ** ($attempt - 1)));
                    continue;
                }
                $code = $errno === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'network_error';
                throw new OPTGatewayException('Erreur reseau : ' . $error, null, $code);
            }
            if (($status === 429 || $status >= 500) && $canRetry && $attempt <= $this->maxRetries) {
                usleep(500000 * (2 ** ($attempt - 1)));
                continue;
            }
            $json = json_decode((string) $raw, true);
            if ($status < 200 || $status >= 300) {
                $err = is_array($json) && isset($json['error']) ? $json['error'] : [];
                throw new OPTGatewayException(
                    $err['message'] ?? ('Erreur HTTP ' . $status),
                    $status,
                    $err['code'] ?? null,
                    $err['details'] ?? [],
                    $json ?? $raw
                );
            }
            return is_array($json) ? $json : [];
        }
    }
}
