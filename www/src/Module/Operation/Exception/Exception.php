<?php

declare(strict_types=1);

namespace App\Module\Operation\Exception;

/**
 * Operasyon hataları — handler'lar bu sınıfın fabrikalarıyla fırlatır;
 * Runner hata kodunu (secret'sız) operation.error_code'a yazar.
 */
final class Exception extends \RuntimeException
{
    public static function cancelled(): Cancelled
    {
        return new Cancelled();
    }

    public static function unsupported(string $type): self
    {
        return new self(sprintf('Unsupported operation type "%s".', $type));
    }

    public static function missing(string $what): self
    {
        return new self(sprintf('%s not found.', ucfirst($what)));
    }

    public static function failed(string $message): self
    {
        return new self($message);
    }
}
