<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator;

/**
 * Base class of every exception thrown by this library.
 */
class UblException extends \InvalidArgumentException
{
    /**
     * Creates the exception.
     *
     * @param string $errorCode stable machine-readable code
     * @param string $message message, truncated to 200 characters
     */
    public function __construct(private readonly string $errorCode, string $message, ?\Throwable $previous = null)
    {
        parent::__construct(Text::excerpt($message), 0, $previous);
    }

    /**
     * Returns the stable machine-readable code of the error.
     */
    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
