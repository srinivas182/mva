"""Headless rendering with the shared scene engine (packages/scene-engine) in Chromium.

Sprint 2B uses it for model turntables (four views for previews and the AI look-check);
Sprint 2C uses the same engine to render lesson scenes to video frames, so the video matches
the builder and the student app exactly.
"""

from __future__ import annotations

import base64
import os
from pathlib import Path

from app.models3d import ModelError

ROOT = Path(__file__).resolve().parents[3]
DEFAULT_BUNDLE = ROOT / "packages" / "scene-engine" / "dist" / "scene-engine.js"
CHROMIUM_ARGS = [
    "--use-angle=swiftshader",
    "--enable-unsafe-swiftshader",
    "--ignore-gpu-blocklist",
    "--disable-dev-shm-usage",
]


def bundle_path() -> Path:
    return Path(os.environ.get("SCENE_ENGINE_JS", DEFAULT_BUNDLE))


def renderer_available() -> bool:
    try:
        import playwright  # noqa: F401
    except ImportError:
        return False
    return bundle_path().exists()


def turntable(glb: bytes, size: int = 512) -> dict[str, str]:
    """Returns four PNG views (front, side, top, three_quarter) as base64 strings."""
    if not renderer_available():
        raise ModelError("3D renderer is not installed on the AI service")
    from playwright.sync_api import sync_playwright

    data_url = "data:model/gltf-binary;base64," + base64.b64encode(glb).decode()
    with sync_playwright() as p:
        browser = p.chromium.launch(args=CHROMIUM_ARGS)
        try:
            page = browser.new_page()
            page.set_content("<!doctype html><html><body></body></html>")
            page.add_script_tag(content=bundle_path().read_text(encoding="utf-8"))
            views = page.evaluate("([url, size]) => MVAScene.renderTurntable(url, size)", [data_url, size])
        finally:
            browser.close()
    return {name: url.split(",", 1)[1] for name, url in views.items()}
