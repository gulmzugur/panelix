<?php

declare(strict_types=1);

namespace App\Module\Site\Service;

use App\Module\Account\Entity\Account;
use App\Module\Backup\Entity\BackupPlan;
use App\Module\Mail\Entity\MailDomain;
use App\Module\Panel\Service\RuntimeVersion;
use App\Module\Site\Creator\GoDomainCreator;
use App\Module\Site\Creator\NodejsDomainCreator;
use App\Module\Site\Creator\PhpDomainCreator;
use App\Module\Site\Creator\PythonDomainCreator;
use App\Module\Site\Creator\ReverseProxyDomainCreator;
use App\Module\Site\Creator\StaticDomainCreator;
use App\Module\Site\Entity\Domain;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\InputBag;

final readonly class Provisioning
{
    public function __construct(
        private EntityManagerInterface $entities,
        private GoDomainCreator $go,
        private NodejsDomainCreator $node,
        private PhpDomainCreator $php,
        private ReverseProxyDomainCreator $proxy,
        private PythonDomainCreator $python,
        private StaticDomainCreator $static,
        private RuntimeVersion $versions,
    ) {
    }

    public function create(Account $owner, string $type, InputBag $input): Domain
    {
        $limit = $owner->maxDomains();
        if (!$owner->active() || ($limit && $this->entities->getRepository(Domain::class)->count(['account' => $owner]) >= $limit)) {
            throw new \DomainException('Hesap askıda veya domain kotası dolu.');
        }

        $name = strtolower(trim($input->getString('domainName')));
        $root = trim(trim($input->getString('rootDirectory')), '/');
        if (strlen($name) > 128 || !filter_var($name, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || !str_contains($name, '.') || str_ends_with($name, '.') || strlen($root) > 255
            || $root !== '' && !preg_match('#^[a-zA-Z0-9_-][a-zA-Z0-9_.-]*(?:/[a-zA-Z0-9_-][a-zA-Z0-9_.-]*)*$#D', $root)) {
            throw new \InvalidArgumentException('Geçersiz alan adı veya dizin.');
        }

        HostNames::assertAvailable($this->entities, $name, true);

        $toolchain = $type === 'go' ? ($input->get('goVersion') ?? $this->versions->preferred('go')) : null;
        if ($type === 'go' && !in_array($toolchain, $this->versions->installed('go'), true)) {
            throw new \InvalidArgumentException('Kurulu bir Go sürümü seçin.');
        }

        $data = [
            'domainName' => $name,
            'rootDirectory' => $root,
            'userPassword' => $input->getString('userPassword') ?: null,
            'sshKeys' => $input->getString('sshKeys') ?: null,
        ];

        $site = match ($type) {
            Domain::TYPE_STATIC => $this->static->create($owner, $data),
            Domain::TYPE_GO => $this->go->create($owner, $data + ['port' => $input->getInt('port')]),
            Domain::TYPE_REVERSE_PROXY => $this->proxy->create($owner, $data + [
                'reverseProxyUrl' => RuntimeConfig::proxy($input->getString('reverseProxyUrl')),
            ]),
            Domain::TYPE_PHP => $this->php->create($owner, $data + [
                'phpVersion' => $input->get('phpVersion') ?? $this->versions->preferred('php') ?? throw new \DomainException('Kurulu bir sürüm algılanamadı.'),
                'vhostTemplate' => $input->getString('vhostTemplate', 'generic'),
            ]),
            Domain::TYPE_NODEJS => $this->node->create($owner, $data + [
                'nodejsVersion' => $input->get('nodejsVersion') ?? $this->versions->preferred('nodejs') ?? throw new \DomainException('Kurulu bir sürüm algılanamadı.'),
                'port' => $input->getInt('port', 3000),
                'npmStartCommand' => $input->getString('npmStartCommand', 'npm start'),
            ]),
            Domain::TYPE_PYTHON => $this->python->create($owner, $data + [
                'pythonVersion' => $input->get('pythonVersion') ?? $this->versions->preferred('python') ?? throw new \DomainException('Kurulu bir sürüm algılanamadı.'),
                'port' => $input->getInt('port', 8000),
                'startCommand' => $input->getString('startCommand', 'gunicorn app:app'),
            ]),
            default => throw new \InvalidArgumentException('Geçersiz site türü.'),
        };
        if ($toolchain !== null) {
            $site->setRuntimeOptions(['version' => $toolchain] + $site->runtimeOptions());
            $this->entities->flush();
        }
        touch(dirname(__DIR__, 4).'/var/pending-ssl-'.$site->uuid());

        return $site;
    }

    public function configure(Domain $site, bool $mail, bool $backup): void
    {
        if (!$mail && !$backup) {
            return;
        }

        $name = $site->getDomainName();
        if ($mail && !$this->entities->getRepository(MailDomain::class)->findOneBy(['domain' => $name])) {
            $address = new MailDomain();
            $address->setDomain($name);
            $this->entities->persist($address);
        }

        if ($backup) {
            $weekly = 'weekly' === ($site->account()->preferences()['backup'] ?? '');
            $plan = new BackupPlan();
            $plan->setDayOfWeek($weekly ? '0' : '*');
            $plan->setKeepLocal($weekly ? 4 : 7);
            $plan->setName(($weekly ? 'weekly-' : 'daily-').$site->uuid().'-'.substr($name, 0, 20));
            $plan->select($site);
            $this->entities->persist($plan);
        }

        $this->entities->flush();
    }
}
