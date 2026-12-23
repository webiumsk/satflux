<?php

namespace App\Services\BtcPay\Exceptions;

use Exception;

class BtcPayException extends Exception
{
    protected $statusCode;

    /** Greenfield error `code` (e.g. "apikey-not-found"), when the response carried one. */
    protected ?string $errorCode;

    /**
     * Shaped members of the error response that are safe to act on (a status
     * number, short codes) - never its text.
     *
     * @var array<string, int|string>
     */
    protected array $details;

    /**
     * @param  array<string, int|string>  $details
     */
    public function __construct(string $message = '', int $statusCode = 0, ?Exception $previous = null, ?string $errorCode = null, array $details = [])
    {
        parent::__construct($message, 0, $previous);
        $this->statusCode = $statusCode;
        $this->errorCode = $errorCode;
        $this->details = $details;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, int|string>
     */
    public function getDetails(): array
    {
        return $this->details;
    }
}
