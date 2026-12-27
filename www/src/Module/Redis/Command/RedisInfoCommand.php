<?php

declare(strict_types=1);

namespace App\Module\Redis\Command;

use App\Module\Redis\Service\RedisClient;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class RedisInfoCommand extends Command
{
    public function __construct(private readonly RedisClient $client)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('redis:info');
        $this->setDescription('Redis bilgilerini gösterir.');
        $this->addOption('section', null, InputOption::VALUE_OPTIONAL);
        $this->addOption('json', null, InputOption::VALUE_NONE);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            if (!$this->client->ping()) {
                $output->writeln('<error>'.$this->message('Redis yanıt vermiyor.').'</error>');

                return self::FAILURE;
            }

            $sections = $this->client->info($input->getOption('section'));

            if ($input->getOption('json')) {
                $output->writeln(json_encode($sections, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

                return self::SUCCESS;
            }

            foreach ($sections as $sectionName => $values) {
                $output->writeln(sprintf('# %s', $sectionName));

                foreach ($values as $key => $value) {
                    $output->writeln(sprintf('  %s: %s', $key, $value));
                }

                $output->writeln('');
            }

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
