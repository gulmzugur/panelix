<?php

declare(strict_types=1);

namespace App\Module\Database\Command;

use App\Module\Database\Entity\Database;
use App\Module\Database\Service\Databases;
use App\Module\Database\Service\Dumps;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

final class DatabaseExportCommand extends DatabaseCommand
{
    public function __construct(Databases $databases, private readonly Dumps $dumps)
    {
        parent::__construct($databases);
    }

    protected function configure(): void
    {
        parent::configure();
        $this->setName('database:export');
        $this->setDescription('Veritabanını SQL dosyasına aktarır.');
        $this->addOption('file', null, InputOption::VALUE_REQUIRED, 'SQL dosyası');
    }

    protected function runWith(Database $database, InputInterface $input): string
    {
        $file = $input->getOption('file');
        $this->dumps->export($database, $file, 3600);

        return 'Veritabanı dışa aktarıldı. '.$file;
    }
}
