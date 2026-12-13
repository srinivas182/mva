"""Lesson video pipeline: narration, scene rendering, presenter clips and assembly."""

import json
import shutil
from pathlib import Path

import httpx
import pytest
from fastapi.testclient import TestClient

from app.main import app
from app.media import (
    AvatarClipRequest,
    AvatarStatusRequest,
    Cue,
    MediaError,
    avatar_start,
    avatar_status,
    resolve,
    split_sentences,
    vtt_time,
    write_vtt,
)
from app.render3d import renderer_available
from tests.model_factory import lens_model

client = TestClient(app)
needs_ffmpeg = pytest.mark.skipif(shutil.which("ffmpeg") is None, reason="ffmpeg not installed")


@pytest.fixture(autouse=True)
def media_root(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> Path:
    monkeypatch.setenv("MEDIA_ROOT", str(tmp_path))
    return tmp_path


def test_sentences_become_caption_lines() -> None:
    assert split_sentences("A lens bends light.  Rays meet at F! Why? 2F is twice f.") == [
        "A lens bends light.",
        "Rays meet at F!",
        "Why?",
        "2F is twice f.",
    ]


def test_paths_must_stay_inside_the_media_folder() -> None:
    for bad in ["../etc/passwd", "/etc/passwd", "a/../../b", ""]:
        with pytest.raises(MediaError):
            resolve(bad)
    assert resolve("lessons/1/a.mp4").name == "a.mp4"


def test_captions_are_webvtt(media_root: Path) -> None:
    assert vtt_time(3725.5) == "01:02:05.500"
    write_vtt([Cue(start=0.3, end=1.9, text="A lens bends light.")], media_root / "c.vtt")
    assert (
        (media_root / "c.vtt").read_text().startswith("WEBVTT\n\n1\n00:00:00.300 --> 00:00:01.900\nA lens bends light.")
    )


def test_heygen_clip_start_and_status() -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        assert request.headers["X-Api-Key"] == "h"
        if request.url.path == "/v2/video/generate":
            body = json.loads(request.content)
            assert body["video_inputs"][0]["character"]["avatar_id"] == "kavya"
            assert body["video_inputs"][0]["voice"]["input_text"] == "Namaste!"
            return httpx.Response(200, json={"data": {"video_id": "v1"}})
        return httpx.Response(
            200, json={"data": {"status": "completed", "video_url": "https://x/v1.mp4", "duration": 4.2}}
        )

    c = httpx.Client(transport=httpx.MockTransport(handler))
    assert avatar_start(AvatarClipRequest(api_key="h", avatar_id="kavya", voice_id="v", text="Namaste!"), c) == {
        "video_id": "v1"
    }
    assert avatar_status(AvatarStatusRequest(api_key="h", video_id="v1"), c)["status"] == "completed"


@needs_ffmpeg
def test_offline_narration_makes_timed_silence(media_root: Path) -> None:
    res = client.post(
        "/v1/media/narrate",
        json={
            "voice": {"provider": "offline"},
            "out_dir": "l1/n",
            "lines": ["One two three four five six seven eight nine ten eleven twelve."],
        },
    )
    assert res.status_code == 200, res.text
    body = res.json()
    assert body["offline"] is True and body["characters"] == 0
    assert 4.5 < body["lines"][0]["duration"] < 5.6
    assert (media_root / body["lines"][0]["path"]).exists()


@needs_ffmpeg
@pytest.mark.skipif(not renderer_available(), reason="scene engine bundle or Chromium not available")
def test_scene_renders_with_narration_and_assembles_into_a_ladder(media_root: Path) -> None:
    (media_root / "models").mkdir()
    (media_root / "models" / "7.glb").write_bytes(lens_model())
    narr = client.post(
        "/v1/media/narrate",
        json={"voice": {"provider": "offline"}, "out_dir": "l1/n", "lines": ["A convex lens bends light."]},
    ).json()["lines"]
    doc = {
        "version": 1,
        "duration": 1.0,
        "background": "#eef3f4",
        "camera": "front",
        "objects": [
            {"id": "m", "kind": "model", "modelId": 7, "position": [0, 0, 0], "rotation": [0, 0, 0], "scale": 1},
            {
                "id": "r",
                "kind": "rays",
                "optic": "convex_lens",
                "focalLength": 10,
                "objectDistance": 20,
                "objectHeight": 3,
                "position": [0, 0, 0.5],
            },
        ],
        "events": [{"t": 0.2, "action": "camera", "preset": "three_quarter", "duration": 0.5}],
    }
    seg = client.post(
        "/v1/media/render-scene",
        json={
            "doc": doc,
            "models": {"7": "models/7.glb"},
            "audio": [{"path": narr[0]["path"], "start": 0.2}],
            "out_path": "l1/seg-1.mp4",
            "width": 320,
            "height": 180,
            "fps": 10,
        },
    )
    assert seg.status_code == 200, seg.text
    s = seg.json()
    assert s["duration"] >= narr[0]["duration"] + 0.2, "the segment lasts until the narration ends"
    out = client.post(
        "/v1/media/assemble",
        json={
            "segments": [s["path"], s["path"]],
            "out_dir": "l1/out",
            "ladder": [144, 240],
            "captions": [{"start": 0.2, "end": 1.8, "text": "A convex lens bends light."}],
        },
    )
    assert out.status_code == 200, out.text
    a = out.json()
    assert a["renditions"] == ["144p", "240p", "audio"]
    master = (media_root / a["master"]).read_text()
    assert "144p/index.m3u8" in master and "audio/index.m3u8" in master
    assert (media_root / a["captions"]).exists()
    assert abs(a["duration"] - 2 * s["duration"]) < 0.5
