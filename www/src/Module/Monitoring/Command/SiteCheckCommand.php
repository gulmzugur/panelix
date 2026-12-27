<?php

declare(strict_types=1);

namespace App\Module\Monitoring\Command;

use App\Module\Monitoring\Service\Bandwidth;
use App\Module\Monitoring\Service\SiteChecks;
use App\Shared\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'monitoring:sites:collect', description: 'Yerel sanal sunucuların HTTP yanıtını kaydeder.')]
final class SiteCheckCommand extends Command
{
    public function __construct(private readonly SiteChecks $checks, private readonly Bandwidth $bandwidth)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln(sprintf($this->message('%d site kontrol edildi.'), $this->checks->collect()));

        $output->writeln(sprintf($this->message('%d sitenin trafik kaydı güncellendi.'), $this->bandwidth->collect()));

        return self::SUCCESS;
    }
}
