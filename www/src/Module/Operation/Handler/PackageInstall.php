<?php

declare(strict_types=1);

namespace App\Module\Operation\Handler;

use App\Module\Operation\Entity\Operation;
use App\Module\Panel\Service\PackageCatalog;

final class PackageInstall implements Handler
{
    public function __construct(private readonly PackageCatalog $catalog)
    {
    }

    public function type(): string
    {
        return 'package.install';
    }

    public function run(Operation $operation, Context $context): void
    {
        $data = $operation->payload();
        $context->stage('install')->output('Paket kurulumu başlatıldı.');
        $this->catalog->install($data['package'], $data['candidate'], $context->heartbeat(...));
        $context->output('Kurulu sürüm doğrulandı.');
    }
}
