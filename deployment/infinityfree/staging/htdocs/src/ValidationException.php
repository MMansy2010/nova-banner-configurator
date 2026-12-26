<?php
/**
 * NOVA Banner Configurator - Validation Exception
 *
 * Represents client input validation failures with structured field errors.
 */

declare(strict_types=1);

class ValidationException extends InvalidArgumentException
{
    /** @var array<string, string> */
    private array $errors;

    /**
     * @param string                $message Summary validation error message
     * @param array<string, string> $errors  Field-level error messages
     */
    public function __construct(string $message, array $errors = [])
    {
        parent::__construct($message, 422);
        $this->errors = $errors;
    }

    /**
     * @return array<string, string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
