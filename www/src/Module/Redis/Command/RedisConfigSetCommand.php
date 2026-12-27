<?php

declare(strict_types=1);

namespace App\Module\Redis\Command;

use App\Module\Redis\Service\RedisClient;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class RedisConfigSetCommand extends Command
{
    public function __construct(private readonly RedisClient $client)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('redis:config:set');
        $this->setDescription('Redis ayarını günceller.');
        $this->addOption('name', null, InputOption::VALUE_REQUIRED);
        $this->addOption('value', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $value = $input->getOption('value');
            if ($value === null) {
                throw new \InvalidArgumentException($this->message('--value seçeneği gereklidir.'));
            }

            $this->client->setConfig((string) $input->getOption('name'), $value);

            $output->writeln('<info>'.$this->message('Redis yapılandırması güncellendi.').'</info>');

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
