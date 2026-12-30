<?php

declare(strict_types=1);

namespace App\Module\AiAssistant\Security;

use App\Module\Panel\Service\Settings;
use Doctrine\DBAL\Connection;

final class Ledger
{
    public const GROUPS = [
        'review' => 'İnceleme', 'site' => 'Site yönetimi', 'files' => 'Dosyalar', 'database' => 'Veritabanı',
        'backup' => 'Yedekleme', 'restore' => 'Geri yükleme', 'mail' => 'Posta', 'deploy' => 'Dağıtım ve cron',
        'code' => 'Kod üretimi', 'logs' => 'Günlük paylaşımı', 'services' => 'Servisler',
    ];
    public const LIMITS = ['requests' => 'İstek', 'operations' => 'İşlem', 'tokens' => 'Token'];

    public function __construct(private readonly Connection $db, private readonly Settings $settings)
    {
    }

    public static function limits(array $input): array
    {
        $limits = [];
        foreach (['day', 'month'] as $period) {
            foreach (self::LIMITS as $key => $_) {
                $k = $period.'_'.$key;
                $limits[$k] = max(0, min(1000000000, (int) ($input[$k] ?? 0)));
            }
        }
        return $limits;
    }

    public function policy(): array
    {
        return json_decode($this->settings->get('assistant_rules') ?? '{}', true, 16, JSON_THROW_ON_ERROR);
    }

    public function permit(string $scope, string $group): void
    {
        if (str_starts_with($scope, 'root:')) {
            return;
        }
        [$tenant, $member] = explode(':', $scope);
        $rules = $this->policy();
        $defaults = ['review', 'site', 'files', 'database', 'backup'];
        if (!in_array($group, $rules[$tenant]['groups'] ?? $defaults, true)
            || !in_array($group, $rules[$member]['groups'] ?? array_keys(self::GROUPS), true)) {
            throw new \DomainException('AiAssistant yetkisi kapalı · '.(self::GROUPS[$group] ?? $group));
        }
    }

    public function configure(string $scope, string $id, array $input): void
    {
        $options = self::limits($input);
        foreach (['input', 'output'] as $field) {
            $value = $input[$field] ?? '';
            $options[$field] = $value === '' ? null : max(0, min(1000000, (float) $value));
        }
        $this->db->update('ai_provider', ['preferences' => json_encode($options, JSON_THROW_ON_ERROR)], compact('scope', 'id'));
    }

    public function begin(string $scope, array $connection, string $chat, string $action, string $target = '',
        string $approval = '', array $parameters = [], int $tokens = 0): int
    {
        $tenant = explode(':', $scope)[0];
        $created = time();
        $limits = $this->policy()[$tenant] ?? [];
        $preferences = json_decode($connection['preferences'] ?? '{}', true);
        $provider = $connection['id'];
        // Only validated identifiers and fingerprints enter the audit log. Never persist raw prompts or secrets.
        $parameters = json_encode($parameters, JSON_THROW_ON_ERROR);
        return $this->db->transactional(function () use ($scope, $tenant, $created, $chat, $approval, $target, $action,
            $parameters, $provider, $connection, $tokens, $limits, $preferences): int {
            // Acquire SQLite's writer lock before summing pending and completed reservations.
            $this->db->insert('ai_activity', compact('created', 'scope', 'tenant', 'provider', 'chat', 'action', 'target', 'approval', 'parameters', 'tokens')
                + ['reserved' => $tokens, 'state' => 'pending', 'kind' => $connection['kind'], 'model' => $connection['model']]);
            $id = (int) $this->db->lastInsertId();
            foreach (['day' => gmdate('Y-m-d'), 'month' => gmdate('Y-m-01')] as $period => $date) {
                foreach ([$limits, $preferences] as $index => $rule) {
                    if (!array_filter($rule)) {
                        continue;
                    }
                    $where = $index ? ' AND scope=? AND provider=?' : '';
                    $args = [$tenant, strtotime($date.' UTC')];
                    if ($index) {
                        array_push($args, $scope, $provider);
                    }
                    $usage = $this->db->fetchAssociative("SELECT SUM(action='request') AS requests,
                        SUM(action NOT IN ('request','preview','denied')) AS operations, SUM(CASE WHEN estimated=1 THEN MAX(reserved,tokens) ELSE tokens END) AS tokens FROM ai_activity
                        WHERE tenant=? AND created>=?".$where, $args);
                    foreach (self::LIMITS as $key => $label) {
                        $limit = $rule[$period.'_'.$key] ?? 0;
                        if (!in_array($action, ['preview', 'denied'], true) && $limit && $usage[$key] > $limit && ($action === 'request' ? $key !== 'operations' : $key === 'operations')) {
                            throw new \DomainException(($period === 'day' ? 'Günlük' : 'Aylık').' sınır aşılıyor · '.$label);
                        }
                    }
                }
            }
            return $id;
        });
    }

    public function finish(int $id, string $state, string $result = '', array $usage = []): void
    {
        $this->db->update('ai_activity', compact('state', 'result') + $usage, ['id' => $id]);
    }

    public function report(string $scope, bool $admin = false): array
    {
        $where = $admin && str_starts_with($scope, 'root:') ? '1=1' : 'scope=?';
        $args = $where === '1=1' ? [] : [$scope];
        return [
            'totals' => $this->db->fetchAssociative("SELECT COUNT(*) AS requests, COALESCE(SUM(tokens),0) AS tokens,
                MAX(estimated) AS estimated, COALESCE(SUM(state='error'),0) AS errors,
                CASE WHEN COUNT(cost)=COUNT(*) THEN SUM(cost) END AS cost
                FROM ai_activity WHERE $where AND action='request' AND created>=?", [...$args, strtotime(gmdate('Y-m-01').' UTC')]),
            'usage' => $this->db->fetchAllAssociative("SELECT scope,provider,kind,model,chat,COUNT(*) AS requests,
                SUM(tokens) AS tokens,MAX(estimated) AS estimated,ROUND(AVG(latency)) AS latency,
                ROUND(100.0*SUM(state='error')/COUNT(*),1) AS errors, CASE WHEN COUNT(cost)=COUNT(*) THEN SUM(cost) END AS cost
                FROM ai_activity WHERE $where AND action='request' AND created>=? GROUP BY scope,provider,kind,model,chat
                ORDER BY MAX(id) DESC LIMIT 100", [...$args, strtotime(gmdate('Y-m-01').' UTC')]),
            'audit' => $this->db->fetchAllAssociative("SELECT * FROM ai_activity WHERE $where AND action!='request'
                ORDER BY id DESC LIMIT 100", $args),
        ];
    }
}
