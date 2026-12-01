#!/usr/bin/env python3
"""Render the internal-only dev upstream after container recreation.

Usage: render-dev-nginx.py TEMPLATE OUTPUT
Does not attach networks or publish development ports.
"""
import ipaddress
import json
from pathlib import Path
import subprocess
import sys

container = json.loads(subprocess.check_output(['docker', 'inspect', 'god-food-wordpress-1']))[0]
networks = container['NetworkSettings']['Networks']
assert len(networks) == 1, 'Expected one isolated development network'
ip = str(ipaddress.ip_address(next(iter(networks.values()))['IPAddress']))
template = Path(sys.argv[1]).read_text()
assert template.count('__DEV_WORDPRESS_UPSTREAM__') == 1
Path(sys.argv[2]).write_text(template.replace('__DEV_WORDPRESS_UPSTREAM__', ip + ':80'))
print('Development Nginx upstream rendered; network isolation unchanged')
