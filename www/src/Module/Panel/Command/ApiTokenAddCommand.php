<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Module\Panel\Service\Tokens;
use App\Shared\Command\Command;
use App\Shared\Security\Credentials;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class ApiTokenAddCommand extends Command
{
    public function __construct(private readonly Credentials $credentials, private readonly Tokens $tokenManager)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('token:add');
        $this->setAliases(['api-token:add']);
        $this->setDescription('API anahtarı oluşturur.');
        $this->addOption('email', null, InputOption::VALUE_REQUIRED);
        $this->addOption('description', null, InputOption::VALUE_REQUIRED);
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Geçerlilik süresi (gün, 0 = süresiz)', '0');
        $this->addOption('scopes', null, InputOption::VALUE_REQUIRED, 'İzin verilen kapsamlar: read,write,admin (tam erişim için boş bırakın)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $user = $this->credentials->panel((string) $input->getOption('email'));
            if (!$user?->enabled()) {
                throw new \RuntimeException('Etkin kullanıcı bulunamadı');
            }

            $scopes = $input->getOption('scopes');
            $plainToken = $this->tokenManager->create(
                $user,
                (string) $input->getOption('description'),
                (string) $input->getOption('days'),
                $scopes === null ? null : array_map('trim', explode(',', (string) $scopes)),
            );

            $output->writeln('<info>'.$this->message('API anahtarı oluşturuldu. Anahtar sahibi panelden tekrar kopyalayabilir.').'</info>');
            $output->writeln($plainToken);

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
