<?php

declare(strict_types=1);

namespace App\Module\WebServer\Command\Template;

use App\Module\WebServer\Service\Templates;
use App\Shared\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'template:import', description: 'Dizindeki Nginx şablonlarını içe aktarır.', aliases: ['vhost-templates:import'])]
final class ImportCommand extends Command
{
    public function __construct(private readonly Templates $templates)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('directory', null, InputOption::VALUE_REQUIRED, '<name>.conf şablonlarının dizini');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);
            $templates = $this->templates->import($input->getOption('directory'));
            foreach ($templates as $template) {
                $output->writeln(sprintf('%s %s', $template->uuid(), $template->name()));
            }
            $output->writeln(sprintf('<info>'.$this->message('%d sanal sunucu şablonu içe aktarıldı').'</info>', count($templates)));
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}