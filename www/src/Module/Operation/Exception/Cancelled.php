<?php

declare(strict_types=1);

namespace App\Module\Operation\Exception;

/**
 * İşbirlikçi iptal sinyali — handler, context->cancelled() gördüğünde fırlatır;
 * Runner operasyonu CANCELLED olarak kapatır.
 */
final class Cancelled extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Operation cancelled.');
    }
}
