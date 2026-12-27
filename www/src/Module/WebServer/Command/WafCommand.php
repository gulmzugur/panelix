<?php

declare(strict_types=1);

namespace App\Module\WebServer\Command;

use App\Module\WebServer\Service\Waf;
use App\Shared\Command\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * panelix waf:config:write — /etc/nginx/modsecurity/panelix.conf
 * dosyasını üretir (CRS kuruluysa OWASP CRS include'larıyla).
 * scripts/waf/setup.sh bunu çağırır; konfig değiştiğinde elle de çalıştırılabilir.
 */
#[AsCommand(name: 'waf:config:write', description: 'ModSecurity yapılandırmasını yazar.', aliases: ['waf:modsecurity-config'])]
final class WafCommand extends Command
{
    public function __construct(private readonly Waf $waf)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->waf->writeModsecurityConfig();

            $output->writeln(sprintf(
                '<info>'.$this->message('ModSecurity yapılandırması yazıldı: %s (CRS: %s)').'</info>',
                Waf::MODSEC_CONFIG_FILE,
                is_dir(Waf::MODSEC_CRS_DIRECTORY) ? $this->message('dahil') : $this->message('bulunamadı — yalnızca temel kurallar')
            ));

            return self::SUCCESS;
        } catch (\Exception $e) {
            return $this->writeErrorAndExit($output, $e);
        }
    }
}
