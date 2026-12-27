<?php

declare(strict_types=1);

namespace App\Module\Panel\Command;

use App\Module\Site\Entity\Domain;
use App\Module\WebServer\Entity\BasicAuth;
use App\Module\WebServer\Nginx\Vhosts;
use App\Shared\Command\Command;
use App\Shared\Service\Crypto;
use App\Shared\System\CommandExecutor;
use App\Shared\System\Command\ChmodCommand;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\Command\WriteFileCommand;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class PanelixEnableBasicAuthCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Vhosts $vhosts,
        private readonly CommandExecutor $executor,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('auth:enable');
        $this->setAliases(['basic-auth:enable']);
        $this->setDescription('Temel kimlik doğrulamasını açar.');
        $this->addOption('domain', null, InputOption::VALUE_REQUIRED);
        $this->addOption('user', null, InputOption::VALUE_REQUIRED);
        $this->addOption('password', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->validateInput($input);

            $domain = $this->entityManager->getRepository(Domain::class)->findOneBy(['domainName' => mb_strtolower(trim($input->getOption('domain')))]);

            if ($domain === null) {
                throw new \RuntimeException('Alan adı bulunamadı');
            }

            $user = (string) $input->getOption('user');
            $password = (string) $input->getOption('password');
            if (mb_strlen($user) > 64 || preg_match('/[:\x00-\x1f\x7f]/', $user)) {
                throw new \InvalidArgumentException($this->message('Geçersiz kullanıcı adı.'));
            }
            if (strlen($password) > 72 || str_contains($password, "\0")) {
                throw new \InvalidArgumentException($this->message('Parola bcrypt için en fazla 72 bayt olabilir ve NUL içeremez.'));
            }

            $file = '/etc/nginx/basic-auth/'.$domain->getDomainName();
            $previous = $domain->basicAuth();
            $contents = is_file($file) ? file_get_contents($file) : null;
            if ($contents === false) {
                throw new \RuntimeException('Mevcut erişim dosyası okunamadı.');
            }
            $encrypted = Crypto::encrypt($password);
            $line = $user.':'.password_hash($password, PASSWORD_BCRYPT)."\n";
            $auth = $previous ?? new BasicAuth();

            try {
                $this->write($file, $line);
                $domain->setBasicAuth($auth);
                $this->vhosts->update($domain, null, function () use ($auth, $user, $encrypted): void {
                    $auth->setUserName($user);
                    $auth->setPassword($encrypted);
                    $this->entityManager->persist($auth);
                    $this->entityManager->flush();
                });
            } catch (\Throwable $error) {
                $domain->setBasicAuth($previous);
                if ($contents !== null) {
                    $this->write($file, $contents);
                } else {
                    $delete = new DeleteFileCommand();
                    $delete->setFile($file);
                    $this->executor->execute($delete, 10);
                }

                throw $error;
            }

            $output->writeln(sprintf('<info>'.$this->message('%s için temel kimlik doğrulaması açıldı').'</info>', $domain->getDomainName()));
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }

        return self::SUCCESS;
    }

    private function write(string $file, string $contents): void
    {
        $write = new WriteFileCommand();
        $write->setFile($file);
        $write->setContent($contents);
        $this->executor->execute($write, 10);

        $mode = new ChmodCommand();
        $mode->setFile($file);
        $mode->setPermissions('644');
        $this->executor->execute($mode, 5);
    }
}
