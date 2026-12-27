<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Module\Panel\Service\Settings;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class ConfigSetCommand extends Command
{
    public function __construct(private readonly Settings $settings)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('config:set');
        $this->setAliases(['app:set-config-value']);
        $this->setDescription('Ayar değerini kaydeder.');
        $this->addOption('key', null, InputOption::VALUE_REQUIRED);
        $this->addOption('value', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $value = $input->getOption('value');
            if ($value === null) {
                throw new \InvalidArgumentException($this->message('--value seçeneği gereklidir.'));
            }

            $this->settings->save([(string) $input->getOption('key') => $value]);
            $output->writeln('<info>'.$this->message('Ayar kaydedildi.').'</info>');
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }

        return self::SUCCESS;
    }
}
