#!/usr/bin/env python3
"""Build small, content-addressed stills from the existing public exercise demos.

Runs on the build runner, never on the web server or a member's device.
Existing cached stills are reused; incomplete batches resume on the next build.
"""
import argparse
import hashlib
import json
import os
import shutil
import subprocess
import time
from collections import defaultdict
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path
from urllib.parse import urlsplit

SOURCE_HOST = "fp-ca9c4d44dd4d551c093605be.s3.ap-south-1.amazonaws.com"
MAX_BYTES = 10 * 1024


def poster_name(url):
    return hashlib.sha256(("v1\n" + url).encode()).hexdigest()[:24] + ".webp"


def valid_poster(path):
    try:
        if not 12 <= path.stat().st_size <= MAX_BYTES:
            return False
        with path.open("rb") as handle:
            header = handle.read(12)
        return header[:4] == b"RIFF" and header[8:] == b"WEBP"
    except OSError:
        return False


def render_poster(url, target, deadline):
    if valid_poster(target):
        return False
    remaining = deadline - time.monotonic()
    if remaining < 1:
        return False
    temporary = target.with_suffix(".tmp.webp")
    try:
        subprocess.run(
            [
                "ffmpeg", "-nostdin", "-hide_banner", "-loglevel", "error",
                "-rw_timeout", "4000000", "-threads", "1", "-ss", "0.2",
                "-i", url, "-map", "0:v:0", "-frames:v", "1", "-an",
                "-filter_threads", "1", "-vf",
                "scale=144:144:force_original_aspect_ratio=decrease",
                "-c:v", "libwebp", "-quality", "48", "-compression_level", "4",
                "-threads", "1", "-y", str(temporary),
            ],
            stdin=subprocess.DEVNULL, stdout=subprocess.DEVNULL,
            stderr=subprocess.DEVNULL, timeout=min(9, remaining), check=True,
        )
        if valid_poster(temporary):
            temporary.replace(target)
            return True
    except (OSError, subprocess.SubprocessError):
        pass
    finally:
        temporary.unlink(missing_ok=True)
    return False


def get_sources(data):
    # Round-robin muscle groups so a partial build covers the whole library.
    groups = defaultdict(list)
    seen = set()
    for item in data:
        url = item.get("video_url")
        if not isinstance(url, str):
            continue
        parsed = urlsplit(url)
        if (
            parsed.scheme != "https" or parsed.netloc != SOURCE_HOST
            or not parsed.path.startswith("/ymove-videos/")
            or not parsed.path.endswith(".mp4") or url in seen
        ):
            continue
        seen.add(url)
        groups[item.get("category") or "Other"].append(url)
    sources = []
    for index in range(max(map(len, groups.values()), default=0)):
        sources.extend(group[index] for group in groups.values() if index < len(group))
    return sources


def build(data, cache, output, seconds, workers):
    cache.mkdir(parents=True, exist_ok=True)
    output.mkdir(parents=True, exist_ok=True)
    sources = get_sources(data)
    pending = [url for url in sources if not valid_poster(cache / poster_name(url))]
    generated = 0
    if pending and shutil.which("ffmpeg"):
        deadline = time.monotonic() + seconds

        def process(url):
            return render_poster(url, cache / poster_name(url), deadline)

        with ThreadPoolExecutor(max_workers=workers) as pool:
            generated = sum(pool.map(process, pending))
    elif pending:
        print("ffmpeg unavailable: using the existing poster cache.")

    manifest = []
    for url in sources:
        name = poster_name(url)
        if valid_poster(cache / name):
            shutil.copyfile(cache / name, output / name)
            manifest.append(name)
    # No missing-image requests: publish only successfully generated files.
    for path in output.glob("*.webp"):
        if path.name not in manifest:
            path.unlink()
    (output / "manifest.json").write_text(json.dumps(sorted(manifest), separators=(",", ":")))
    print(f"Exercise posters: {len(manifest)}/{len(sources)} available, {generated} newly generated.")
    if len(manifest) < len(sources):
        print("Remaining posters will use the exercise icon until a later build generates them.")
    return len(manifest) == len(sources), generated


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--input", type=Path, default=Path("database/data/exercise_videos_702.json"))
    parser.add_argument("--cache", type=Path, default=Path(".cache/workout-posters"))
    parser.add_argument("--output", type=Path, default=Path("public/build/workout-posters"))
    parser.add_argument("--seconds", type=int, default=150)
    parser.add_argument("--workers", type=int, default=10)
    args = parser.parse_args()
    complete, generated = build(
        json.loads(args.input.read_text()), args.cache, args.output,
        max(1, args.seconds), max(1, min(args.workers, 12)),
    )
    if os.environ.get("GITHUB_OUTPUT"):
        with open(os.environ["GITHUB_OUTPUT"], "a") as outputs:
            outputs.write(f"complete={str(complete).lower()}\ngenerated={generated}\n")
