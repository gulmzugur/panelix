<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Module\Panel\Service\Settings;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class ConfigGetCommand extends Command
{
    public function __construct(private readonly Settings $settings)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('config:get');
        $this->setAliases(['app:get-config-value']);
        $this->setDescription('Ayar değerini gösterir.');
        $this->addOption('key', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $value = $this->settings->get((string) $input->getOption('key'));
            $output->writeln($value ?? '', OutputInterface::OUTPUT_RAW);
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }

        return self::SUCCESS;
    }
}
