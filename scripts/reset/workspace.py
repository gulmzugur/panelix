"""Panelix inventory and reversible workspace transaction. Run through reset.sh."""
from contextlib import contextmanager
import hashlib
import os
import pwd
import re
import signal
import sqlite3
import stat
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path('/opt/panelix')
DATABASE = ROOT / 'data/panelix.sqlite3'
ARCHIVE = Path('/var/backups/panelix')
TARGETS = {
    'logrotate/panelix': Path('/etc/logrotate.d/panelix'),
    'php-fpm/conf.d/90-panelix.ini': Path('/etc/panelix/fpm/conf.d/90-panelix.ini'),
    'systemd/panelix-terminal.service': Path('/etc/systemd/system/panelix-terminal.service'),
}
TABLES = ('cron_job_run', 'cron_job', 'subdomain', 'php_settings', 'nodejs_settings',
          'python_settings', 'domain_bandwidth', 'domain_resource_usage', 'site_check',
          'site_log_source', 'domain')


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def run(*args):
    print('CHECK', *args, flush=True)
    subprocess.run(args, check=True, timeout=90, stdin=subprocess.DEVNULL)


def inspect(path, directory=False):
    require(path.resolve() == path and not path.is_symlink(), f'Unsafe path: {path}')
    meta = path.lstat()
    valid = stat.S_ISDIR(meta.st_mode) if directory else stat.S_ISREG(meta.st_mode) and meta.st_nlink == 1
    require(valid, f'Unexpected file type: {path}')
    return meta


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def repairs():
    entries = {}
    for line in (ROOT / 'scripts/reset/manifest').read_text().splitlines():
        checksum, name = line.split()
        require(name in TARGETS and name not in entries, 'Invalid manifest entry')
        entries[name] = checksum
    require(entries.keys() == TARGETS.keys(), 'Incomplete manifest')
    changes = {}
    for name, target in TARGETS.items():
        source = ROOT / 'services' / name
        meta = inspect(source)
        require(meta.st_uid == 0 and not meta.st_mode & 0o022 and digest(source) == entries[name],
                f'Untrusted repair source: {source}')
        parent = inspect(target.parent, True)
        require(parent.st_uid == 0 and not parent.st_mode & 0o022, f'Unsafe directory: {target.parent}')
        if os.path.lexists(target):
            meta = inspect(target)
            if digest(target) == entries[name] and meta.st_uid == meta.st_gid == 0 and stat.S_IMODE(meta.st_mode) == 0o644:
                continue
        changes[target] = (source, entries[name])
    return changes


def mounts():
    return {Path(re.sub(r'\\([0-7]{3})', lambda m: chr(int(m[1], 8)), line.split()[4]))
            for line in Path('/proc/self/mountinfo').read_text().splitlines()}


def records(db):
    # Explicit deletes only. Never let schema cascades modify unrelated resources.
    for name, sql in db.execute("SELECT name,sql FROM sqlite_master WHERE type='trigger'"):
        require(name.startswith('assign_') and 'AFTER INSERT' in sql.upper(), 'Review trigger: ' + name)
    require(not db.execute("SELECT 1 FROM operation WHERE status IN ('queued','running')").fetchone(),
            'Drain queued and running operations first')
    require(not db.execute('PRAGMA foreign_key_check').fetchone(), 'Existing foreign key violation')
    require(not db.execute("SELECT 1 FROM domain WHERE coalesce(ssh_keys,'') NOT IN ('','[]')").fetchone(),
            'SSH key metadata is protected')
    for child, parent, column in db.execute("""
        SELECT m.name, f."table", f."from" FROM sqlite_master m, pragma_foreign_key_list(m.name) f
        WHERE m.type = 'table'
    """):
        if parent not in TABLES or child in TABLES:
            continue
        require(re.fullmatch('[a-z_]+', child) and re.fullmatch('[a-z_]+', column), 'Unknown schema')
        require(not db.execute(f'SELECT 1 FROM "{child}" WHERE "{column}" IS NOT NULL LIMIT 1').fetchone(),
                f'Protected dependency: {child}.{column}')
    return {table: db.execute(f'SELECT count(*) FROM "{table}"').fetchone()[0] for table in TABLES}


def inventory(db):
    files = {}
    pools = set()
    boundaries = mounts()

    def add(path, directory=False):
        if not os.path.lexists(path):
            return
        meta = inspect(path, directory)
        require(not any(path == point or path in point.parents for point in boundaries), f'Mount: {path}')
        require(path not in files, f'Duplicate target: {path}')
        files[path] = (meta.st_dev, meta.st_ino, meta.st_mtime_ns)

    for key, uuid, host, user in db.execute('SELECT id,uuid,domain_name,user FROM domain ORDER BY id'):
        require(re.fullmatch('[a-z][a-z0-9_-]{2,31}', user) and user not in ('root', 'panelix'), 'Invalid site user')
        require(re.fullmatch('[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}', uuid), 'Invalid site UUID')
        account = pwd.getpwnam(user)
        home = Path(account.pw_dir)
        require(re.fullmatch(r'/home/[a-z0-9_-]+/[a-z0-9_.-]+', str(home))
                and home.name in (host, user) and account.pw_uid >= 1000
                and inspect(home, True).st_uid == account.pw_uid, f'Unverified site home: {home}')
        print('SITE', uuid, host, user)
        names = [host] + [row[0] for row in db.execute('SELECT host FROM subdomain WHERE domain_id=?', (key,))]
        for name in names:
            require(re.fullmatch(r'[a-z0-9][a-z0-9.-]*\.[a-z0-9-]+', name) and '..' not in name
                    and (name == host or name.endswith('.' + host)), 'Invalid site hostname')
            vhost = Path('/etc/nginx/sites-enabled') / (name + '.conf')
            add(vhost)
            if vhost in files:
                content = vhost.read_text()
                servers = re.findall(r'(?m)^[ \t]*server_name[ \t]+([^;\n]+);', content)
                require(servers and all(name in values.split() for values in servers)
                        and str(home) + '/' in content, f'Unverified vhost: {vhost}')
            if name != host:
                add(home / name / 'htdocs', True)
        for part in ('htdocs', 'logs', 'tmp'):
            add(home / part, True)
        cron = Path('/etc/cron.d')
        for file in (cron / ('panelix-site-' + uuid), cron / user):
            if file == cron / 'panelix':
                continue
            add(file)
            if file in files:
                lines = file.read_text().splitlines()
                require(lines and lines[0] == '# Created by Panelix', f'Unmanaged cron: {file}')
                for line in lines[1:]:
                    if line.strip() and not line.startswith(('#', 'MAILTO=')):
                        fields = line.split(maxsplit=6)
                        require(len(fields) == 7 and fields[5] == user, f'Mixed cron: {file}')
        for version, in db.execute('SELECT php_version FROM php_settings WHERE domain_id=?', (key,)):
            require(re.fullmatch(r'[0-9]+\.[0-9]+', version), 'Invalid FPM version')
            pool = Path('/etc/php') / version / 'fpm/pool.d' / (host + '.conf')
            add(pool)
            if pool in files:
                lines = pool.read_text().splitlines()
                require(lines[0] == f'[{host}]' and f'user = {user}' in lines, f'Unverified FPM pool: {pool}')
                pools.add(version)

    for path in (ROOT / 'logs', ROOT / 'www/var/log'):
        if path.is_dir():
            inspect(path, True)
            for item in sorted(path.iterdir()):
                if re.fullmatch(r'[a-zA-Z0-9_-]+\.log\.[0-9]+(?:\.gz)?', item.name):
                    add(item)
    for path in ('www/var/cache/prod', 'www/var/tmp'):
        add(ROOT / path, True)
    return files, sorted(pools)


def plan(db):
    files, pools = inventory(db)
    changes = repairs()
    for path in files:
        print('QUARANTINE', path)
    for path in changes:
        print('REPAIR', path)
    print('RELOAD', *['php' + version + '-fpm' for version in pools], 'panelix-fpm nginx')
    print('RESTART panelix-terminal')
    counts = records(db)
    for table, count in counts.items():
        print('ROWS', table, count)
    return files, pools, changes, counts


def services(pools):
    run('systemctl', 'daemon-reload')
    run('nginx', '-t')
    for version in pools:
        run('/usr/sbin/php-fpm' + version, '-t')
    for unit in [f'php{version}-fpm' for version in pools] + ['panelix-fpm', 'panelix-terminal', 'nginx']:
        run('systemctl', 'restart' if unit == 'panelix-terminal' else 'reload', unit)
        run('systemctl', 'is-active', '--quiet', unit)


@contextmanager
def directory(path):
    flags = os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW
    fd = os.open('/', flags)
    try:
        for name in path.parts[1:-1]:
            child = os.open(name, flags, dir_fd=fd)
            os.close(fd)
            fd = child
        yield fd
    finally:
        os.close(fd)


def move(path, target, expected):
    # Pin the parent and refuse a substituted directory or file before rename.
    with directory(path) as parent:
        meta = os.stat(path.name, dir_fd=parent, follow_symlinks=False)
        require((meta.st_dev, meta.st_ino, meta.st_mtime_ns) == expected, f'Changed: {path}')
        require(not os.path.lexists(target), f'Collision: {target}')
        os.rename(path.name, target, src_dir_fd=parent)


def apply(db, preview):
    files, pools, changes, counts = preview
    revision = db.execute('PRAGMA data_version').fetchone()
    ARCHIVE.mkdir(mode=0o700, exist_ok=True)
    meta = inspect(ARCHIVE, True)
    require(meta.st_uid == 0 and not meta.st_mode & 0o077, 'Private backup directory required')
    require(all(identity[0] == meta.st_dev for identity in files.values()), 'Cross-device move refused')
    backup = Path(tempfile.mkdtemp(prefix='reset-', dir=ARCHIVE))
    print('BACKUP', backup, flush=True)
    (backup / 'inventory').write_text(''.join(f'{path}\n' for path in (*files, *changes)))
    with sqlite3.connect(backup / 'panelix.sqlite3') as copy:
        db.backup(copy)
        require(copy.execute('PRAGMA integrity_check').fetchone() == ('ok',), 'Invalid database backup')

    moved = []
    restored = []
    db.execute('BEGIN IMMEDIATE')
    try:
        db.execute('PRAGMA defer_foreign_keys=ON')
        require(db.execute('PRAGMA data_version').fetchone() == revision, 'Concurrent database change')
        require(plan(db) == preview, 'Plan changed. Preview again.')
        for path, identity in files.items():
            saved = backup / path.relative_to('/')
            saved.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
            print('MOVE', path, flush=True)
            move(path, saved, identity)
            moved.append((path, saved))
            require(not os.path.lexists(path) and saved.exists(), f'Failed move: {path}')
        for target, (source, checksum) in changes.items():
            saved = backup / target.relative_to('/')
            saved.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
            if target.exists():
                os.link(target, saved)
            with tempfile.NamedTemporaryFile(dir=target.parent, delete=False) as temp:
                temp.write(source.read_bytes())
                os.fchmod(temp.fileno(), 0o644)
            staged = Path(temp.name)
            try:
                require(digest(staged) == checksum, f'Invalid source: {source}')
                os.replace(staged, target)
                restored.append((target, saved))
            finally:
                staged.unlink(missing_ok=True)
            require(digest(target) == checksum, f'Repair failed: {target}')
            print('REPAIRED', target, flush=True)

        for table, count in counts.items():
            if count:
                result = db.execute(f'DELETE FROM "{table}"')
                require(result.rowcount == count, f'Row count changed: {table}')
                print('CLEARED', table, count)
        require(db.total_changes == sum(counts.values()), 'Unexpected cascade or trigger')
        require(not db.execute('PRAGMA foreign_key_check').fetchone(), 'Orphaned records')
        run('runuser', '-u', 'panelix', '--', 'php', str(ROOT / 'www/bin/console'),
            'cache:warmup', '--env=prod', '--no-debug')
        services(pools)
        status = subprocess.check_output([
            'curl', '-qksS', '--noproxy', '*', '--max-time', '8', '--retry', '2', '--retry-connrefused',
            '-o', '/dev/null', '-w', '%{http_code}', 'https://127.0.0.1:8443/login',
        ], timeout=30)
        require(status == b'200', 'Panel login unavailable')
        db.commit()
    except BaseException:
        db.rollback()
        print('ROLLBACK', backup, flush=True)
        for target, saved in reversed(restored):
            if saved.exists():
                os.replace(saved, target)
            else:
                target.unlink()
        for path, saved in reversed(moved):
            with directory(path) as parent:
                if os.path.lexists(path):
                    print('CONFLICT, retained backup:', saved)
                    continue
                os.rename(saved, path.name, dst_dir_fd=parent)
        if moved or restored:
            services(pools)
        raise


def interrupt(number, frame):
    raise InterruptedError(f'Interrupted by signal {number}')


def main():
    require(os.geteuid() == 0 and len(sys.argv) == 2, 'Use reset.sh as root')
    os.umask(0o077)
    require(os.path.samefile('/proc/self/fd/9', ROOT / 'scripts/reset/reset.sh'), 'Missing lock')
    inspect(DATABASE)
    require(DATABASE not in mounts(), 'Mounted database')
    require(DATABASE.stat().st_uid == pwd.getpwnam('panelix').pw_uid, 'Unexpected database owner')
    for suffix in ('-wal', '-shm', '-journal'):
        path = Path(str(DATABASE) + suffix)
        if os.path.lexists(path):
            inspect(path)
    # Never create WAL sidecars during a preview.
    wal = Path(str(DATABASE) + '-wal')
    if wal.exists():
        require(Path(str(DATABASE) + '-shm').exists(), 'WAL without SHM: check panelix-mail-db')
    uri = DATABASE.as_uri()
    with sqlite3.connect(uri + ('?mode=ro' if wal.exists() else '?immutable=1'), uri=True) as db:
        db.execute('PRAGMA trusted_schema=OFF')
        db.execute('BEGIN')
        preview = plan(db)
    if sys.argv[1] == '--dry-run':
        print('PREVIEW ONLY')
        return
    require(sys.argv[1] == '--apply' and sys.stdin.isatty() and os.getenv('SSH_CONNECTION'), 'SSH required')
    phrase = 'RESET ' + os.uname().nodename
    require(input(f'Type {phrase} to quarantine these workspaces: ') == phrase, 'Cancelled')
    for number in (signal.SIGHUP, signal.SIGTERM):
        signal.signal(number, interrupt)
    with sqlite3.connect(uri + '?mode=rw', uri=True, timeout=5) as db:
        db.execute('PRAGMA trusted_schema=OFF')
        db.execute('PRAGMA foreign_keys=ON')
        apply(db, preview)


if __name__ == '__main__':
    main()
