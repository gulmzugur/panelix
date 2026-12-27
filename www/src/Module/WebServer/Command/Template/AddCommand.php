<?php

declare(strict_types=1);

namespace App\Module\WebServer\Command\Template;

use App\Module\WebServer\Service\Templates;
use App\Shared\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'template:add', description: 'Nginx şablonu ekler.', aliases: ['vhost-template:add'])]
final class AddCommand extends Command
{
    public function __construct(private readonly Templates $templates)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('name', null, InputOption::VALUE_REQUIRED);
        $this->addOption('type', null, InputOption::VALUE_OPTIONAL, 'Şablon türü (Generic|php|static|reverse-proxy|nodejs|python|go)', 'Generic');
        $this->addOption('template', null, InputOption::VALUE_REQUIRED, 'Şablon dosyasının yolu');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);
            $template = $this->templates->add(
                $input->getOption('name'),
                (string) $input->getOption('type'),
                $input->getOption('template'),
            );
            $output->writeln(sprintf('<info>'.$this->message('Sanal sunucu şablonu eklendi: %s (%s)').'</info>', $template->name(), $template->uuid()));
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}