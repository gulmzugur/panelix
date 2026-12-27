<?php

declare(strict_types=1);

namespace App\Shared\Twig;

/** Route-specific labels and content widths used by the shared panel shell. */
final class PageFrame
{
    private const WIDTHS = [
        'data-[scale=90]:[zoom:.9] data-[scale=110]:[zoom:1.1] data-[scale=125]:[zoom:1.25] data-[font=2]:[&_:is(p,span,label,button,select,input,dt,dd)]:!text-[15px] data-[font=4]:[&_:is(p,span,label,button,select,input,dt,dd)]:!text-[17px] animate-[pxPageIn_.28s_ease] motion-reduce:animate-[none] flex-1 w-full max-w-[1200px] mx-auto px-4 sm:px-7 py-6 pb-24 md:pb-6',
        'animate-[pxPageIn_.28s_ease] motion-reduce:animate-[none] flex-1 w-full max-w-[1200px] mx-auto px-4 sm:px-7 py-6 pb-24',
        'w-full mx-auto px-4 !max-w-[1440px] !pt-0 max-[768px]:px-4 animate-[pxPageIn_.28s_ease] motion-reduce:animate-[none] flex-1 sm:px-7 py-6 pb-24 pd-body',
        'w-full mx-auto px-4 !max-w-[1440px] !pt-0 max-[768px]:px-4 animate-[pxPageIn_.28s_ease] motion-reduce:animate-[none] flex-1 sm:px-7 py-6 pb-24 md:pb-6 pd-body',
        'animate-[pxPageIn_.28s_ease] motion-reduce:animate-[none] flex-1 w-full max-w-[1440px] mx-auto px-4 sm:px-7 py-6 pb-24',
        'w-full mx-auto px-4 !max-w-[1440px] !pt-[22px] max-[768px]:px-4 animate-[pxPageIn_.28s_ease] motion-reduce:animate-[none] flex-1 sm:px-7 py-6 pb-24 md:pb-6 pd-body list-page',
        'animate-[pxPageIn_.28s_ease] motion-reduce:animate-[none] flex-1 w-full max-w-[1500px] mx-auto px-4 sm:px-7 py-6 pb-24 md:pb-6',
        'animate-[pxPageIn_.28s_ease] motion-reduce:animate-[none] flex-1 w-full max-w-[1200px] mx-auto px-4 sm:px-7 py-6 pb-24 md:pb-6',
    ];

    private const PAGES = [
        'panelix_account' => ['', 'Hesap Özeti', 3],
        'panelix_account_activity' => ['', 'Etkinlikler', 3],
        'panelix_account_databases' => ['', 'Veritabanları', 5],
        'panelix_account_limits' => ['', 'Kaynak Limitleri', 3],
        'panelix_account_settings' => ['', 'Ayarlar', 3],
        'panelix_profile' => ['', 'Profil ve Tercihler', 0],
        'panelix_account_sites' => ['', 'Siteler ve Alan Adları', 4],
        'panelix_account_users' => ['', 'Kullanıcılar ve Roller', 3],
        'panelix_accounts' => ['', 'Hesaplar', 6],
        'panelix_activity' => ['Etkinlikler', 'Sistem Etkinliği', 1],
        'panelix_analytics' => ['İzleme', 'Trafik Analitiği', 1],
        'panelix_audits' => ['Etkinlikler', 'Denetim Kayıtları', 1],
        'panelix_backup_plans' => ['Yedekleme', 'Planlar', 1],
        'panelix_backup_targets' => ['Yedekleme', 'Hedefler', 1],
        'panelix_backups' => ['Yedekleme', 'Yedekler', 6],
        'panelix_catalog' => ['Uygulamalar', 'Paket Kataloğu', 1],
        'panelix_changes' => ['', 'Sürüm Notları', 1],
        'panelix_cloudflare_analytics' => ['', 'Trafik Analitiği', 3],
        'panelix_cloudflare_dns' => ['', 'DNS', 3],
        'panelix_cron' => ['Uygulamalar', 'Zamanlanmış Görevler', 1],
        'panelix_dashboard' => ['', 'Genel Bakış', 4],
        'panelix_databases' => ['Uygulamalar', 'Veritabanları', 1],
        'panelix_deployments' => ['Uygulamalar', 'Git ve Yayınlama', 1],
        'panelix_docker' => ['Uygulamalar', 'Docker', 6],
        'panelix_docker_compose' => ['Uygulamalar', 'Docker', 6],
        'panelix_docker_images' => ['Uygulamalar', 'Docker', 6],
        'panelix_docker_networks' => ['Uygulamalar', 'Docker', 6],
        'panelix_docker_volumes' => ['Uygulamalar', 'Docker', 6],
        'panelix_domain' => ['', 'Özet', 2],
        'panelix_domain_advanced_settings' => ['', 'Site Ayarları', 2],
        'panelix_domain_backups' => ['', 'Yedekler', 3],
        'panelix_domain_certificates' => ['', 'SSL', 3],
        'panelix_domain_cron_jobs' => ['', 'Zamanlanmış Görevler', 2],
        'panelix_domain_databases' => ['', 'Veritabanları', 3],
        'panelix_domain_deploy' => ['', 'Yayınlama', 2],
        'panelix_domain_file_manager' => ['', 'Dosyalar', 2],
        'panelix_domain_logs' => ['', 'Kayıtlar', 3],
        'panelix_domain_monitoring' => ['', 'Trafik / İzleme', 3],
        'panelix_domain_nginx_settings' => ['', 'Web Sunucusu Ayarları', 2],
        'panelix_domain_php' => ['', 'Çalışma Ortamı', 2],
        'panelix_domain_security' => ['', 'Güvenlik', 2],
        'panelix_domain_settings' => ['', 'Site Ayarları', 2],
        'panelix_domain_ssh_keys' => ['', 'SSH / SFTP / FTP', 3],
        'panelix_domain_subdomains' => ['', 'Alt Alan Adları', 2],
        'panelix_domain_supervisor' => ['', 'Süreçler', 2],
        'panelix_domain_terminal' => ['', 'Terminal', 3],
        'panelix_domain_users' => ['', 'SSH / SFTP / FTP', 3],
        'panelix_fail2ban' => ['Güvenlik', 'Fail2Ban', 6],
        'panelix_firewall' => ['Güvenlik', 'Firewall / WAF', 6],
        'panelix_health' => ['İzleme', 'Sağlık ve Olaylar', 1],
        'panelix_integrations' => ['', 'Entegrasyonlar', 7],
        'panelix_ip_blocks' => ['Güvenlik', 'IP Engelleme', 6],
        'panelix_logs' => ['İzleme', 'Kayıt Merkezi', 6],
        'panelix_mail' => ['E-posta', 'Özet', 3],
        'panelix_mail_domain' => ['', 'Özet', 3],
        'panelix_mail_logs' => ['E-posta', 'Kayıtlar', 3],
        'panelix_mail_mailboxes' => ['E-posta', 'Posta Kutuları', 3],
        'panelix_mail_queue' => ['E-posta', 'Kuyruk', 3],
        'panelix_mail_routing' => ['E-posta', 'Yönlendirme', 3],
        'panelix_mail_setup' => ['E-posta', 'Kurulum ve Doğrulama', 3],
        'panelix_mail_setup_domain' => ['', 'Kurulum ve Doğrulama', 3],
        'panelix_monitoring' => ['Sunucu', 'Kaynak Kullanımı', 6],
        'panelix_notifications' => ['', 'Bildirimler', 1],
        'panelix_operations' => ['Etkinlikler', 'Operasyon Geçmişi', 1],
        'panelix_processes' => ['Sunucu', 'Arka Plan Süreçleri', 1],
        'panelix_redis' => ['Uygulamalar', 'Redis', 1],
        'panelix_runtimes' => ['Sunucu', 'Çalışma Ortamları', 1],
        'panelix_security_center' => ['Güvenlik', 'Güvenlik Merkezi', 1],
        'panelix_server' => ['Sunucu', 'Sunucu Bilgileri', 6],
        'panelix_services' => ['Sunucu', 'Servisler', 4],
        'panelix_settings' => ['', 'Ayarlar', 0],
        'panelix_sites' => ['', 'Siteler ve Alan Adları', 4],
        'panelix_supervisors' => ['Uygulamalar', 'Supervisor', 1],
        'panelix_terminal' => ['Sunucu', 'Terminal', 1],
        'panelix_traffics' => ['İzleme', 'Trafik Analitiği', 1],
        'panelix_uptime' => ['İzleme', 'Site İzleme', 1],
        'panelix_users' => ['', 'Kullanıcılar', 1],
    ];

    public static function forRoute(?string $route): ?array
    {
        if ($route === null || !isset(self::PAGES[$route])) {
            return null;
        }

        [$parent, $label, $width] = self::PAGES[$route];

        return ['parent' => $parent, 'label' => $label, 'main' => self::WIDTHS[$width]];
    }
}
