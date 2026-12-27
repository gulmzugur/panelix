<?php

declare(strict_types=1);

namespace App\Module\Database\Command;

use App\Module\Database\Entity\Database;
use App\Module\Database\Service\Databases;
use App\Module\Database\Service\Dumps;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

final class DatabaseImportCommand extends DatabaseCommand
{
    public function __construct(Databases $databases, private readonly Dumps $dumps)
    {
        parent::__construct($databases);
    }

    protected function configure(): void
    {
        parent::configure();
        $this->setName('database:import');
        $this->setDescription('SQL dosyasını site veritabanına aktarır.');
        $this->addOption('file', null, InputOption::VALUE_REQUIRED, 'SQL dosyası');
    }

    protected function runWith(Database $database, InputInterface $input): string
    {
        $this->dumps->import($database, $input->getOption('file'));

        return 'Veritabanı içe aktarıldı.';
    }
}
