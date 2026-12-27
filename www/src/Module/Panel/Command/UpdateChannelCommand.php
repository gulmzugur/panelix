<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Module\Panel\Service\Settings;
use App\Shared\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class UpdateChannelCommand extends Command
{
    public function __construct(private readonly Settings $settings)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('update:channel');
        $this->setAliases(['app:set-release-channel']);
        $this->setDescription('Sürüm kanalını stable veya beta olarak ayarlar.');
        $this->addOption('channel', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $channel = (string) $input->getOption('channel');
            $this->settings->save(['release_channel' => $channel]);
            $output->writeln(sprintf('<info>'.$this->message('Sürüm kanalı %s olarak ayarlandı').'</info>', $channel));
        } catch (\Exception $error) {
            return $this->writeErrorAndExit($output, $error);
        }

        return self::SUCCESS;
    }
}
