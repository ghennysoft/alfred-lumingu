<?php

namespace Enywork\OPTGateway\Exception;

/**
 * Signature de webhook absente, invalide ou trop ancienne.
 */
class SignatureVerificationException extends OPTGatewayException
{
    public function __construct(string $message)
    {
        parent::__construct($message, null, 'invalid_signature');
    }
}
