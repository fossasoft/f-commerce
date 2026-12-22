#!/usr/bin/env python3
"""Write system/manifest.json into a staged release.

files:   every file of the release with its SHA-256
removed: files that earlier releases (git tags v*) had and this one does not,
         with the hashes they had, so the updater only deletes unchanged copies.

Usage: manifest.py STAGE_DIR VERSION
"""
import hashlib, json, os, subprocess, sys

stage, version = sys.argv[1], sys.argv[2]
root = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
with open(os.path.join(root, 'composer.json')) as handle:
    php_requirement = json.load(handle)['require']['php']
if not php_requirement.startswith('>='):
    raise ValueError('The PHP requirement must specify a minimum version with >=')
min_php = php_requirement[2:].strip()


def sha(data):
    return hashlib.sha256(data).hexdigest()


files = {}
for base, dirs, names in os.walk(stage):
    for name in names:
        path = os.path.join(base, name)
        rel = os.path.relpath(path, stage).replace(os.sep, '/')
        if rel == 'system/manifest.json':
            continue
        with open(path, 'rb') as handle:
            files[rel] = sha(handle.read())

removed = {}
tags = subprocess.run(['git', '-C', root, 'tag', '--list', 'v*'], capture_output=True, text=True).stdout.split()
for tag in tags:
    listing = subprocess.run(['git', '-C', root, 'ls-tree', '-r', tag, '--', 'upload/'], capture_output=True, text=True).stdout
    for line in listing.splitlines():
        meta, path = line.split('\t', 1)
        rel = path[len('upload/'):]
        if rel in files or meta.split()[1] != 'blob':
            continue
        blob = subprocess.run(['git', '-C', root, 'cat-file', 'blob', meta.split()[2]], capture_output=True).stdout
        hashes = removed.setdefault(rel, [])
        if sha(blob) not in hashes:
            hashes.append(sha(blob))

with open(os.path.join(stage, 'system', 'manifest.json'), 'w') as handle:
    json.dump({'version': version, 'min_php': min_php, 'files': files, 'removed': removed}, handle, separators=(',', ':'), sort_keys=True)

print(f'manifest: {len(files)} files, {len(removed)} removed since earlier releases')
