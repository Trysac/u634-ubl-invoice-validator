<?php

declare(strict_types=1);

namespace Trysac\UblInvoiceValidator;

/**
 * Thrown when a required text argument is blank.
 */
final class BlankInputException extends UblException
{
    /**
     * Creates the exception.
     *
     * @param string $message message of the error
     * @param null|\Throwable $previous previous error
     */
    public function __construct(string $message = 'input is blank', ?\Throwable $previous = null)
    {
        parent::__construct('BLANK-INPUT', $message, $previous);
    }
}
