#!/usr/bin/env python3
"""Synchronize published KUKIN Insights from the read-only WordPress export."""
from __future__ import annotations

import json
import html
import os
import re
import sys
import time
from datetime import datetime, timezone
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from urllib.request import Request, urlopen

API_BASE = os.environ.get("KUKIN_WP_API_BASE", "https://www.happymannequin.com/cms/").rstrip("/") + "/"
CONTENT_DIR = Path(os.environ.get("KUKIN_INSIGHTS_CONTENT_DIR", "content/insights"))
MAX_RETRIES = 3


def fetch():
    url = API_BASE + "?" + urlencode({"rest_route": "/kukin-ai/v1/insights"})
    error = None
    for attempt in range(1, MAX_RETRIES + 1):
        try:
            request = Request(url, headers={"Accept": "application/json", "User-Agent": "KUKIN-Insights-Sync/1.0"})
            with urlopen(request, timeout=45) as response:
                if response.status != 200:
                    raise RuntimeError(f"WordPress Insights export returned HTTP {response.status}")
                payload = json.loads(response.read().decode("utf-8"))
                if not isinstance(payload, dict) or not isinstance(payload.get("items"), list):
                    raise RuntimeError("WordPress Insights export has an invalid response structure")
                return payload["items"]
        except HTTPError as exc:
            if exc.code == 404:
                print('WARNING: The WordPress Insights export endpoint is not installed yet; preserving existing generated content.')
                return None
            error = exc
            print(f'WARNING: Insights API attempt {attempt}/{MAX_RETRIES} failed: {exc}', file=sys.stderr)
            if attempt < MAX_RETRIES:
                time.sleep(attempt * 3)
        except (URLError, TimeoutError, OSError, ValueError, RuntimeError) as exc:
            error = exc
            print(f"WARNING: Insights API attempt {attempt}/{MAX_RETRIES} failed: {exc}", file=sys.stderr)
            if attempt < MAX_RETRIES:
                time.sleep(attempt * 3)
    raise RuntimeError(f"Could not retrieve published Insights after {MAX_RETRIES} attempts: {error}")


def toml_string(value) -> str:
    return json.dumps(str(value or ""), ensure_ascii=False)


def parse_date(value, fallback):
    if not value:
        return fallback
    try:
        parsed = datetime.fromisoformat(str(value).replace("Z", "+00:00"))
        if parsed.tzinfo is None:
            parsed = parsed.replace(tzinfo=timezone.utc)
        return parsed.astimezone(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    except ValueError:
        return fallback


def slugify(value):
    value = re.sub(r"[^a-zA-Z0-9-]+", "-", str(value or "").strip().lower())
    return re.sub(r"-+", "-", value).strip("-") or "article"


def build_file(item):
    article_id = int(item.get("id") or 0)
    language = item.get("language")
    if article_id <= 0 or language not in ("en", "es"):
        raise RuntimeError(f"Invalid published Insight identity: {item!r}")
    title = str(item.get("title") or "").strip()
    slug = slugify(item.get("slug") or title)
    body = str(item.get("content") or "").strip()
    if not title or not body:
        raise RuntimeError(f"Published Insight {article_id} is missing its title or content")

    seo_title = str(item.get("seo_title") or title)
    seo_description = str(item.get("seo_description") or "")
    keywords = str(item.get("seo_keywords") or "")
    image_alt = str(item.get("image_alt") or title)
    images = item.get("images") if isinstance(item.get("images"), list) else []
    usable_images = []
    for image in images:
        if not isinstance(image, dict):
            continue
        url = str(image.get("url") or "").strip()
        if url.startswith(("https://", "http://")):
            usable_images.append(url)

    now = datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    published = parse_date(item.get("published_gmt"), now)
    modified = parse_date(item.get("modified_gmt"), published)
    front = [
        "+++",
        f"title = {toml_string(title)}",
        f"slug = {toml_string(slug)}",
        f"date = {toml_string(published)}",
        f"lastmod = {toml_string(modified)}",
        f"meta_title = {toml_string(seo_title)}",
        f"meta_description = {toml_string(seo_description)}",
        f"description = {toml_string(seo_description)}",
        f"meta_title_es = {toml_string(seo_title if language == 'es' else '')}",
        f"meta_description_es = {toml_string(seo_description if language == 'es' else '')}",
        f"description_es = {toml_string(seo_description if language == 'es' else '')}",
        f"meta_keywords = {toml_string(keywords)}",
        f"keywords = {toml_string(keywords)}",
        f"featured_image = {toml_string(usable_images[0] if usable_images else '')}",
        f"image = {toml_string(usable_images[0] if usable_images else '')}",
        f"og_image = {toml_string(usable_images[0] if usable_images else '')}",
        f"image_alt = {toml_string(image_alt)}",
        "kukin_ai_generated = true",
        f"kukin_wp_article_id = {article_id}",
        "+++",
        "",
    ]
    if len(usable_images) > 1:
        gallery = ['<div class="insights-gallery">']
        for url in usable_images[1:]:
            gallery.append(f'<figure><img src="{html.escape(url, quote=True)}" alt="{html.escape(image_alt, quote=True)}" loading="lazy"></figure>')
        gallery.append("</div>")
        body += "\n\n" + "\n".join(gallery)
    return "\n".join(front) + body + "\n", language, article_id, slug


def main():
    items = fetch()
    if items is None:
        return 0
    CONTENT_DIR.mkdir(parents=True, exist_ok=True)
    expected = set()
    counts = {"en": 0, "es": 0}
    for item in items:
        content, language, article_id, slug = build_file(item)
        suffix = ".es.md" if language == "es" else ".md"
        path = CONTENT_DIR / f"kukin-ai-{article_id}{suffix}"
        tmp = path.with_suffix(path.suffix + ".tmp")
        tmp.write_text(content, encoding="utf-8")
        os.replace(tmp, path)
        expected.add(path.resolve())
        counts[language] += 1

    removed = 0
    for path in CONTENT_DIR.glob("kukin-ai-*.md"):
        if path.resolve() in expected:
            continue
        try:
            text = path.read_text(encoding="utf-8")
        except (OSError, UnicodeError):
            continue
        if "kukin_ai_generated = true" in text:
            path.unlink()
            removed += 1

    print(f"Published Insights synchronized: English={counts['en']}, Spanish={counts['es']}, removed={removed}")
    print("Only plugin-generated Insight files are created or removed; manually authored content is preserved.")


if __name__ == "__main__":
    try:
        main()
    except Exception as exc:
        print(f"ERROR: {exc}", file=sys.stderr)
        raise SystemExit(1)
