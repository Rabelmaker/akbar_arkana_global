"""Package verified local build only. Run from the repository root."""
from pathlib import Path
import hashlib
import tarfile

root=Path.cwd()
assert (root/'public/build/manifest.json').is_file(), 'Run npm run build first'
out=root/'.cache/rejify-release.tar.gz'
out.parent.mkdir(exist_ok=True)
paths=['app','bootstrap','config','database','public','resources','routes','artisan','composer.json','composer.lock','deploy/staging','.dockerignore']
with tarfile.open(out,'w:gz') as archive:
    for name in paths:
        path=root/name
        for item in ([path] if path.is_file() else path.rglob('*')):
            if not item.is_file() or item.is_symlink():
                continue
            relative=item.relative_to(root).as_posix()
            if item.name == '.env' or item.suffix in {'.sqlite','.sqlite3','.db','.sql'} or relative=='public/hot' or relative.startswith('public/storage/') or relative.startswith('bootstrap/cache/'):
                continue
            archive.add(item,arcname=relative,recursive=False)
print('Release bytes:',out.stat().st_size)
print('SHA256:',hashlib.sha256(out.read_bytes()).hexdigest())
