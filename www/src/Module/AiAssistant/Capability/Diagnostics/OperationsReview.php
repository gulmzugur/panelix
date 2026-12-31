<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Capability\Diagnostics;

use App\Module\Deploy\Entity\Deployment;
use App\Module\Site\Entity\Domain;

final class OperationsReview
{
    public static function deploy(Domain $site): string
    {
        $recent = $site->deployments()->slice(0, 5);
        if (!$recent) {
            return $site->deploySettings() ? 'Dağıtım kaydı yok. Dal ve tetikleyici ayarlarını inceleyin.' : 'Git dağıtımı ayarlanmamış.';
        }
        $lines = ['Son dağıtımlar'];
        foreach ($recent as $deployment) {
            $hash = $deployment->commitHash();
            $revision = preg_match('/^[0-9a-f]{7,64}$/Di', (string) $hash) ? substr($hash, 0, 8) : '—';
            $lines[] = ($deployment->created()?->format('d.m.Y H:i') ?? '—').' · '.$deployment->status().' · '.$revision
                .($deployment->duration() !== null ? ' · '.$deployment->duration().' sn' : '');
        }
        $lines[] = match (reset($recent)->status()) {
            Deployment::STATUS_FAILED => 'Son dağıtım başarısız. Derleme günlüğünde ilk hatayı ve son başarılı sürümle farkı inceleyin.',
            Deployment::STATUS_SUCCESSFUL => 'Son dağıtım başarılı. Uygulamanın yanıt verdiğini ayrıca kontrol edin.',
            Deployment::STATUS_CANCELED => 'Son dağıtım iptal edildi. Etkin sürümü kontrol edin.',
            default => 'Son kaydın tamamlandığı doğrulanmadı. Tekrar tetiklemeden önce işlem kuyruğunu inceleyin.',
        };

        return implode("\n", $lines);
    }

    public static function workers(Domain $site): string
    {
        $workers = $site->supervisorProcesses();
        $lines = ['Supervisor yapılandırması · '.$workers->count().' süreç tanımı'];
        foreach ($workers->slice(0, 12) as $worker) {
            $lines[] = $worker->name().' · '.($worker->numProcs() ?? 1).' kopya · otomatik başlatma '
                .($worker->autoStart() ? 'açık' : 'kapalı').' · yeniden başlatma '.($worker->autoRestart() ? 'açık' : 'kapalı');
        }
        $lines[] = 'Sürekli çalışması gereken süreçlerin canlı durumunu ve yeniden başlatma ayarını Supervisor ekranından kontrol edin.';

        return implode("\n", $lines);
    }

    public static function readiness(Domain $site): string
    {
        $urgent = $review = [];
        if ($site->webSuspended()) {
            $urgent[] = 'Web erişimi askıya alınmış. Yayın durumunu kontrol edin.';
        }
        $until = $site->activeCertificate()?->validUntil();
        if (!$until) {
            $review[] = 'Etkin sertifika bitiş tarihi yok. TLS sonlandırma noktasını kontrol edin.';
        } elseif ($until->getTimestamp() <= time()) {
            $urgent[] = 'Kayıtlı sertifika süresi geçmiş. Yenilemeyi kontrol edin.';
        } elseif ($until->getTimestamp() < time() + 14 * 86400) {
            $review[] = 'Sertifika '.$until->format('d.m.Y').' tarihinde sona erecek.';
        }
        if (!$site->httpToHttps()) {
            $review[] = 'HTTPS yönlendirmesi kapalı. TLS hazırsa yönlendirmeyi değerlendirin.';
        }
        if ($site->deployments()->first() && $site->deployments()->first()->status() === Deployment::STATUS_FAILED) {
            $urgent[] = 'Son dağıtım başarısız. /deploy ile geçmişi inceleyin.';
        }
        if (in_array($site->type(), ['nodejs', 'python', 'go'], true) && !$site->supervisorProcesses()->count()) {
            $review[] = 'Supervisor kaydı yok. Uygulama sürecini hangi servisin yönettiğini kontrol edin.';
        }
        $lines = ['Yayın kontrolü · '.$site->type().' · '.count($urgent).' öncelikli · '.count($review).' kontrol'];
        foreach ($urgent as $issue) {
            $lines[] = 'Öncelikli · '.$issue;
        }
        foreach ($review as $issue) {
            $lines[] = 'Kontrol · '.$issue;
        }
        $lines[] = 'DNS ve dış erişim sınanmadı.';

        return implode("\n", $lines);
    }
}
