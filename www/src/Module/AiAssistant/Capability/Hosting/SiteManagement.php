<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability\Hosting;

use App\Module\AiAssistant\Capability\Diagnostics\SiteReview;
use App\Module\AiAssistant\Capability\Web\FileChanges;
use App\Module\AiAssistant\Platform\Platform;
use App\Module\Backup\Service\ArchiveName;
use App\Module\Backup\Service\Archiver;
use App\Module\CronJob\Entity\CronJob;
use App\Module\CronJob\Service\Crontab;
use App\Module\Deploy\Entity\DeploySettings;
use App\Module\Deploy\Entity\Deployment;
use App\Module\Deploy\Git\Deployer;
use App\Module\Mail\Entity\MailAlias;
use App\Module\Mail\Entity\MailDomain;
use App\Module\Mail\Entity\Mailbox;
use App\Module\Mail\Service\MailPasswordHasher;
use App\Module\Mail\Service\MailValidator;
use App\Module\Site\Deleter\DomainDeleter;
use App\Module\Site\Entity\Domain;
use App\Module\Ssl\Entity\Certificate;
use App\Module\Ssl\Service\Certificates;
use App\Shared\Security\Credentials;
use Doctrine\ORM\EntityManagerInterface;

final class SiteManagement
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly Archiver $archives,
        private readonly DomainDeleter $deleter, private readonly Crontab $cron, private readonly Certificates $certs,
        private readonly MailPasswordHasher $hasher, private readonly Deployer $deployer,
        private readonly Platform $platform)
    {
    }

    public function run(Domain $site, array $step, #[\SensitiveParameter] string $password, array &$report): string
    {
        ['op' => $op, 'type' => $type, 'name' => $name, 'text' => $text] = $step;
        if ($op === 'setting') {
            $enabled = $type === 'on';
            match ($name) {
                'https' => $site->setHttpToHttps($enabled), 'www' => $site->setWwwRedirect($enabled),
                'isolation' => $site->setSiteIsolationEnabled($enabled), 'pagespeed' => $site->setPageSpeedEnabled($enabled),
            };
            $this->platform->publish($site, fn () => $this->em->flush());
            return SiteReview::CHANGES[$name].' · '.$type;
        }
        if ($op === 'restore' || $op === 'deleteSite') {
            if ($op === 'restore') {
                if (!ArchiveName::belongs($site, $name)) {
                    throw new \DomainException('Yedek bu siteye ait değil.');
                }
                $this->archives->verify($name);
            } elseif ($name !== $site->getDomainName()) {
                throw new \DomainException('Silme hedefi değişti.');
            }
            $copy = basename($this->archives->create($site));
            $this->archives->verify($copy);
            $report[] = 'Güvenlik yedeği · '.$copy;
            if ($op === 'restore') {
                $this->archives->restoreSelection($site, $name, $type, $text);
                return 'Yedek geri yüklendi · '.$type;
            }
            $this->deleter->delete($site);
            $this->em->remove($site);
            $this->em->flush();
            return 'Site silindi · '.$name;
        }
        if ($op === 'ssl') {
            if ($type === 'issue') {
                $cert = $this->certs->issue($site, [$site->getDomainName()]);
            } else {
                $valid = $site->certificates()->filter(static fn ($c) => $c->type() === Certificate::TYPE_LETS_ENCRYPT
                    && in_array($site->getDomainName(), $c->domains(), true));
                if (count($valid) !== 1) {
                    throw new \DomainException('Yenilenecek sertifikayı panelden seçin.');
                }
                $cert = $this->certs->renew($valid->first());
            }
            return 'TLS · '.$site->getDomainName().' · '.$cert->validUntil()?->format('Y-m-d');
        }
        if ($op === 'cron') {
            if ($type === 'list') {
                $lines = [];
                foreach ($site->cronJobs() as $job) {
                    $lines[] = $job->uuid().' · '.implode(' ', $job->schedule()).' · '.($job->active() ? 'etkin' : 'kapalı');
                }
                return implode("\n", $lines) ?: 'Görev yok.';
            }
            $job = $type === 'create' ? new CronJob() : $this->cron->find($site, $name);
            if (!$job) {
                throw new \DomainException('Görev bulunamadı.');
            }
            if ($type === 'delete') {
                $this->cron->delete($job);
                return 'Görev silindi · '.$name;
            }
            $job->setDomain($site);
            $job->setSchedule(...explode(' ', $step['title']));
            if ($type === 'create' || $text !== '') {
                $job->setCommand('/usr/bin/php '.escapeshellarg($site->userHome().'/'.FileChanges::path($site, $text)));
            }
            $job->setIsActive(true);
            $this->cron->save($job);
            return 'Cron · '.$job->uuid();
        }
        if ($op === 'git') {
            if ($type === 'deploy') {
                if (!$site->deploySettings() || $site->deploySettings()->repositoryUrl() !== $name) {
                    throw new \DomainException('Bağlı depo eşleşmiyor.');
                }
                $deployment = $this->deployer->deploy($site);
                if ($deployment->status() !== Deployment::STATUS_SUCCESSFUL) {
                    throw new \DomainException('Dağıtım tamamlanamadı. Dağıtım günlüğünü inceleyin.');
                }
                return 'Dağıtım tamamlandı · '.$name;
            }
            if ($site->deploySettings()) {
                throw new \DomainException('Mevcut depo ayarlarını panelden değiştirin.');
            }
            $settings = new DeploySettings();
            $settings->setDomain($site);
            $settings->setProvider(str_starts_with($name, 'https://github.com/') ? 'github' : 'gitlab');
            $settings->setRepositoryUrl($name);
            $settings->setBranch($text ?: 'main');
            $settings->setUsePanelCredentials(false);
            $settings->setAutoDeployEnabled(false);
            $site->setDeploySettings($settings);
            $this->em->persist($settings);
            $this->em->flush();
            return 'Depo bağlandı · '.$name;
        }
        if ($op !== 'mail') {
            throw new \DomainException('Geçersiz işlem.');
        }
        $mail = $this->em->getRepository(MailDomain::class)->findOneBy(['domain' => $site->getDomainName()]);
        if (!$mail?->active() || !MailValidator::validLocalPart($name) || strlen($name.'@'.$mail->domain()) > 254) {
            throw new \DomainException('Etkin posta alanı ve geçerli yerel adres gerekiyor.');
        }
        if (in_array($type, ['forward', 'unforward'], true)) {
            $alias = $this->em->getRepository(MailAlias::class)->findOneBy(['mailDomain' => $mail, 'sourceLocalPart' => $name]);
            if ($type === 'unforward') {
                if (!$alias || $alias->destination() !== $text) {
                    throw new \DomainException('Yönlendirme eşleşmedi.');
                }
                $this->em->remove($alias);
            } else {
                if (!MailValidator::validEmail($text) || str_ends_with(strtolower($text), '@'.$mail->domain())) {
                    throw new \DomainException('Farklı bir alan adına ait geçerli hedef girin.');
                }
                $alias ??= new MailAlias();
                $alias->setMailDomain($mail);
                $alias->setSourceLocalPart($name);
                $alias->setDestination($text);
                $alias->setActive(true);
                $this->em->persist($alias);
            }
        } else {
            $boxes = $this->em->getRepository(Mailbox::class);
            $box = $boxes->findOneBy(['mailDomain' => $mail, 'localPart' => $name]);
            if ($type === 'create') {
                $max = $site->account()->maxMailboxes();
                if ($box || !Credentials::valid($password, 12) || ($max > 0 && $boxes->createQueryBuilder('m')
                    ->select('COUNT(m.id)')->join('m.mailDomain', 'd')->join(Domain::class, 's', 'WITH', 's.domainName = d.domain')
                    ->where('s.account = :owner')->setParameter('owner', $site->account())->getQuery()->getSingleScalarResult() >= $max)) {
                    throw new \DomainException('Posta kutusu, parola ve hesap kotasını kontrol edin.');
                }
                $box = new Mailbox();
                $box->setMailDomain($mail);
                $box->setLocalPart($name);
                $box->setPasswordHash($this->hasher->hash($password));
                $box->setActive(true);
                $this->em->persist($box);
            }
            if (!$box) {
                throw new \DomainException('Posta kutusu bulunamadı.');
            }
            $box->setQuotaBytes((int) $text * 1048576);
        }
        $this->em->flush();
        return 'Posta · '.$name.'@'.$mail->domain().' · '.$type;
    }
}
