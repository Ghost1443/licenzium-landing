"""Проставляет версии стилям и скрипту (?v=хеш), чтобы браузеры не показывали старый сайт из кэша.

Запускать из папки проекта перед каждой выкладкой:  python deploy/bust.py
"""
import hashlib
import re
from pathlib import Path

root = Path(__file__).resolve().parent.parent
assets = ["assets/css/style.css", "assets/js/main.js"]
versions = {a: hashlib.md5((root / a).read_bytes()).hexdigest()[:8] for a in assets}

for page in ("index.html", "thank.html"):
    path = root / page
    html = path.read_text(encoding="utf-8")
    for asset, ver in versions.items():
        html = re.sub(re.escape(asset) + r'(\?v=[0-9a-f]+)?(?=")', f"{asset}?v={ver}", html)
    path.write_text(html, encoding="utf-8", newline="\n")

print("versions:", versions)
