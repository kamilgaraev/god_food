#!/usr/bin/env python3
"""Server-only: durable 64 MiB uploads, with backups; preserves runtime config."""
from pathlib import Path
import hashlib
import shutil
import subprocess

backup = Path('/opt/theobroma-backups/product-videos-20261215/uploads')
backup.mkdir(parents=True, exist_ok=True)
block = '\n# Product gallery video uploads; keep form overhead above the per-file limit.\n<IfModule php_module>\nphp_value upload_max_filesize 64M\nphp_value post_max_size 80M\n</IfModule>\n'
for env, root in [('dev', '/opt/god-food'), ('prod', '/opt/god-food-prod')]:
    p = Path(root) / 'docker/wordpress/.htaccess'
    data = p.read_bytes()
    if block.encode() in data:
        continue
    assert hashlib.sha256(data).hexdigest() == 'b03184f62ce0910039cebe94c8276d8c67cf9c980831a63e18336e7f2f7f919d'
    shutil.copy2(p, backup / (env + '-htaccess'))
    # This file itself is bind-mounted: preserve its inode.
    with p.open('ab') as stream:
        stream.write(block.encode())

# The production proxy already allows 128m. Development must allow form overhead.
paths = [Path('/etc/nginx/sites-enabled/god-food').resolve(), Path('/opt/god-food/docker/nginx/theobroma-dev.conf')]
changed = []
for p in paths:
    text = p.read_text()
    if 'client_max_body_size 80m;' in text:
        continue
    assert text.count('client_max_body_size 64m;') == 1, str(p)
    copy = backup / ('nginx-' + p.name)
    shutil.copy2(p, copy)
    p.write_text(text.replace('client_max_body_size 64m;', 'client_max_body_size 80m;'))
    changed.append((p, copy))
try:
    subprocess.run(['nginx', '-t'], check=True)
except Exception:
    for p, copy in changed:
        shutil.copyfile(copy, p)
    raise
subprocess.run(['systemctl', 'reload', 'nginx'], check=True)
print('PHP uploads 64M / POST 80M; DEV proxy 80m, PROD proxy unchanged (128m)')
