<?php

declare(strict_types=1);

namespace App\Module\Database\Command;

use App\Module\Database\Entity\Database;
use App\Module\Database\Service\Databases;
use App\Module\Database\Service\Dumps;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

final class DatabaseBackupCommand extends DatabaseCommand
{
    public function __construct(Databases $databases, private readonly Dumps $dumps)
    {
        parent::__construct($databases);
    }

    protected function configure(): void
    {
        parent::configure();
        $this->setName('database:backup');
        $this->setDescription('SQL yedeği oluşturur.');
        $this->addOption('file', null, InputOption::VALUE_OPTIONAL, 'SQL dosyası');
    }

    protected function runWith(Database $database, InputInterface $input): string
    {
        $file = $input->getOption('file') ?: sprintf('%s/panelix-db-%s-%s.sql', sys_get_temp_dir(), $database->uuid(), bin2hex(random_bytes(6)));
        $this->dumps->export($database, $file, 1800);

        return 'Yedek oluşturuldu. '.$file;
    }
}
