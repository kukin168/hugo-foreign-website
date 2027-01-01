#!/usr/bin/env python3
"""Incremental WordPress product/category/media snapshot builder for KUKIN.

State is kept outside the public directory and committed by the workflow only
after Hugo and output validation succeed. The script never deletes a valid
snapshot when a request fails.
"""
from __future__ import annotations

import argparse
import json
import os
import hashlib
import sys
import time
from datetime import datetime, timezone
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from urllib.request import Request, urlopen

API_BASE = os.environ.get("KUKIN_WP_API_BASE", "https://www.happymannequin.com/cms/")
STATE_VERSION = 1
MAX_RETRIES = 3


def utc_now() -> str:
    return datetime.now(timezone.utc).isoformat()


def load_json(path: Path, default):
    try:
        return json.loads(path.read_text(encoding="utf-8"))
    except FileNotFoundError:
        return default


def atomic_json(path: Path, value):
    path.parent.mkdir(parents=True, exist_ok=True)
    tmp = path.with_suffix(path.suffix + ".tmp")
    tmp.write_text(json.dumps(value, ensure_ascii=False, separators=(",", ":")), encoding="utf-8")
    os.replace(tmp, path)


def api(route: str, params: dict | None = None):
    query = {"rest_route": route}
    if params:
        query.update(params)
    url = API_BASE.rstrip("/") + "/?" + urlencode(query)
    last = None
    for attempt in range(1, MAX_RETRIES + 1):
        try:
            req = Request(url, headers={"Accept": "application/json", "User-Agent": "KUKIN-Incremental-Sync/1.0"})
            with urlopen(req, timeout=60) as response:
                if response.status != 200:
                    raise RuntimeError(f"HTTP {response.status}: {url}")
                raw = response.read()
                return json.loads(raw.decode("utf-8"))
        except (HTTPError, URLError, TimeoutError, OSError, ValueError, RuntimeError) as exc:
            last = exc
            print(f"WARNING API attempt {attempt}/{MAX_RETRIES} failed: {exc}", file=sys.stderr)
            if attempt < MAX_RETRIES:
                time.sleep(attempt * 3)
    raise RuntimeError(f"WordPress API request failed after {MAX_RETRIES} attempts: {url}: {last}")


def fetch_collection(route: str, params: dict | None = None):
    first = dict(params or {})
    first.update({"per_page": 100, "page": 1})
    url_params = first
    # Fetch first page and use WP pagination headers only when available through
    # a separate lightweight request is not reliable. For full snapshots, page
    # until a short page; IDs are de-duplicated to tolerate concurrent changes.
    items = []
    page = 1
    while True:
        url_params["page"] = page
        batch = api(route, url_params)
        if not isinstance(batch, list):
            raise RuntimeError(f"Expected array from {route}, got {type(batch).__name__}")
        items.extend(batch)
        if len(batch) < 100:
            break
        page += 1
        if page > 10000:
            raise RuntimeError(f"Pagination safety limit exceeded for {route}")
    dedup = {}
    for item in items:
        if isinstance(item, dict) and item.get("id"):
            dedup[int(item["id"])] = item
    return list(dedup.values())


def fetch_products_by_ids(ids):
    ids = sorted({int(x) for x in ids if int(x) > 0})
    if not ids:
        return []
    # WordPress REST collection supports include; chunk to avoid long URLs.
    result = []
    for start in range(0, len(ids), 50):
        result.extend(fetch_collection("/wp/v2/product", {"include": ",".join(map(str, ids[start:start+50]))}))
    return result


def fetch_media_for_product(product, previous_items=None):
    product_id = int(product["id"])
    featured_id = int(product.get("featured_media") or 0)
    gallery_query_complete = True
    try:
        items = fetch_collection("/wp/v2/media", {"parent": product_id})
    except Exception as exc:
        # A transient parent-filter timeout must not block retrieval of a
        # featured attachment that is available through collection include.
        print(f"WARNING: Gallery query failed for product {product_id}; preserving the previous gallery and trying featured-media include fallback: {exc}", file=sys.stderr)
        gallery_query_complete = False
        items = list(previous_items or [])
    if featured_id and not any(int(x.get("id", 0)) == featured_id for x in items):
        # Collection include works on this host even when /media/{id} is slow.
        included = api("/wp/v2/media", {"include": str(featured_id), "per_page": 1})
        if not isinstance(included, list):
            raise RuntimeError(f"Media include response for attachment {featured_id} is not an array")
        items.extend(included)
    # Preserve order, put featured first; include attachments even when their
    # WordPress post_parent differs from the product referencing them.
    by_id = {int(x["id"]): x for x in items if isinstance(x, dict) and x.get("id") and x.get("source_url")}
    ordered = []
    if featured_id in by_id:
        ordered.append(by_id.pop(featured_id))
    ordered.extend(sorted(by_id.values(), key=lambda x: (x.get("menu_order", 0), x.get("id", 0))))
    if featured_id and not ordered:
        raise RuntimeError(f"Featured attachment {featured_id} missing for product {product_id}")
    if not ordered:
        raise RuntimeError(f"Product {product_id} has no usable images")
    return ordered, gallery_query_complete


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--state-dir", default=".private/kukin-sync")
    parser.add_argument("--data-dir", default="data/kukin")
    parser.add_argument("--full", action="store_true", help="Reconcile all products and media; unchanged media is still cached downstream")
    parser.add_argument("--reconcile-products", action="store_true", help="Reconcile all product records without refreshing unchanged galleries")
    args = parser.parse_args()

    state_dir, data_dir = Path(args.state_dir), Path(args.data_dir)
    state_dir.mkdir(parents=True, exist_ok=True)
    products_path = state_dir / "products.json"
    categories_path = state_dir / "categories.json"
    media_path = state_dir / "media.json"
    meta_path = state_dir / "state.json"

    products_list = load_json(products_path, [])
    categories = load_json(categories_path, [])
    media = load_json(media_path, {})
    meta = load_json(meta_path, {"version": STATE_VERSION, "initialized": False})
    if not isinstance(products_list, list) or not isinstance(categories, list) or not isinstance(media, dict):
        raise RuntimeError("Persisted sync state is malformed; refusing to overwrite it")

    products = {int(p["id"]): p for p in products_list if isinstance(p, dict) and p.get("id")}
    old_products = dict(products)
    media_incomplete = {int(x) for x in meta.get("media_incomplete_products", [])}
    processed_before = set(meta.get("processed_event_ids", []))
    event_payloads = []
    pending_dir = state_dir / "pending"
    if pending_dir.is_dir():
        for pending_file in sorted(pending_dir.glob("*.json")):
            pending_event = load_json(pending_file, {})
            if isinstance(pending_event, dict):
                event_payloads.append(pending_event.get("client_payload", {}))
    if os.environ.get("GITHUB_EVENT_PATH"):
        current_event = load_json(Path(os.environ["GITHUB_EVENT_PATH"]), {})
        if isinstance(current_event, dict):
            event_payloads.append(current_event.get("client_payload", {}))

    reasons, product_ids, attachment_ids, category_ids = set(), set(), set(), set()
    statuses = {}
    event_ids = []
    for payload in event_payloads:
        if not isinstance(payload, dict):
            continue
        if payload.get("event_id") and payload.get("event_id") in processed_before:
            continue
        reasons.update(payload.get("reasons", []))
        product_ids.update(int(x) for x in payload.get("product_ids", []) if str(x).isdigit() and int(x) > 0)
        attachment_ids.update(int(x) for x in payload.get("attachment_ids", []) if str(x).isdigit() and int(x) > 0)
        category_ids.update(int(x) for x in payload.get("category_ids", []) if str(x).isdigit() and int(x) > 0)
        if isinstance(payload.get("product_statuses"), dict):
            statuses.update(payload["product_statuses"])
        if payload.get("event_id"):
            event_ids.append(payload["event_id"])

    bootstrap = not bool(meta.get("initialized"))
    full = args.full or bootstrap or "product_category_changed" in reasons or "product_category_deleted" in reasons
    reconcile_products = args.reconcile_products or full
    cutoff = utc_now()
    print(f"Sync cutoff UTC: {cutoff}")
    print(f"Bootstrap={bootstrap}; full={full}; event reasons={sorted(reasons)}; pending event count={len(event_payloads)}")
    print(f"Event product IDs={sorted(product_ids)} attachment IDs={sorted(attachment_ids)} category IDs={sorted(category_ids)}")

    if reconcile_products:
        fresh_products = fetch_collection("/wp/v2/product")
        products = {int(p["id"]): p for p in fresh_products if p.get("id") and p.get("status") == "publish"}
        categories = fetch_collection("/wp/v2/product_cat")
        # A full reconciliation refreshes media only at bootstrap or explicit
        # full mode; regular category changes do not cause media downloads.
        if bootstrap or args.full:
            media = {}
            product_ids.update(products.keys())
    elif product_ids:
        requested_product_ids = sorted(product_ids)
        print(f"WordPress product records requested: {len(requested_product_ids)}; IDs={requested_product_ids}")
        changed = fetch_products_by_ids(product_ids)
        fetched_product_ids = sorted(int(p["id"]) for p in changed if isinstance(p, dict) and p.get("id"))
        print(f"WordPress product records returned: {len(fetched_product_ids)}; IDs={fetched_product_ids}")
        found = set()
        for p in changed:
            pid = int(p["id"])
            found.add(pid)
            if p.get("status") == "publish":
                products[pid] = p
            else:
                products.pop(pid, None)
                media.pop(str(pid), None)
        # Explicit deleted/trash statuses must remove stale products even when
        # WordPress no longer returns them in the collection endpoint.
        for pid in product_ids - found:
            products.pop(pid, None)
            media.pop(str(pid), None)
        for pid, status in statuses.items():
            if status in ("trash", "deleted", "draft", "private", "pending"):
                products.pop(int(pid), None)
                media.pop(str(pid), None)

    # Refresh galleries only for new products or products named by image events.
    media_refresh_ids = set()
    if bootstrap or args.full:
        media_refresh_ids.update(products.keys())
    if reconcile_products:
        media_refresh_ids.update(media_incomplete)
    media_reasons = {
        "product_published_or_created", "product_restored",
        "product_image_or_gallery_changed", "product_image_or_gallery_trashed",
        "product_image_or_gallery_deleted", "product_image_or_gallery_restored",
    }
    if reasons & media_reasons:
        media_refresh_ids.update(product_ids)
    # Attachment IDs are diagnostic/event context; product_ids from the
    # webhook are the authoritative reverse associations.
    # Detect image relationship changes during product saves and weekly
    # reconciliation, without refreshing galleries for ordinary SEO/text edits.
    def media_signature(product):
        if not isinstance(product, dict):
            return None
        meta = product.get("meta_data") or []
        gallery_meta = []
        if isinstance(meta, list):
            gallery_meta = sorted(
                (str(item.get("key")), str(item.get("value")))
                for item in meta
                if isinstance(item, dict) and item.get("key") in ("_product_image_gallery", "_thumbnail_id")
            )
        return json.dumps({
            "featured_media": product.get("featured_media"),
            "images": product.get("images"),
            "gallery_meta": gallery_meta,
        }, sort_keys=True, ensure_ascii=False)

    compare_ids = set(product_ids)
    if reconcile_products:
        compare_ids.update(products.keys())
    for pid in compare_ids:
        if pid in products and media_signature(old_products.get(pid)) != media_signature(products.get(pid)):
            media_refresh_ids.add(pid)

    # A newly published product or a previously incomplete cache entry must
    # receive its gallery even when the webhook reason is only a status change.
    media_refresh_ids.update(pid for pid in product_ids if pid in products and str(pid) not in media)

    print(f"Product galleries scheduled for refresh: {len(media_refresh_ids)}; IDs={sorted(media_refresh_ids)}")
    for pid in sorted(media_refresh_ids):
        product = products.get(pid)
        if not product:
            media.pop(str(pid), None)
            continue
        previous_items = media.get(str(pid), [])
        refreshed_items, gallery_complete = fetch_media_for_product(product, previous_items)
        # If WordPress updates an image in place (same URL, new attachment
        # modification time), invalidate its cached WebP so conversion refreshes it.
        previous_by_id = {int(x.get("id", 0)): x for x in previous_items if isinstance(x, dict)}
        for item in refreshed_items:
            old_item = previous_by_id.get(int(item.get("id", 0)))
            if old_item and old_item.get("source_url") == item.get("source_url") and old_item.get("modified_gmt") != item.get("modified_gmt"):
                cache_name = hashlib.sha256(item["source_url"].encode("utf-8")).hexdigest()[:20] + ".webp"
                (state_dir / "webp" / cache_name).unlink(missing_ok=True)
        media[str(pid)] = refreshed_items
        if gallery_complete:
            media_incomplete.discard(pid)
        else:
            media_incomplete.add(pid)

    # Remove cached galleries for products no longer published.
    for cached_product_id in list(media):
        if int(cached_product_id) not in products:
            media.pop(cached_product_id, None)
            media_incomplete.discard(int(cached_product_id))

    # Validate every published product has an image record before writing.
    missing = [pid for pid in products if str(pid) not in media]
    if missing:
        raise RuntimeError(f"Products without cached gallery data: {missing[:20]} (total {len(missing)})")

    ordered_products = sorted(products.values(), key=lambda p: (p.get("date", ""), int(p.get("id", 0))))
    # Snapshot files are atomically replaced only after all remote reads succeed.
    atomic_json(products_path, ordered_products)
    atomic_json(categories_path, categories)
    atomic_json(media_path, media)
    atomic_json(meta_path, {
        "version": STATE_VERSION,
        "initialized": True,
        "last_successful_sync_cutoff_utc": cutoff,
        "last_event_ids": event_ids,
        "processed_event_ids": sorted(processed_before | set(event_ids)),
        "last_reasons": sorted(reasons),
        "product_count": len(ordered_products),
        "category_count": len(categories),
        "media_product_count": len(media),
        "media_incomplete_products": sorted(media_incomplete),
    })

    data_dir.mkdir(parents=True, exist_ok=True)
    atomic_json(data_dir / "products.json", ordered_products)
    atomic_json(data_dir / "categories.json", categories)
    atomic_json(data_dir / "media.json", media)
    print(f"Prepared snapshot: {len(ordered_products)} products, {len(categories)} categories, {len(media)} product galleries")
    print("Sync snapshot prepared. Workflow must persist state only after Hugo validation.")
    return 0


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except Exception as exc:
        print(f"ERROR: {exc}", file=sys.stderr)
        raise SystemExit(1)
