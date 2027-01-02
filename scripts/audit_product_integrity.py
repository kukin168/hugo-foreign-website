#!/usr/bin/env python3
"""Audit selected KUKIN ACF product fields against generated bilingual HTML.

Only explicitly configured ACF keys are inspected. Empty source fields are
reported as SOURCE_EMPTY warnings and are never treated as missing Hugo data.
The audit is informational: individual product/field mismatches never fail a
build or prevent other products from being checked.
"""
from __future__ import annotations

import argparse
import html
import json
import re
from collections import Counter
from html.parser import HTMLParser
from pathlib import Path


ACF_FIELDS = {
    "product_name_es": ("es", "h1"),
    "short_description_en": ("en", "product-lead"),
    "short_description_es": ("es", "product-lead"),
    "long_description_en": ("en", "product-long-description"),
    "long_description_es": ("es", "product-long-description"),
    "product_description_es": ("es", "product-specifications"),
    "image_alt_en": ("en", "image-alt"),
    "image_alt_es": ("es", "image-alt"),
    "meta_title_en": ("en", "meta-title"),
    "meta_title_es": ("es", "meta-title"),
    "meta_description_en": ("en", "meta-description"),
    "meta_description_es": ("es", "meta-description"),
}


def norm(value: str) -> str:
    value = html.unescape(value or "")
    value = re.sub(r"<[^>]+>", " ", value)
    return re.sub(r"\s+", " ", value).strip().casefold()


class ProductHTML(HTMLParser):
    def __init__(self):
        super().__init__(convert_charrefs=True)
        self.title = []
        self.meta_description = ""
        self.h1 = []
        self.sections = {"product-lead": [], "product-long-description": [], "product-specifications": []}
        self.images = []
        self._title = False
        self._h1 = False
        self._capture = []
        self._tag_stack = []
        self._gallery_depth = None

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)
        classes = set((attrs.get("class") or "").split())
        if tag == "title":
            self._title = True
        if tag == "meta" and attrs.get("name", "").casefold() == "description":
            self.meta_description = attrs.get("content", "")
        if tag == "h1":
            self._h1 = True
        if tag == "div" and "single-gallery" in classes and self._gallery_depth is None:
            self._gallery_depth = len(self._tag_stack) + 1
        if tag == "img" and self._gallery_depth is not None:
            self.images.append({"src": attrs.get("src", ""), "alt": attrs.get("alt", "")})
        for cls in self.sections:
            if cls in classes:
                self._capture.append(cls)
        self._tag_stack.append(tag)

    def handle_startendtag(self, tag, attrs):
        self.handle_starttag(tag, attrs)
        self.handle_endtag(tag)

    def handle_endtag(self, tag):
        if tag == "title":
            self._title = False
        if tag == "h1":
            self._h1 = False
        if tag in ("p", "div", "section") and self._capture:
            self._capture.pop()
        # Close the matching element and any malformed/unclosed descendants.
        for i in range(len(self._tag_stack) - 1, -1, -1):
            if self._tag_stack[i] == tag:
                del self._tag_stack[i:]
                break
        if self._gallery_depth is not None and len(self._tag_stack) < self._gallery_depth:
            self._gallery_depth = None

    def handle_data(self, data):
        if self._title:
            self.title.append(data)
        if self._h1:
            self.h1.append(data)
        for cls in self._capture:
            self.sections[cls].append(data)

def plain(value):
    if isinstance(value, (dict, list)):
        return ""
    return norm(str(value or ""))


def find_page(public: Path, language: str, slug: str) -> Path | None:
    # Product pages have a stable Hugo permalink: /products/<slug>/ (and /es/products/<slug>/).
    root = public / "es" if language == "es" else public
    exact = root / "products" / slug / "index.html"
    if exact.is_file():
        return exact
    # Compatibility fallback for a non-default product permalink layout.
    candidates = [
        path for path in root.rglob("index.html")
        if path.parent.name.casefold() == slug.casefold()
        and (language != "en" or "es" not in {part.casefold() for part in path.parts})
    ]
    return candidates[0] if len(candidates) == 1 else None


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--products", default="data/kukin/products.json")
    parser.add_argument("--public", default="public")
    parser.add_argument("--report", default="product-integrity-report.json")
    args = parser.parse_args()

    products = json.loads(Path(args.products).read_text(encoding="utf-8"))
    public = Path(args.public)
    findings = []
    counts = Counter()

    def add(status, product, language, field, detail):
        findings.append({
            "status": status, "product_id": product.get("id"),
            "slug": product.get("slug", ""), "language": language,
            "field": field, "detail": detail,
        })
        counts[status] += 1
        print(f"{status}: product={product.get('id')} slug={product.get('slug')} lang={language} field={field}: {detail}")

    for product in products:
        if product.get("status") != "publish" or not product.get("slug"):
            continue
        acf = product.get("acf") if isinstance(product.get("acf"), dict) else {}
        title_en = plain((product.get("title") or {}).get("rendered", ""))
        title_es = plain(acf.get("product_name_es")) or title_en

        page_cache = {}
        for key, (lang, target) in ACF_FIELDS.items():
            source = plain(acf.get(key))
            if not source:
                add("WARNING", product, lang, key, "SOURCE_EMPTY; intentionally not treated as Hugo data loss")
                continue
            if lang not in page_cache:
                path = find_page(public, lang, product["slug"])
                if path is None:
                    add("WARNING", product, lang, "product_page", "Generated product HTML page not uniquely located")
                    page_cache[lang] = None
                else:
                    parsed = ProductHTML()
                    try:
                        parsed.feed(path.read_text(encoding="utf-8", errors="replace"))
                        page_cache[lang] = parsed
                    except Exception as exc:
                        add("WARNING", product, lang, "product_page", f"Could not parse {path}: {exc}")
                        page_cache[lang] = None
            parsed = page_cache[lang]
            if parsed is None:
                continue

            if target == "h1":
                actual = norm(" ".join(parsed.h1))
            elif target == "product-lead":
                actual = norm(" ".join(parsed.sections["product-lead"]))
            elif target == "product-long-description":
                actual = norm(" ".join(parsed.sections["product-long-description"]))
            elif target == "product-specifications":
                actual = norm(" ".join(parsed.sections["product-specifications"]))
            elif target == "image-alt":
                actual_values = [norm(img["alt"]) for img in parsed.images if img.get("src")]
                if not actual_values:
                    add("WARNING", product, lang, key, "No rendered product image tags found")
                    continue
                actual = actual_values[0]
            elif target == "meta-title":
                actual = norm("".join(parsed.title))
            else:
                actual = norm(parsed.meta_description)

            # Hugo can add a site-name suffix to title; compare by containment.
            matches = source == actual or (target in ("meta-title", "product-specifications") and source in actual)
            if not matches:
                add("WARNING", product, lang, key, "ACF source is populated but rendered HTML is missing or differs")

        # Product-level ALT is intentionally shared across every rendered image.
        for lang, key in (("en", "image_alt_en"), ("es", "image_alt_es")):
            expected = plain(acf.get(key)) or (title_en if lang == "en" else title_es)
            path = find_page(public, lang, product["slug"])
            if path:
                parsed = ProductHTML()
                parsed.feed(path.read_text(encoding="utf-8", errors="replace"))
                alts = [norm(img["alt"]) for img in parsed.images if img.get("src")]
                if alts and any(alt != expected for alt in alts):
                    add("WARNING", product, lang, key, "Product images do not all use the expected shared product ALT")

    report = {
        "scope": "all published products in the local WordPress snapshot",
        "acf_fields_only": sorted(ACF_FIELDS),
        "product_count": len([p for p in products if p.get("status") == "publish"]),
        "counts": dict(counts),
        "findings": findings,
    }
    Path(args.report).write_text(json.dumps(report, ensure_ascii=False, indent=2), encoding="utf-8")
    print(f"ACF product integrity audit complete: {dict(counts)}; report={args.report}")
    # Deliberately informational: field-level findings never fail the build.
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
