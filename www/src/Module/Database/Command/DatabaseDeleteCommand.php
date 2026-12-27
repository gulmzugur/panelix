<?php

declare(strict_types=1);

namespace App\Module\Database\Command;

use App\Module\Database\Entity\Database;
use Symfony\Component\Console\Input\InputInterface;

final class DatabaseDeleteCommand extends DatabaseCommand
{
    protected function configure(): void
    {
        parent::configure();
        $this->setName('database:delete');
        $this->setDescription('Sitenin veritabanını siler.');
    }

    protected function runWith(Database $database, InputInterface $input): string
    {
        $this->databases->delete($database);

        return 'Veritabanı silindi.';
    }
}
