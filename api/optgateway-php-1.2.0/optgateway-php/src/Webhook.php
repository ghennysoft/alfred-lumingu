<?php

namespace Enywork\OPTGateway;

use Enywork\OPTGateway\Exception\SignatureVerificationException;

/**
 * Verification des webhooks OPTGateway.
 *
 * En-tete : OPTGateway-Signature: t=<timestamp>,v1=<hmac>
 * hmac = HMAC-SHA256(secret, "<timestamp>.<corps brut>")
 */
final class Webhook
{
    public const DEFAULT_TOLERANCE = 300;

    /**
     * Verifie la signature et renvoie l'evenement decode (tableau associatif).
     *
     * @param string $payload   corps BRUT : file_get_contents('php://input')
     * @param string $header    $_SERVER['HTTP_OPTGATEWAY_SIGNATURE']
     * @param string $secret    secret whsec_...
     * @throws SignatureVerificationException
     */
    public static function constructEvent(string $payload, string $header, string $secret, int $tolerance = self::DEFAULT_TOLERANCE): array
    {
        if ($secret === '') {
            throw new SignatureVerificationException('Secret de webhook manquant');
        }
        $parts = [];
        foreach (explode(',', $header) as $item) {
            $pos = strpos($item, '=');
            if ($pos !== false) {
                $parts[trim(substr($item, 0, $pos))] = trim(substr($item, $pos + 1));
            }
        }
        $t = isset($parts['t']) ? (int) $parts['t'] : 0;
        if ($t <= 0 || empty($parts['v1'])) {
            throw new SignatureVerificationException('En-tete OPTGateway-Signature absent ou mal forme');
        }
        if (abs(time() - $t) > $tolerance) {
            throw new SignatureVerificationException('Horodatage hors tolerance (rejeu possible)');
        }
        $expected = hash_hmac('sha256', $t . '.' . $payload, $secret);
        if (!hash_equals($expected, $parts['v1'])) {
            throw new SignatureVerificationException('Signature invalide');
        }
        $event = json_decode($payload, true);
        if (!is_array($event)) {
            throw new SignatureVerificationException('Corps JSON invalide');
        }
        return $event;
    }

    /** Pour vos tests : fabrique un en-tete valide. */
    public static function generateTestHeader(string $payload, string $secret, ?int $timestamp = null): string
    {
        $t = $timestamp ?? time();
        return 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $payload, $secret);
    }
}
