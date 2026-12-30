"""Stage an already signed release in a local static site. Never publish or sign here."""
import hashlib
from pathlib import Path
import shutil
import subprocess
import sys
import tarfile
import tempfile


def verify(feed):
    result = subprocess.run(
        ['php', str(Path(__file__).with_name('feed.php')), str(feed)],
        check=True, text=True, capture_output=True, timeout=15,
    )
    version, digest = result.stdout.strip().split()
    return version, digest


def checksum(path):
    digest = hashlib.sha256()
    with path.open('rb') as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b''):
            digest.update(block)
    return digest.hexdigest()


def stage(source, site):
    feed = source / 'stable.json'
    version, digest = verify(feed)
    archive = source / 'panelix.tar.gz'
    if checksum(archive) != digest:
        raise ValueError('The signed hash differs from the package')
    target = site / version
    current = site / 'stable.json'
    if current.exists():
        previous, signed = verify(current)
        if tuple(map(int, previous.split('.'))) > tuple(map(int, version.split('.'))):
            raise ValueError('Refusing to roll the feed back')
        if previous == version and signed != digest:
            raise ValueError('The published version has a different signature digest')
    if target.exists() and checksum(target / archive.name) != digest:
        raise ValueError('This version already has a different package. Choose a new version.')
    with tempfile.TemporaryDirectory(dir=site) as directory:
        work = Path(directory)
        bundle = work / version
        bundle.mkdir()
        shutil.copyfile(archive, bundle / archive.name)
        if checksum(bundle / archive.name) != digest:
            raise ValueError('Package changed during staging')
        with tarfile.open(bundle / archive.name) as package:
            env = package.extractfile('panelix/www/.env').read().decode().splitlines()
            if f'APP_VERSION={version}' not in env:
                raise ValueError('The package version differs from the signed release')
        (bundle / 'panelix.tar.gz.sha256').write_text(f'{digest}  panelix.tar.gz\n', encoding='ascii', newline='\n')
        shutil.copyfile(feed, work / feed.name)
        if verify(work / feed.name) != (version, digest):
            raise ValueError('Signature changed during staging')
        if not target.exists():
            bundle.rename(target)
        elif not (target / 'panelix.tar.gz.sha256').exists():
            (bundle / 'panelix.tar.gz.sha256').rename(target / 'panelix.tar.gz.sha256')
        (work / feed.name).replace(current)
    print(f'Prepared {version} in {site}')


if __name__ == '__main__':
    if len(sys.argv) != 2 or not Path(sys.argv[1]).is_dir():
        raise SystemExit('Usage: python scripts/release/stage.py path/to/public/releases')
    try:
        stage(Path(__file__).resolve().parents[2] / 'www/var/release', Path(sys.argv[1]).resolve())
    except (OSError, ValueError, subprocess.SubprocessError, tarfile.TarError, KeyError) as error:
        raise SystemExit(f'Cannot stage release: {error}') from error
