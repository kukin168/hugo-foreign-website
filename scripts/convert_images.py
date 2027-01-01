import hashlib
import re
import sys
import time
from io import BytesIO
from pathlib import Path
from urllib.error import HTTPError, URLError
from urllib.parse import urlsplit
from urllib.request import Request, urlopen

from PIL import Image, UnidentifiedImageError


PUBLIC_DIR = Path("public")
OUTPUT_DIR = PUBLIC_DIR / "images" / "products"
CACHE_DIR = Path(".private/kukin-sync/webp")

ALLOWED_HOST = "www.happymannequin.com"
ALLOWED_PREFIX = "/cms/wp-content/uploads/"
ALLOWED_EXTENSIONS = {".jpg", ".jpeg", ".png"}

MAX_DOWNLOAD_BYTES = 25 * 1024 * 1024
MAX_RETRIES = 3
WEBP_QUALITY = 85

URL_PATTERN = re.compile(
    r"https://www\.happymannequin\.com/cms/wp-content/uploads/[^\s\"<>]+",
    re.IGNORECASE,
)


def is_allowed_url(url):
    parsed = urlsplit(url)
    return (
        parsed.scheme == "https"
        and parsed.hostname == ALLOWED_HOST
        and parsed.path.startswith(ALLOWED_PREFIX)
        and Path(parsed.path).suffix.lower() in ALLOWED_EXTENSIONS
    )


def download_image(url):
    request = Request(
        url,
        headers={
            "User-Agent": "KUKIN-WebP-Builder/1.0",
            "Accept": "image/*",
        },
    )

    with urlopen(request, timeout=30) as response:
        final_url = response.geturl()

        if not is_allowed_url(final_url):
            raise ValueError("Redirected to an unapproved image URL")

        data = response.read(MAX_DOWNLOAD_BYTES + 1)

        if len(data) > MAX_DOWNLOAD_BYTES:
            raise ValueError("Image exceeds the 25 MB download limit")

        if not data:
            raise ValueError("Downloaded image is empty")

        return data


def convert_image(url, output_dir):
    data = None
    last_error = None

    for attempt in range(1, MAX_RETRIES + 1):
        try:
            data = download_image(url)
            break
        except Exception as error:
            last_error = error
            if attempt < MAX_RETRIES:
                time.sleep(attempt * 2)

    if data is None:
        raise RuntimeError(f"Download failed: {last_error}")

    try:
        with Image.open(BytesIO(data)) as source:
            source.load()

            has_alpha = (
                source.mode in ("RGBA", "LA")
                or "transparency" in source.info
            )

            converted = source.convert("RGBA" if has_alpha else "RGB")

            output = BytesIO()
            converted.save(
                output,
                format="WEBP",
                quality=WEBP_QUALITY,
                method=6,
            )

            webp_data = output.getvalue()

        # Verify the generated WebP before accepting it.
        with Image.open(BytesIO(webp_data)) as check:
            if check.format != "WEBP":
                raise ValueError("Output is not a valid WebP image")
            check.verify()

    except (UnidentifiedImageError, OSError, ValueError) as error:
        raise RuntimeError(f"Image conversion failed: {error}") from error

    filename = hashlib.sha256(url.encode("utf-8")).hexdigest()[:20] + ".webp"
    output_dir.mkdir(parents=True, exist_ok=True)
    CACHE_DIR.mkdir(parents=True, exist_ok=True)

    output_path = output_dir / filename
    cache_path = CACHE_DIR / filename
    output_path.write_bytes(webp_data)
    cache_path.write_bytes(webp_data)

    return "/images/products/" + filename, len(data), len(webp_data)


def main():
    if not PUBLIC_DIR.is_dir():
        print("ERROR: public directory does not exist. Run Hugo first.")
        return 1

    html_files = list(PUBLIC_DIR.rglob("*.html"))

    if not html_files:
        print("ERROR: No generated HTML files found.")
        return 1

    # Collect unique WordPress image URLs from all generated HTML.
    urls = set()

    for html_file in html_files:
        content = html_file.read_text(encoding="utf-8")
        for match in URL_PATTERN.findall(content):
            url = match.rstrip("),.;]")
            if is_allowed_url(url):
                urls.add(url)

    print(f"HTML files scanned: {len(html_files)}")
    print(f"Unique eligible WordPress images: {len(urls)}")

    if not urls:
        print("No eligible WordPress JPG/JPEG/PNG images found.")
        return 0

    # The public output is rebuilt cleanly; copy only cache entries referenced
    # by the current HTML, so removed product images do not get republished.
    OUTPUT_DIR.mkdir(parents=True, exist_ok=True)
    CACHE_DIR.mkdir(parents=True, exist_ok=True)

    replacements = {}
    success_count = 0
    failure_count = 0
    cache_hit_count = 0
    downloaded_count = 0

    for url in sorted(urls):
        try:
            filename = hashlib.sha256(url.encode("utf-8")).hexdigest()[:20] + ".webp"
            cached_output = CACHE_DIR / filename
            public_output = OUTPUT_DIR / filename
            if cached_output.is_file() and cached_output.stat().st_size > 0:
                public_output.write_bytes(cached_output.read_bytes())
                replacements[url] = "/images/products/" + filename
                success_count += 1
                cache_hit_count += 1
                print(f"CACHE: {urlsplit(url).path.split('/')[-1]}")
                continue

            local_url, original_size, webp_size = convert_image(url, OUTPUT_DIR)
            replacements[url] = local_url
            success_count += 1
            downloaded_count += 1

            reduction = (1 - webp_size / original_size) * 100
            print(
                f"OK: {urlsplit(url).path.split('/')[-1]} "
                f"{original_size:,} -> {webp_size:,} bytes "
                f"({reduction:.1f}% smaller)"
            )

        except Exception as error:
            # Failed images keep their original WordPress URL.
            failure_count += 1
            print(f"WARNING: Keeping original image URL: {url}")
            print(f"         Reason: {error}")

    # Replace every occurrence in every generated HTML file.
    # This includes img src, gallery attributes, SEO metadata and JSON-LD.
    changed_files = 0

    for html_file in html_files:
        content = html_file.read_text(encoding="utf-8")
        original_content = content

        for original_url, local_url in replacements.items():
            content = content.replace(original_url, local_url)

        if content != original_content:
            html_file.write_text(content, encoding="utf-8")
            changed_files += 1

    print("")
    print("===== WEBP CONVERSION REPORT =====")
    print(f"HTML files scanned: {len(html_files)}")
    print(f"Unique images found: {len(urls)}")
    print(f"Successfully converted: {success_count}")
    print(f"Persistent WebP cache hits (no download): {cache_hit_count}")
    print(f"Images downloaded and converted this run: {downloaded_count}")
    print(f"Failed; original URLs retained: {failure_count}")
    print(f"HTML files updated: {changed_files}")
    active_cache_names = {
        hashlib.sha256(url.encode("utf-8")).hexdigest()[:20] + ".webp"
        for url in urls
    }
    pruned = 0
    for cached_file in CACHE_DIR.glob("*.webp"):
        if cached_file.name not in active_cache_names:
            cached_file.unlink()
            pruned += 1
    print(f"Unused persistent WebP cache entries pruned: {pruned}")
    print(f"WebP output directory: {OUTPUT_DIR}")

    print("==================================")

    return 0


if __name__ == "__main__":
    sys.exit(main())
