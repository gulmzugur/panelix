<?php

declare(strict_types=1);

namespace App\Module\Redis\Command;

use App\Module\Redis\Service\RedisClient;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class RedisFlushCommand extends Command
{
    public function __construct(private readonly RedisClient $client)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('redis:flush');
        $this->setDescription('Redis veritabanını boşaltır.');
        $this->addOption('db', null, InputOption::VALUE_REQUIRED, 'Veritabanı indeksi (0-15)');
        $this->addOption('confirm', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            if ((string) $input->getOption('confirm') !== 'evet') {
                throw new \InvalidArgumentException('Yıkıcı işlem — --confirm=\'evet\' ile onaylayın.');
            }

            $db = RedisClient::index((string) $input->getOption('db'));
            $this->client->flushDb($db);

            $output->writeln(sprintf('<info>'.$this->message('Redis veritabanı %d boşaltıldı.').'</info>', $db));

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
