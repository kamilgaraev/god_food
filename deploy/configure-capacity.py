#!/usr/bin/env python3
"""Patch private runtime Compose config without printing credentials.

Usage: configure-capacity.py prod|dev /opt/god-food[-prod]/compose.runtime.json
The caller must back up this file and recreate only WordPress afterwards.
"""
import json
from pathlib import Path
import sys

environment, filename = sys.argv[1:]
assert environment in ('prod', 'dev')
path = Path(filename)
config = json.loads(path.read_text())
wordpress = config['services']['wordpress']
wordpress['mem_limit'] = '1024m' if environment == 'prod' else '512m'
wordpress['memswap_limit'] = wordpress['mem_limit']
source = str(path.parent / 'docker' / 'apache' / f'prefork-{environment}.conf')
target = '/etc/apache2/mods-enabled/mpm_prefork.conf'
volumes = wordpress.setdefault('volumes', [])
volumes[:] = [v for v in volumes if (v.get('target') if isinstance(v, dict) else v.split(':')[1]) != target]
volumes.append({'type': 'bind', 'source': source, 'target': target, 'read_only': True})
# Mail testing must not grow without a limit on the shared production host.
config['services']['mailpit']['mem_limit'] = '128m'
path.write_text(json.dumps(config, indent=2) + '\n')
print(environment + ': runtime capacity configured (credentials preserved)')
