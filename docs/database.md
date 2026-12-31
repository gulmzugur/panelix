# Veritabanı ve tablolar

[Panelix belgeleri](readme.md) / [Geliştirme ve test](readme.md#geliştirme-ve-test)

Panel verisinin nerede tutulduğunu, nasıl yedeklendiğini ve hangi tablonun hangi sütunları içerdiğini inceleyin.

**Bu sayfada**

- [Veri kaynakları](#veri-kaynakları) · [Geçiş ve tutarlılık](#geçiş-ve-tutarlılık) · [Yedekleme](#yedekleme) · [Tablo dizini](#tablo-dizini)
- [Kimlik ve hesaplar](#kimlik-ve-hesaplar) · [Siteler ve çalışma ortamları](#siteler-ve-çalışma-ortamları) · [Veritabanları ve yedekler](#veritabanları-ve-yedekler) · [Dağıtım ve görevler](#dağıtım-ve-görevler)
- [Ağ ve güvenlik](#ağ-ve-güvenlik) · [Posta ve entegrasyonlar](#posta-ve-entegrasyonlar) · [Ölçümler ve günlükler](#ölçümler-ve-günlükler) · [Sağlık ve olaylar](#sağlık-ve-olaylar)

## Veri kaynakları

Panel veritabanı `/opt/panelix/data/panelix.sqlite3` dosyasıdır. Site veritabanları ayrı sunucularda olabilir. Panelin SQLite yedeği sitelerin içerik ve veritabanı yedeklerini kapsamaz.

- `user` panel kimliğini, `account_user` hesap üyeliğini, `account` limit ve tercihleri taşır. `domain` site kayıtlarını hesaplara bağlar.
- `api_token` anahtar özetini, görünen ön eki, yeni tokenların şifreli kopyasını, kapsamları, kullanım ve iptal bilgilerini tutar. `access_code` kısa süreli girişlerde kullanılır.
- `backup_plan` sunucu kapsamında hesap ve site içermez. Hesap kapsamında yalnız `account_id`, site kapsamında hem `account_id` hem `domain_id` saklanır. Site başka hesaba geçerse plan yeniden yapılandırılana kadar çalışmaz. Site silindiğinde bağlı plan ve çalışma geçmişi de silinir.
- `backup_plan.target_id` boşsa yedek yerel diskte tutulur. Uzak bağlantı ayarları `backup_target.settings` içinde saklanır. Hedefin sayısal kimliği ve UUID’si düzenlemelerde değişmez. Bağlı planı bulunan hedef silinemez.
- `operation` işleri, `operation_attempt` denemeleri, `event` denetim kayıtlarını içerir. Bir işlemde her `attempt_no` değeri benzersizdir. İşlem çıktısı yalnızca `operation.output` alanında tutulur. Kuyruk taraması durum, oluşturulma zamanı ve dahili kimlik sırasındaki birleşik indeksi kullanır. `deployment` yayın geçmişini, `backup_plan_run` plan sonuçlarını tutar.
- `site_check` yerel HTTP kontrollerini, `domain_resource_usage` site kaynak ölçümlerini, `instance_*` sunucu örneklerini saklar. Bellek, disk ve ağ sayaçları bayt cinsinden 64 bit tam sayı olarak saklanır.

## Geçiş ve tutarlılık

Sayısal `id` veritabanı ilişkilerinde kullanılır. Panel rotaları ve API, 67 tabloda benzersiz indeksle korunan `uuid` alanını kullanır. Doctrine yeni nesnelere UUIDv4 atar. SQLite tetikleyicileri doğrudan eklenen kayıtlarda eksik UUID değerini üretir. `access_code` kendi özel anahtarını kullanır. Yedekleme hedeflerinde bağlantı ayarlarını karşılaştırmak için kullanılan `fingerprint` alanı kimlik olarak kullanılmaz.

[Migration dizisi](migrations.md) ilk kurulumda 10 adımda 69 uygulama tablosu oluşturur. Doctrine sürüm tablosunu ayrıca yönetir. `notification_read` tablosunun birleşik anahtarı bildirim ve kullanıcı kimliklerinden oluşur. İki kayıttan biri silindiğinde okuma bilgisi de silinir. Kota uyarısının `source` değeri, aşım devam ettiği sürece hesap UUID’si ve kota türünü tutar. Temiz kurulumda `doctrine:schema:validate` eşlemeleri ve şemayı doğrular.

PHP, Node.js ve Python ayarları siteye kendi `domain_id` alanlarıyla bağlanır. Sertifikanın sahibi `certificate.domain_id`, sitenin etkin sertifikası `domain.active_certificate_id` ile belirlenir. Etkin sertifika silindiğinde bu alan boşalır.

## Yedekleme

Kurucu ve `SqliteMiddleware` WAL, yabancı anahtarlar, 5000 ms bekleme süresi, NORMAL eşitleme ve secure_delete ayarlarını kullanır. Yazmalar devam ederken SQLite yedekleme arayüzünü kullanın. Root olarak her işlemde yeni ve özel bir dizin oluşturun.

```bash
set -e
umask 077
dest=$(mktemp -d /opt/panelix/backups/db-XXXXXXXX)
sqlite3 -readonly /opt/panelix/data/panelix.sqlite3 ".backup '$dest/panelix.sqlite3'"
sqlite3 -readonly "$dest/panelix.sqlite3" 'PRAGMA integrity_check; PRAGMA foreign_key_check;'
```

Bütünlük sonucu `ok`, yabancı anahtar ihlal listesi boş olmalıdır. Uygulama ve sırların kopyasını da [geri dönüş planına](release.md) dahil edin.

## Tablo dizini

SQLite iç tabloları hariç doğrudan migration sonucundan alınmıştır. Yalnızca şemada bulunan bir tablo için etkin bir web işlevi varsaymayın.

## Kimlik ve hesaplar

| Tablo | Sütunlar |
| --- | --- |
| `access_code` | `digest`, `purpose`, `subject`, `credential`, `expires` |
| `account` | `id`, `uuid`, `created_at`, `updated_at`, `name`, `status`, `disk_quota_bytes`, `bandwidth_limit_bytes`, `cpu_quota_percent`, `ram_quota_bytes`, `max_processes`, `max_domains`, `max_mailboxes`, `max_databases`, `max_containers`, `notes`, `preferences` |
| `account_user` | `id`, `account_id`, `uuid`, `created_at`, `updated_at`, `email`, `first_name`, `last_name`, `password`, `role`, `enabled`, `last_login`, `preferences` |
| `api_token` | `id`, `user_id`, `uuid`, `created_at`, `updated_at`, `token`, `description`, `expires_at`, `last_used_at`, `scopes`, `revoked_at` |
| `config` | `id`, `uuid`, `config_key`, `config_value` |
| `hosting_plan` | `id`, `uuid`, `name`, `limits`, `features`, `enabled`, `created_at` |
| `timezone` | `id`, `uuid`, `timezone` |
| `user` | `id`, `uuid`, `created_at`, `updated_at`, `email`, `first_name`, `last_name`, `roles`, `password`, `mfa_enabled`, `mfa_secret`, `uses_software_token`, `enabled`, `last_login`, `timezone`, `preferences` |

## Siteler ve çalışma ortamları

`php_settings`, `nodejs_settings` ve `python_settings` kayıtları bir siteye bağlıdır. Her tabloda `domain_id` zorunlu ve benzersizdir. Site silinince ayarları da silinir. PHP-FPM havuz portu, Node.js portu ve Python portu kendi tablolarında benzersizdir. Uygulama port seçerken Go dahil dört çalışma ortamının kayıtlarını kontrol eder. Port değişikliği yayına alınana kadar eski port da aynı siteye ayrılır. PHP-FPM, 9000’den başlayarak ilk boş portu seçer.

| Tablo | Sütunlar |
| --- | --- |
| `app_installation` | `id`, `domain_id`, `uuid`, `profile`, `version`, `status`, `metadata`, `installed_at`, `updated_at` |
| `domain` | `id`, `account_id`, `basic_auth_id`, `active_certificate_id`, `uuid`, `created_at`, `updated_at`, `type`, `domain_name`, `root_directory`, `user`, `user_password`, `ssh_keys`, `http_to_https`, `www_redirect`, `htaccess_rules`, `htaccess_enabled`, `additional_nginx_settings`, `page_speed_enabled`, `page_speed_settings`, `vhost_template`, `site_isolation_enabled`, `reverse_proxy_url`, `varnish_cache`, `allow_traffic_from_cloudflare_only`, `waf_enabled`, `waf_rules_enabled`, `rate_limit_enabled`, `rate_limit_requests`, `rate_limit_burst`, `error_pages_enabled`, `error_pages`, `custom_headers_enabled`, `custom_headers`, `gzip_enabled`, `brotli_enabled`, `go_port`, `web_suspended`, `runtime_options` |
| `ftp_user` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `user_name`, `password`, `directory`, `is_active` |
| `nodejs_settings` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `nodejs_version`, `port`, `npm_start_command` |
| `php_settings` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `php_version`, `pool_port`, `memory_limit`, `max_execution_time`, `max_input_time`, `max_input_vars`, `post_max_size`, `upload_max_file_size`, `additional_configuration`, `opcache_enable`, `pm_max_children`, `pm_process_idle_timeout`, `pm_max_requests` |
| `python_settings` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `python_version`, `port`, `start_command` |
| `runtime_installation` | `id`, `uuid`, `runtime`, `version`, `binary_path`, `status`, `eol_at`, `installed_at`, `metadata` |
| `ssh_user` | `id`, `account_id`, `uuid`, `created_at`, `updated_at`, `user_name`, `ssh_keys`, `password` |
| `subdomain` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `host`, `type`, `root_directory`, `runtime_version`, `redirect_url`, `reverse_proxy_url`, `http_to_https`, `active` |
| `vhost_template` | `id`, `uuid`, `created_at`, `updated_at`, `name`, `type`, `template`, `is_custom` |

## Veritabanları ve yedekler

| Tablo | Sütunlar |
| --- | --- |
| `backup_plan` | `id`, `account_id`, `domain_id`, `target_id`, `uuid`, `created_at`, `updated_at`, `name`, `enabled`, `minute`, `hour`, `day_of_month`, `month`, `day_of_week`, `keep_local`, `keep_remote`, `scope`, `last_run_at`, `notify_email` |
| `backup_plan_run` | `id`, `plan_id`, `uuid`, `started_at`, `finished_at`, `status`, `message`, `files`, `duration` |
| `backup_target` | `id`, `uuid`, `fingerprint`, `name`, `settings`, `checked`, `reachable` |
| `database` | `id`, `domain_id`, `database_server_id`, `uuid`, `created_at`, `updated_at`, `name`, `type` |
| `database_server` | `id`, `uuid`, `created_at`, `updated_at`, `is_active`, `is_default`, `engine`, `version`, `host`, `port`, `user_name`, `password` |
| `database_user` | `id`, `database_id`, `uuid`, `created_at`, `updated_at`, `user_name`, `password`, `permissions` |
| `doctrine_migration_versions` | `version`, `executed_at`, `execution_time` |
| `redis_profile` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `name`, `username`, `database_index`, `credential` |

Veritabanı oluşturulurken seçilen türle uyumlu etkin sunucular arasından önce varsayılan sunucu, eşitlik durumunda ilk kaydedilen sunucu kullanılır. MongoDB için panel sunucusunda /usr/bin/mongosh bulunmalı ve yönetici hesabı admin veritabanında doğrulanabilmelidir. Bağlantıda kayıtlı adres ve port kullanılır.

## Dağıtım ve görevler

| Tablo | Sütunlar |
| --- | --- |
| `cron_job` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `minute`, `hour`, `day_of_month`, `month`, `day_of_week`, `command`, `is_active`, `last_execution`, `notification_email` |
| `cron_job_run` | `id`, `cron_job_id`, `uuid`, `started_at`, `finished_at`, `duration_ms`, `exit_code`, `output` |
| `deploy_settings` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `provider`, `repository_url`, `branch`, `webhook_secret`, `auto_deploy_enabled`, `build_command`, `release_directory`, `env_vars`, `keep_releases`, `use_panel_credentials` |
| `deployment` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `status`, `commit_hash`, `commit_message`, `release`, `release_tag`, `trigger`, `log`, `duration` |
| `docker_compose_project` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `name`, `compose_file`, `content`, `status` |
| `docker_container` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `name`, `container_id`, `image`, `ports`, `env`, `volumes`, `restart_policy`, `status` |
| `git_account` | `id`, `uuid`, `created_at`, `updated_at`, `provider`, `account_name`, `token`, `connected` |
| `operation` | `id`, `uuid`, `operation_key`, `type`, `status`, `stage`, `progress`, `actor_type`, `actor_id`, `account_id`, `resource_type`, `resource_id`, `payload`, `output`, `error_code`, `retries`, `max_retries`, `cancellable`, `lease_owner`, `lease_expires_at`, `correlation_id`, `created_at`, `started_at`, `finished_at` |
| `operation_attempt` | `id`, `operation_id`, `uuid`, `attempt_no`, `status`, `error_code`, `duration_ms`, `started_at`, `finished_at` |
| `supervisor_process` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `name`, `command`, `working_directory`, `user_name`, `num_procs`, `auto_start`, `auto_restart`, `stop_timeout` |

## Ağ ve güvenlik

| Tablo | Sütunlar |
| --- | --- |
| `basic_auth` | `id`, `uuid`, `created_at`, `updated_at`, `user_name`, `password` |
| `blocked_bot` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `bot_name` |
| `blocked_ip` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `ip` |
| `certificate` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `type`, `name`, `domains`, `auto_renew`, `valid_until` |
| `cloudflare_zone` | `id`, `domain_id`, `uuid`, `created_at`, `updated_at`, `zone_id`, `zone_name`, `always_use_https`, `automatic_https_rewrites`, `ssl_mode`, `development_mode`, `dnssec_enabled` |
| `firewall_rule` | `id`, `uuid`, `created_at`, `updated_at`, `type`, `port`, `protocol`, `source_ip`, `is_active` |
| `security_scan` | `id`, `domain_id`, `uuid`, `scan_type`, `status`, `started_at`, `finished_at`, `summary` |
| `security_scan_finding` | `id`, `scan_id`, `uuid`, `severity`, `kind`, `target`, `detail`, `suggested_action_key`, `resolved_at` |

## Posta ve entegrasyonlar

| Tablo | Sütunlar |
| --- | --- |
| `integration_connection` | `id`, `uuid`, `provider`, `name`, `account_id`, `encrypted_credential`, `status`, `last_test_at`, `last_test_result`, `metadata`, `created_at`, `updated_at` |
| `mail_alias` | `id`, `mail_domain_id`, `uuid`, `source_local_part`, `destination`, `active`, `created_at`, `updated_at` |
| `mail_domain` | `id`, `uuid`, `domain`, `active`, `created_at`, `updated_at` |
| `mailbox` | `id`, `mail_domain_id`, `uuid`, `local_part`, `password_hash`, `active`, `quota_bytes`, `created_at`, `updated_at` |
| `notification` | `id`, `uuid`, `title`, `message`, `type`, `created_at`, `source` |
| `notification_read` | `notification_id`, `user_id` |
| `notification_delivery` | `id`, `incident_id`, `uuid`, `channel`, `target`, `status`, `attempts`, `last_error`, `created_at`, `delivered_at` |
| `webhook_endpoint` | `id`, `uuid`, `url`, `secret_ref`, `events`, `enabled`, `created_at` |

## Ölçümler ve günlükler

| Tablo | Sütunlar |
| --- | --- |
| `domain_bandwidth` | `id`, `domain_id`, `uuid`, `day`, `rx_bytes`, `tx_bytes`, `inode`, `log_offset` |
| `domain_resource_usage` | `id`, `domain_id`, `uuid`, `created_at`, `cpu_percent`, `memory_bytes`, `process_count` |
| `event` | `id`, `uuid`, `event`, `user_name`, `remote_address`, `payload`, `created_at`, `actor_type`, `actor_id`, `target_type`, `target_id`, `target_label`, `before_state`, `after_state`, `correlation_id`, `result` |
| `instance_cpu` | `id`, `uuid`, `created_at`, `value`, `details` |
| `instance_disk_usage` | `id`, `uuid`, `created_at`, `file_system`, `used_bytes`, `available_bytes` |
| `instance_load_average` | `id`, `uuid`, `created_at`, `load1`, `load5`, `load15` |
| `instance_memory` | `id`, `uuid`, `created_at`, `used`, `available`, `swap_used` |
| `instance_network` | `id`, `uuid`, `created_at`, `rx_bytes`, `tx_bytes` |
| `site_check` | `id`, `domain_id`, `uuid`, `measured_at`, `duration_ms`, `http_status` |
| `site_log_source` | `id`, `domain_id`, `uuid`, `log_type`, `path`, `rotation`, `enabled` |

## Sağlık ve olaylar

| Tablo | Sütunlar |
| --- | --- |
| `ai_analysis_run` | `id`, `incident_id`, `uuid`, `connection_id`, `provider`, `model`, `prompt_version`, `input_ref`, `output`, `suggested_actions`, `usage_tokens`, `status`, `created_at` |
| `health_check_definition` | `id`, `domain_id`, `uuid`, `scope`, `target`, `check_type`, `interval_seconds`, `timeout_seconds`, `expected`, `threshold_fails`, `window_seconds`, `verify_retries`, `notify_level`, `enabled`, `created_at`, `updated_at` |
| `health_check_run` | `id`, `definition_id`, `uuid`, `started_at`, `finished_at`, `result`, `latency_ms`, `error`, `measurements` |
| `incident` | `id`, `uuid`, `account_id`, `resource_type`, `resource_id`, `severity`, `status`, `signature`, `correlation_key`, `title`, `first_seen_at`, `last_seen_at`, `occurrences`, `acknowledged_by`, `muted_until`, `resolved_at`, `created_at`, `updated_at` |
| `incident_evidence` | `id`, `incident_id`, `uuid`, `kind`, `ref`, `time_from`, `time_to`, `masked_summary` |
| `remediation_action` | `id`, `uuid`, `action_key`, `version`, `risk`, `preconditions`, `params_schema`, `verify_steps`, `enabled` |
| `remediation_policy` | `id`, `uuid`, `account_id`, `action_key`, `mode`, `max_retries`, `cooldown_seconds`, `daily_limit`, `window_start`, `window_end`, `min_severity` |
| `remediation_run` | `id`, `incident_id`, `uuid`, `action_key`, `policy_id`, `operation_id`, `actor_type`, `attempt`, `status`, `result`, `started_at`, `finished_at` |
