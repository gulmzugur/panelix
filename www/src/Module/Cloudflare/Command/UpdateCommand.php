<?php

declare(strict_types=1);

namespace App\Module\Cloudflare\Command;

use App\Shared\System\Command as SystemCommand;
use App\Shared\System\Command\DeleteFileCommand;
use App\Shared\System\Command\WriteFileCommand;
use App\Shared\System\CommandExecutor;
use App\Shared\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

#[AsCommand(name: 'cloudflare:ips:update', description: 'Nginx için Cloudflare ağlarını günceller.', aliases: ['cloudflare:update-ips'])]
final class UpdateCommand extends Command
{
    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly CommandExecutor $executor,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('file', null, InputOption::VALUE_REQUIRED, 'Hedef Nginx dosyası', '/etc/nginx/cloudflare/ips');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $target = (string) $input->getOption('file');
        if ($target === '' || str_ends_with($target, '/') || str_contains($target, "\0")) {
            return self::INVALID;
        }

        try {
            $ranges = [...$this->ranges(4), ...$this->ranges(6)];
            $content = "# Cloudflare\n";
            foreach ($ranges as $range) {
                $content .= 'allow '.$range.";\n";
            }
            $this->replace($target, $content."deny all;\n");
        } catch (\Exception) {
            $output->writeln('<error>'.$this->message('Cloudflare IP listesi güncellenemedi.').'</error>');

            return self::FAILURE;
        }

        $output->writeln(sprintf('<info>'.$this->message('%d Cloudflare ağı kaydedildi.').'</info>', count($ranges)));

        return self::SUCCESS;
    }

    private function ranges(int $version): array
    {
        $response = $this->http->request('GET', 'https://www.cloudflare.com/ips-v'.$version, [
            'timeout' => 10,
            'max_redirects' => 0,
        ]);
        $ranges = preg_split('/\R/', trim($response->getContent()));
        foreach ($ranges as $range) {
            [$ip, $prefix] = array_pad(explode('/', $range, 2), 2, '');
            if (!filter_var($ip, FILTER_VALIDATE_IP, $version === 4 ? FILTER_FLAG_IPV4 : FILTER_FLAG_IPV6)
                || !preg_match('/^[1-9][0-9]{0,2}$/D', $prefix) || (int) $prefix > ($version === 4 ? 32 : 128)) {
                throw new \RuntimeException('Geçersiz Cloudflare ağı.');
            }
        }

        return array_unique($ranges);
    }

    private function replace(string $target, string $content): void
    {
        $file = $target.'.'.bin2hex(random_bytes(12)).'.tmp';
        $write = new WriteFileCommand();
        $write->setFile($file);
        $write->setContent($content);
        $move = new SystemCommand();
        $move->setName('Cloudflare');
        $move->setCommand('/usr/bin/sudo -n /bin/mv -T -- '.escapeshellarg($file).' '.escapeshellarg($target));

        try {
            $this->executor->execute($write, 10);
            $this->executor->execute($move, 10);
        } catch (\RuntimeException $error) {
            $cleanup = new DeleteFileCommand();
            $cleanup->setFile($file);
            $this->executor->execute($cleanup, 10);

            throw $error;
        }
    }
}
