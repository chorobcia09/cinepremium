<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Błąd domenowy zwracany klientowi w jednolitym formacie JSON (NFR-NIE-07):
 * { "message": "...", "errors"?: {...} }.
 * Treść komunikatów – dosłownie z dokumentacji (docs/spec).
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors  błędy przy polach (tylko 422)
     */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $errors = [],
        /** @var array<string, mixed> dodatkowe pola odpowiedzi poza `message` i `errors` */
        public readonly array $extra = [],
    ) {
        parent::__construct($message);
    }

    public static function notFound(string $message): self
    {
        return new self(404, $message);
    }

    /** @param array<string, list<string>> $errors dodatkowe szczegóły konfliktu (np. które miejsca blokują zmianę) */
    public static function conflict(string $message, array $errors = []): self
    {
        return new self(409, $message, $errors);
    }

    public static function forbidden(string $message = 'Brak uprawnień do tego zasobu.'): self
    {
        return new self(403, $message);
    }

    /** @param array<string, list<string>> $errors */
    public static function unprocessable(string $message, array $errors = []): self
    {
        return new self(422, $message, $errors);
    }

    /** @return array<string, mixed> */
    public function toPayload(): array
    {
        $payload = ['message' => $this->getMessage()];
        if ($this->errors !== []) {
            $payload['errors'] = $this->errors;
        }

        return $payload + $this->extra;
    }
}
