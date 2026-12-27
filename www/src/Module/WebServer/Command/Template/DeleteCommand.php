<?php

declare(strict_types=1);

namespace App\Module\WebServer\Command\Template;

use App\Module\WebServer\Service\Templates;
use App\Shared\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'template:delete', description: 'Kullanılmayan özel şablonu siler.', aliases: ['vhost-template:delete'])]
final class DeleteCommand extends Command
{
    public function __construct(private readonly Templates $templates)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('name', null, InputOption::VALUE_REQUIRED, 'Şablon adı');
        $this->addOption('uuid', null, InputOption::VALUE_REQUIRED, 'Şablon UUID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $template = $this->templates->get($input->getOption('name'), $input->getOption('uuid'));
            $this->templates->delete($template);
            $output->writeln('<info>'.$this->message('Sanal sunucu şablonu silindi').'</info>');
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}