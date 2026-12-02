#!/usr/bin/env python3
"""Add the video plugin mount to an existing rendered Compose JSON, preserving other settings."""
import argparse,json,pathlib,shutil
p=argparse.ArgumentParser();p.add_argument('--config',required=True);p.add_argument('--project-root',required=True);p.add_argument('--backup',required=True);a=p.parse_args()
path=pathlib.Path(a.config);backup=pathlib.Path(a.backup)
if backup.exists():raise SystemExit('A new backup path is required')
data=json.loads(path.read_text());volumes=data['services']['wordpress'].setdefault('volumes',[])
target='/var/www/html/wp-content/plugins/theobroma-videos'
if any(isinstance(v,dict)and v.get('target')==target for v in volumes):raise SystemExit('Video mount already configured')
shutil.copy2(path,backup)
volumes.append({'type':'bind','source':str(pathlib.Path(a.project_root)/'wp-content/plugins/theobroma-videos'),'target':target,'bind':{}})
path.write_text(json.dumps(data,ensure_ascii=False,indent=2)+'\n')
print('Video plugin mount added; other services/settings preserved')
