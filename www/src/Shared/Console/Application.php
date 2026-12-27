<?php

declare(strict_types=1);

namespace App\Shared\Console;

use App\Kernel;
use App\Shared\EventListener\LocaleListener;
use Symfony\Bundle\FrameworkBundle\Console\Application as BaseApplication;
use Symfony\Component\Console\Command\LazyCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class Application extends BaseApplication
{
    private ?TranslatorInterface $translator = null;

    public function __construct(Kernel $kernel)
    {
        parent::__construct($kernel);
        $this->setName('panelix');
        $this->setVersion($_SERVER['APP_VERSION'] ?? $_ENV['APP_VERSION'] ?? 'dev');
    }

    public function doRun(InputInterface $input, OutputInterface $output): int
    {
        $this->getKernel()->boot();
        $name = $input->getFirstArgument() ?? 'list';
        $settings = !preg_match('/^(?:cache|assets|doctrine|debug|lint|config|secrets|translation):/', $name);
        if (!$settings && !$this->getKernel()->getContainer()->has(LocaleListener::class)) {
            return parent::doRun($input, $output);
        }
        $this->translator = $this->getKernel()->getContainer()->get(LocaleListener::class)
            ->console($_SERVER['PANELIX_LOCALE'] ?? $_ENV['PANELIX_LOCALE'] ?? null, $settings);

        return parent::doRun($input, $output);
    }

    public function all(?string $namespace = null): array
    {
        $commands = parent::all($namespace);
        foreach ($commands as $command) {
            if ($command instanceof LazyCommand && $this->translator) {
                $command->setDescription($this->translator->trans($command->getDescription()));
            }
        }

        return $commands;
    }
}
