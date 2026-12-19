<?php

namespace Enywork\OPTGateway\Exception;

/**
 * Erreur renvoyee par l'API OPTGateway ou erreur de communication.
 */
class OPTGatewayException extends \RuntimeException
{
    /** @var int|null */
    private $httpStatus;
    /** @var string|null */
    private $errorCode;
    /** @var array */
    private $details;
    /** @var mixed */
    private $raw;

    public function __construct(string $message, ?int $httpStatus = null, ?string $errorCode = null, array $details = [], $raw = null)
    {
        parent::__construct($message, $httpStatus ?? 0);
        $this->httpStatus = $httpStatus;
        $this->errorCode = $errorCode;
        $this->details = $details;
        $this->raw = $raw;
    }

    public function getHttpStatus(): ?int { return $this->httpStatus; }
    public function getErrorCode(): ?string { return $this->errorCode; }
    public function getDetails(): array { return $this->details; }
    public function getRaw() { return $this->raw; }
}
