"""Assemble a fresh Panelix archive from the application and service sources."""
import hashlib
import os
from pathlib import Path
import re
import shutil
import subprocess
import tarfile
import tempfile

root = Path(__file__).resolve().parents[2]
output = root / 'www/var/release'
output.mkdir(parents=True, exist_ok=True)
archive = output / 'panelix.tar.gz'
composer = shutil.which('composer')
if not composer:
    raise SystemExit('Composer is required')

with tempfile.TemporaryDirectory(dir=output) as directory:
    stage = Path(directory) / 'panelix'
    app = stage / 'www'
    for part in ('services', 'data/nginx/templates', 'scripts', 'www/src', 'www/migrations',
                 'www/config', 'www/templates', 'www/translations', 'www/public'):
        for source in (root / part).rglob('*'):
            rel = source.relative_to(root)
            if source.is_symlink():
                raise ValueError(f'Unexpected symlink {rel}')
            if (not source.is_file() or source.name.startswith('.') or
                    source.name in ('init.sh', 'build.py', 'reference.php', 'sign.php', 'stage.py') or
                    {'__pycache__', 'ssl-certificates', 'secrets'} & set(rel.parts) or
                    rel.as_posix().startswith('www/public/bundles/') or
                    source.suffix.lower() in ('.sqlite', '.sqlite3', '.key', '.pem', '.log', '.bak', '.pyc')):
                continue
            dest = stage / rel
            dest.parent.mkdir(parents=True, exist_ok=True)
            shutil.copyfile(source, dest)
    for file in ('install.sh', 'LICENSE', 'README.md', 'www/composer.json', 'www/composer.lock',
                 'www/symfony.lock', 'www/bin/console', 'www/bin/panelix'):
        (stage / file).parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(root / file, stage / file)

    # No environment overrides, credentials, databases or runtime files from the build host.
    version = re.search(r'^APP_VERSION=([a-zA-Z0-9._+-]+)$', (root/'www/.env').read_text(), re.M)
    if not version:
        raise ValueError('Missing APP_VERSION')
    (app/'.env').write_text('APP_ENV=prod\nAPP_DEBUG=0\nAPP_VERSION='+version[1]+
        '\nAPP_LOCALE=tr\nAPP_TIMEZONE=UTC\nPANELIX_HOME=/opt/panelix\nAPP_SHARE_DIR=var/share\n'
        'DEFAULT_URI=http://localhost\nAPP_SECRET=\nMAILER_DSN=null://null\nLOCK_DSN=flock\n', encoding='utf8', newline='\n')
    env = dict(os.environ, APP_ENV='prod', APP_DEBUG='0')
    subprocess.run([composer, 'install', '--no-interaction', '--no-progress', '--no-dev',
                    '--no-scripts', '--prefer-dist', '--optimize-autoloader'], cwd=app, env=env, check=True)
    if (app/'vendor/symfony/maker-bundle').exists() or not (app/'vendor/autoload_runtime.php').is_file():
        raise ValueError('Invalid production dependencies')

    def permissions(entry):
        entry.uid = entry.gid = 0
        entry.uname = entry.gname = 'root'
        entry.mode = 0o755 if entry.isdir() or entry.name.startswith(
            ('panelix/scripts/', 'panelix/install.sh', 'panelix/www/bin/', 'panelix/www/vendor/bin/')) else 0o644
        return entry

    tmp = Path(directory) / archive.name
    with tarfile.open(tmp, 'w:gz', compresslevel=5) as bundle:
        bundle.add(stage, arcname='panelix', filter=permissions)
    tmp.replace(archive)
digest = hashlib.sha256(archive.read_bytes()).hexdigest()
archive.with_suffix('.gz.sha256').write_text(f'{digest}  {archive.name}\n', encoding='ascii', newline='\n')
print(archive, digest)
