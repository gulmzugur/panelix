<?php

declare(strict_types=1);

namespace App\Module\WebServer\Command\Template;

use App\Module\WebServer\Service\Templates;
use App\Shared\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'template:list', description: 'Nginx şablonlarını listeler.', aliases: ['vhost-templates:list'])]
final class ListCommand extends Command
{
    public function __construct(private readonly Templates $templates)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $templates = $this->templates->all();
            if (!$templates) {
                $output->writeln('<comment>'.$this->message('Sanal sunucu şablonu yok').'</comment>');
            }
            foreach ($templates as $template) {
                $output->writeln(sprintf('%s %s [%s] custom=%s', $template->uuid(), $template->name(), $template->type(), $template->custom() ? 'yes' : 'no'));
            }
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }
}