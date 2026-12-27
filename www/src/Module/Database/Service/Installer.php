<?php

namespace App\Module\Database\Service;

use App\Shared\System\Command;
use App\Shared\System\CommandExecutor;
use App\Shared\System\Command\DeleteDirectoryCommand;
use App\Shared\System\Command\WriteFileCommand;

/**
 * Veritabanı araçları.
 *
 * phpMyAdmin'i panel public dizinine kurar:
 *   - kurulum: /opt/panelix/www/public/phpmyadmin
 *   - auth: signon — panel DatabaseController::phpMyAdmin oturum verisini yazar,
 *     login.php panel session'ından okuyup PMA_single_signon_* değişkenlerini ayarlar
 */
class Installer
{
    public const PMA_DIRECTORY = '/opt/panelix/www/public/phpmyadmin';
    public const PMA_DOWNLOAD_URL = 'https://files.phpmyadmin.net/phpMyAdmin/5.2.3/phpMyAdmin-5.2.3-all-languages.tar.gz';

    private $commandExecutor;

    public function __construct(?CommandExecutor $commandExecutor = null)
    {
        $this->commandExecutor = $commandExecutor ?? new CommandExecutor();
    }

    public function installed(): bool
    {
        return is_file(self::PMA_DIRECTORY.'/index.php') && is_file(self::PMA_DIRECTORY.'/login.php');
    }

    /**
     * phpMyAdmin kurulumu: indir → aç → config.inc.php + login.php yaz.
     */
    public function install(): void
    {
        $this->executeShell(sprintf(
            'curl -sSL %s -o /tmp/panelix-pma.tar.gz && rm -rf /tmp/panelix-pma && mkdir /tmp/panelix-pma && tar -xzf /tmp/panelix-pma.tar.gz -C /tmp/panelix-pma --strip-components=1',
            escapeshellarg(self::PMA_DOWNLOAD_URL)
        ), 600);

        $deleteOldCommand = new DeleteDirectoryCommand();
        $deleteOldCommand->setDirectory(self::PMA_DIRECTORY);

        try {
            $this->commandExecutor->execute($deleteOldCommand, 30);
        } catch (\Exception $e) {
        }

        $this->executeShell(sprintf('mkdir -p %s && cp -a /tmp/panelix-pma/. %s/', escapeshellarg(self::PMA_DIRECTORY), escapeshellarg(self::PMA_DIRECTORY)), 120);

        $this->writeConfig();
        $this->writeLoginScript();

        $this->executeShell(sprintf('rm -rf /tmp/panelix-pma /tmp/panelix-pma.tar.gz'), 10);
    }

    private function writeConfig(): void
    {
        $blowfish = substr(bin2hex(random_bytes(16)), 0, 32);

        $config = <<<'EOT'
<?php
/**
 * Panelix phpMyAdmin yapılandırması.
 * auth_type = signon: kimlik bilgileri panel (DatabaseController::phpMyAdmin)
 * tarafından SignonSession'a yazılır.
 */

declare(strict_types=1);

$cfg['VersionCheck'] = false;
$cfg['blowfish_secret'] = 'PANELIX_BLOWFISH_SECRET'; /* 32+ chars */
$cfg['PmaNoRelation_DisableWarning'] = true;
$cfg['ShowChgPassword'] = false;
$cfg['ShowCreateDb'] = false;

$myIp = $_SERVER['REMOTE_ADDR'] ?? '';
$host = $_SERVER['HTTP_HOST'] ?? '';
$signonUrl = sprintf('https://%s/phpmyadmin/login.php', $host);
$logoutUrl = sprintf('https://%s/pma/logout', $host);
$hideDatabases = ['information_schema', 'sys', 'performance_schema', 'innodb'];

$i = 0;
$i++;

$cfg['Servers'][$i]['auth_type'] = 'signon';
$cfg['Servers'][$i]['SignonSession'] = 'SignonSession';
$cfg['Servers'][$i]['SignonURL'] = $signonUrl;
$cfg['Servers'][$i]['LogoutURL'] = $logoutUrl;

$cfg['Servers'][$i]['compress'] = false;
$cfg['Servers'][$i]['AllowNoPassword'] = false;
$cfg['Servers'][$i]['hide_db'] = sprintf('^(%s)$', implode('|', $hideDatabases));

$cfg['UploadDir'] = '';
$cfg['SaveDir'] = '';
EOT;

        $blowfish = bin2hex(random_bytes(16));
        $config = str_replace('PANELIX_BLOWFISH_SECRET', $blowfish, $config);

        $writeFileCommand = new WriteFileCommand();
        $writeFileCommand->setFile(self::PMA_DIRECTORY . '/config.inc.php');
        $writeFileCommand->setContent($config);
        $this->commandExecutor->execute($writeFileCommand, 20);
    }

    private function writeLoginScript(): void
    {
        $login = <<<'EOT'
<?php
/**
 * Panelix phpMyAdmin signon script.
 * Panel session'ındaki (cookie: panelix) DB kimlik bilgilerini okur ve
 * PMA_single_signon_* değişkenlerini ayarlayıp index.php'ye yönlenir.
 */

require_once dirname(__DIR__, 2).'/vendor/autoload.php';
$sessionId = $_COOKIE['panelix'] ?? '';
if (!is_string($sessionId) || !preg_match('/^[a-zA-Z0-9,-]{22,128}$/D', $sessionId)) {
    http_response_code(403);
    exit;
}
$previousPath = session_save_path();
session_save_path(dirname(__DIR__, 2).'/var/sessions');
session_name('panelix');
session_id($sessionId);
session_start(['use_strict_mode' => true]);
$credentials = $_SESSION['_sf2_attributes']['panelix-pma'] ?? null;
unset($_SESSION['_sf2_attributes']['panelix-pma']);
session_write_close();
if (empty($credentials['userName']) || empty($credentials['password']) || ($credentials['expires'] ?? 0) <= time()) {
    header('Location: /databases');
    exit;
}
session_save_path($previousPath);
session_set_cookie_params(['path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
session_name('SignonSession');
session_id('');
session_start(['use_strict_mode' => true]);
session_regenerate_id(true);
$_SESSION = [];
$_SESSION['PMA_single_signon_host'] = $credentials['host'] ?? '';
$_SESSION['PMA_single_signon_port'] = $credentials['port'] ?? 3306;
$_SESSION['PMA_single_signon_user'] = $credentials['userName'] ?? '';
$_SESSION['PMA_single_signon_password'] = $credentials['password'] ?? '';
$_SESSION['PMA_single_signon_cfgupdate'] = ['verbose' => 'Signon'];
$_SESSION['PMA_single_signon_HMAC_secret'] = bin2hex(random_bytes(32));

header('Location: /phpmyadmin/index.php');
exit;
EOT;

        $writeFileCommand = new WriteFileCommand();
        $writeFileCommand->setFile(self::PMA_DIRECTORY . '/login.php');
        $writeFileCommand->setContent($login);
        $this->commandExecutor->execute($writeFileCommand, 20);
    }

    private function executeShell(string $shellCommand, int $timeout): void
    {
        $command = new Command();
        $command->setName('DatabaseTool');
        $command->setCommand('/usr/bin/sudo /bin/bash -c ' . escapeshellarg($shellCommand));
        $this->commandExecutor->execute($command, $timeout);
    }
}