<?php

declare(strict_types=1);

namespace App\Module\Database\Command;

use App\Module\Database\Entity\Database;
use Symfony\Component\Console\Input\InputInterface;

final class Optimize extends DatabaseCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->setName('database:optimize');
        $this->setDescription('Veritabanı istatistiklerini yeniler.');
    }

    protected function runWith(Database $database, InputInterface $input): string
    {
        return $this->message($this->databases->optimize($database));
    }
}
