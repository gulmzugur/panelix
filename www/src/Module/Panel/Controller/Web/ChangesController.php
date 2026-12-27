<?php

declare(strict_types=1);

namespace App\Module\Panel\Controller\Web;

use Doctrine\DBAL\Connection;
use DoctrineMigrations\Version20261225120100;
use DoctrineMigrations\Version20261225120300;
use DoctrineMigrations\Version20261225120500;
use DoctrineMigrations\Version20261225120600;
use DoctrineMigrations\Version20261225120800;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;

final class ChangesController extends AbstractController
{
    private const NOTES = [
        [
            'version' => Version20261225120800::class,
            'heading' => 'Site İzleme',
            'description' => 'Yerel erişim kontrolleri ve sertifika süreleri site bazında saklanıyor.',
            'route' => 'panelix_uptime',
        ],
        [
            'version' => Version20261225120600::class,
            'heading' => 'Yedek Hedefleri',
            'description' => 'SFTP ve S3 bağlantılarını kaydedip planlarda kullanabilirsiniz.',
            'route' => 'panelix_backup_targets',
        ],
        [
            'version' => Version20261225120500::class,
            'heading' => 'Git ve Yayınlama',
            'description' => 'Özel depolar için panel erişimini yönetici onayına bağladık.',
            'route' => 'panelix_deployments',
        ],
        [
            'version' => Version20261225120300::class,
            'heading' => 'Siteler',
            'description' => 'Go uygulamalarının dinlediği portu siteye göre ayarlayabilirsiniz.',
            'route' => 'panelix_sites',
        ],
        [
            'version' => Version20261225120100::class,
            'heading' => 'Panel erişimi',
            'description' => 'Tek kullanımlık kurtarma kodları ve parola sıfırlama bağlantıları eklendi.',
            'route' => 'panelix_profile',
        ],
    ];

    public function index(Connection $db): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');

        $changes = [];
        if ($db->createSchemaManager()->tablesExist(['doctrine_migration_versions'])) {
            $versions = $db->fetchFirstColumn('SELECT version FROM doctrine_migration_versions');
            foreach (self::NOTES as $note) {
                if (in_array($note['version'], $versions, true)) {
                    $changes[] = $note;
                }
            }
        }

        return $this->render('web/Panel/changes.html.twig', ['changes' => $changes]);
    }
}
