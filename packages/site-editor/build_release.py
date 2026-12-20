#!/usr/bin/env python3
"""Build the customer download: dist/effiqx-site-editor-<version>.zip

    python3 packages/site-editor/build_release.py [--out FOLDER]

The zip holds the editor folder, apply_edits.py and the guides. It never includes a licence key,
private data, or the licence maker (which is for Effiqx only).
"""
import argparse
import re
import zipfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
SKIP = {'licence.key', 'data-path.php'}


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--out', default=str(HERE / 'dist'))
    a = ap.parse_args()
    version = re.search(r"const VERSION = '([^']+)'", (HERE / 'editor/lib/App.php').read_text()).group(1)
    name = 'effiqx-site-editor-' + version
    out = Path(a.out)
    out.mkdir(parents=True, exist_ok=True)
    target = out / (name + '.zip')
    with zipfile.ZipFile(target, 'w', zipfile.ZIP_DEFLATED) as z:
        for f in sorted((HERE / 'editor').rglob('*')):
            rel = f.relative_to(HERE)
            if f.is_dir() or f.name in SKIP or 'data' in rel.parts[1:2]:
                continue
            z.write(f, name + '/' + rel.as_posix())
        for extra in ('README.md', 'INSTALL.md', 'CHANGELOG.md', 'tools/apply_edits.py'):
            z.write(HERE / extra, name + '/' + extra)
    print('Built', target, '(%d files)' % len(zipfile.ZipFile(target).namelist()))


if __name__ == '__main__':
    main()
