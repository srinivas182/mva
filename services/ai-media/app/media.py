"""Lesson video pipeline: narration, scene rendering, presenter clips, assembly and the
delivery ladder.

Files live under a media folder shared with the backend (``MEDIA_ROOT``); requests and
responses carry paths relative to it. Every output is 1280×720 (or the requested size),
30 fps, H.264 + AAC, so segments can be joined without re-encoding.
"""

from __future__ import annotations

import base64
import json
import math
import os
import re
import shutil
import subprocess
import time
from pathlib import Path
from typing import Literal

import httpx
from pydantic import BaseModel, Field

from app.media_providers import ProviderError, VoiceRequest, synthesise
from app.render3d import CHROMIUM_ARGS, bundle_path, renderer_available

FFMPEG = os.environ.get("FFMPEG", "ffmpeg")
FFPROBE = os.environ.get("FFPROBE", "ffprobe")


class MediaError(RuntimeError):
    pass


def media_root() -> Path:
    root = Path(os.environ.get("MEDIA_ROOT", "/srv/media")).resolve()
    root.mkdir(parents=True, exist_ok=True)
    return root


def resolve(rel: str) -> Path:
    """A path inside the shared media folder; anything outside it is refused."""
    if not rel or rel.startswith("/") or ".." in Path(rel).parts:
        raise MediaError(f"Invalid media path: {rel!r}")
    path = (media_root() / rel).resolve()
    if media_root() not in path.parents and path != media_root():
        raise MediaError(f"Invalid media path: {rel!r}")
    return path


def media_tools_available() -> bool:
    return shutil.which(FFMPEG) is not None and shutil.which(FFPROBE) is not None


def _run(args: list[str], timeout: int = 1800, stdin: bytes | None = None) -> None:
    r = subprocess.run(args, input=stdin, capture_output=True, timeout=timeout)
    if r.returncode != 0:
        raise MediaError(f"{Path(args[0]).name} failed: {r.stderr.decode(errors='replace')[-600:]}")


def duration_of(path: Path) -> float:
    r = subprocess.run(
        [FFPROBE, "-v", "error", "-show_entries", "format=duration", "-of", "json", str(path)],
        capture_output=True,
        text=True,
        timeout=60,
    )
    try:
        return round(float(json.loads(r.stdout)["format"]["duration"]), 3)
    except (KeyError, ValueError, json.JSONDecodeError) as e:
        raise MediaError(f"Could not read the length of {path.name}") from e


# ------------------------------------------------------------------ narration


def split_sentences(text: str) -> list[str]:
    """Narration is spoken sentence by sentence: each sentence becomes one caption with an
    exact start and end, whatever voice provider is used."""
    parts = re.split(r"(?<=[.!?।])\s+(?=[A-Z0-9“\"'(\u0C80-\u0CFF])", re.sub(r"\s+", " ", text.strip()))
    return [p.strip() for p in parts if p.strip()]


class VoiceSettings(BaseModel):
    provider: Literal["azure", "google", "offline"]
    api_key: str = ""
    region: str | None = None
    voice: str = ""
    rate: float = 0.95
    language: Literal["en-IN", "kn-IN"] = "en-IN"  # Sprint 24E


class NarrationRequest(BaseModel):
    voice: VoiceSettings
    lines: list[str] = Field(min_length=1, max_length=200)
    out_dir: str


class NarrationLine(BaseModel):
    text: str
    path: str
    duration: float
    characters: int


class NarrationResult(BaseModel):
    lines: list[NarrationLine]
    offline: bool
    characters: int


def _silence(path: Path, seconds: float) -> None:
    _run(
        [
            FFMPEG,
            "-y",
            "-f",
            "lavfi",
            "-i",
            "anullsrc=r=48000:cl=mono",
            "-t",
            f"{seconds:.2f}",
            "-c:a",
            "libmp3lame",
            "-b:a",
            "64k",
            str(path),
        ],
        timeout=60,
    )


def narrate(req: NarrationRequest, client: httpx.Client | None = None) -> NarrationResult:
    out = resolve(req.out_dir)
    out.mkdir(parents=True, exist_ok=True)
    offline = req.voice.provider == "offline" or not req.voice.api_key
    lines: list[NarrationLine] = []
    for i, text in enumerate(req.lines):
        path = out / f"line-{i + 1:03d}.mp3"
        if offline:
            # Sample mode: silence for as long as the sentence would take to say (≈2.4 words a second)
            _silence(path, max(1.2, len(text.split()) / 2.4))
        else:
            try:
                result = synthesise(
                    VoiceRequest(
                        provider=req.voice.provider,
                        api_key=req.voice.api_key,
                        region=req.voice.region,
                        voice=req.voice.voice,
                        text=text,
                        rate=req.voice.rate,
                        language=req.voice.language,
                    ),
                    client,
                )
            except ProviderError as e:
                raise MediaError(str(e)) from e
            path.write_bytes(base64.b64decode(result.audio_base64))
        lines.append(
            NarrationLine(
                text=text,
                path=str(path.relative_to(media_root())),
                duration=duration_of(path),
                characters=0 if offline else len(text),
            )
        )
    return NarrationResult(lines=lines, offline=offline, characters=sum(x.characters for x in lines))


# ------------------------------------------------------------------ scene rendering


class AudioClip(BaseModel):
    path: str
    start: float = Field(ge=0)


class RenderSceneRequest(BaseModel):
    doc: dict
    models: dict[str, str] = Field(default_factory=dict, description="Library model id → GLB path")
    audio: list[AudioClip] = Field(default_factory=list)
    out_path: str
    width: int = Field(1280, ge=160, le=1920)
    height: int = Field(720, ge=90, le=1080)
    fps: int = Field(30, ge=5, le=60)
    tail: float = Field(0.6, ge=0, le=5, description="Seconds kept after the narration ends")


class RenderResult(BaseModel):
    path: str
    duration: float
    frames: int
    render_seconds: float


def render_scene(req: RenderSceneRequest) -> RenderResult:
    """Draws the scene with the shared engine in headless Chromium and joins it with the
    narration. The segment lasts as long as the scene or the narration, whichever is longer."""
    if not renderer_available():
        raise MediaError("3D renderer is not installed on the AI service")
    from playwright.sync_api import sync_playwright

    started = time.monotonic()
    out = resolve(req.out_path)
    out.parent.mkdir(parents=True, exist_ok=True)
    audio = [(resolve(a.path), a.start) for a in req.audio]
    narration_end = max((start + duration_of(p) for p, start in audio), default=0.0)
    duration = round(max(float(req.doc.get("duration", 1)), narration_end + req.tail if audio else 0), 3)
    total = max(1, math.ceil(duration * req.fps))
    model_files = {str(k): resolve(v) for k, v in req.models.items()}

    args = [FFMPEG, "-y", "-f", "image2pipe", "-framerate", str(req.fps), "-c:v", "mjpeg", "-i", "-"]
    for path, _ in audio:
        args += ["-i", str(path)]
    if audio:
        delays = "".join(
            f"[{i + 1}:a]adelay={int(start * 1000)}:all=1,aresample=48000[a{i}];" for i, (_, start) in enumerate(audio)
        )
        mix = "".join(f"[a{i}]" for i in range(len(audio)))
        args += [
            "-filter_complex",
            f"{delays}{mix}amix=inputs={len(audio)}:normalize=0,apad[aout]",
            "-map",
            "0:v",
            "-map",
            "[aout]",
        ]
    else:
        args += ["-f", "lavfi", "-i", "anullsrc=r=48000:cl=mono", "-map", "0:v", "-map", f"{len(audio) + 1}:a"]
    args += [
        "-t",
        f"{duration:.3f}",
        "-c:v",
        "libx264",
        "-preset",
        "veryfast",
        "-crf",
        "20",
        "-pix_fmt",
        "yuv420p",
        "-r",
        str(req.fps),
        "-g",
        str(req.fps * 2),
        "-c:a",
        "aac",
        "-b:a",
        "128k",
        "-ar",
        "48000",
        "-ac",
        "1",
        "-movflags",
        "+faststart",
        str(out),
    ]

    proc = subprocess.Popen(args, stdin=subprocess.PIPE, stdout=subprocess.DEVNULL, stderr=subprocess.PIPE)
    try:
        with sync_playwright() as p:
            browser = p.chromium.launch(args=CHROMIUM_ARGS)
            try:
                page = browser.new_page(viewport={"width": req.width, "height": req.height})

                # A private origin that serves the blank page and the scene's model files.
                def serve(route) -> None:  # type: ignore[no-untyped-def]
                    name = route.request.url.rsplit("/", 1)[-1]
                    if not name.endswith(".glb"):
                        route.fulfill(
                            status=200, body="<!doctype html><body style='margin:0'></body>", content_type="text/html"
                        )
                        return
                    f = model_files.get(name.removesuffix(".glb"))
                    if f and f.exists():
                        route.fulfill(status=200, body=f.read_bytes(), headers={"Content-Type": "model/gltf-binary"})
                    else:
                        route.fulfill(status=404, body=b"")

                page.route("https://studio.mva.local/**", serve)
                page.goto("https://studio.mva.local/index.html")
                page.add_script_tag(content=bundle_path().read_text(encoding="utf-8"))
                page.evaluate(
                    "([doc, w, h]) => MVAScene.startRender(doc, w, h, 'https://studio.mva.local/models/')",
                    [req.doc, req.width, req.height],
                )
                batch = 30
                for start in range(0, total, batch):
                    for jpeg in page.evaluate(
                        "([s, n, fps]) => MVAScene.frames(s, n, fps)", [start, min(batch, total - start), req.fps]
                    ):
                        assert proc.stdin is not None
                        proc.stdin.write(base64.b64decode(jpeg))
            finally:
                browser.close()
    except Exception:
        proc.kill()
        raise
    assert proc.stdin is not None
    proc.stdin.close()
    if proc.wait(timeout=1800) != 0:
        raise MediaError(f"ffmpeg failed: {proc.stderr.read().decode(errors='replace')[-600:] if proc.stderr else ''}")
    return RenderResult(
        path=req.out_path, duration=duration_of(out), frames=total, render_seconds=round(time.monotonic() - started, 1)
    )


# ------------------------------------------------------------------ presenter (HeyGen)


class AvatarClipRequest(BaseModel):
    api_key: str
    avatar_id: str
    voice_id: str
    text: str = Field(min_length=1, max_length=1500)
    width: int = 1280
    height: int = 720


class AvatarStatusRequest(BaseModel):
    api_key: str
    video_id: str


def avatar_start(req: AvatarClipRequest, client: httpx.Client | None = None) -> dict[str, str]:
    client = client or httpx.Client(timeout=60)
    r = client.post(
        "https://api.heygen.com/v2/video/generate",
        headers={"X-Api-Key": req.api_key, "Content-Type": "application/json"},
        json={
            "video_inputs": [
                {
                    "character": {"type": "avatar", "avatar_id": req.avatar_id, "avatar_style": "normal"},
                    "voice": {"type": "text", "input_text": req.text, "voice_id": req.voice_id},
                    "background": {"type": "color", "value": "#0B2F3A"},
                }
            ],
            "dimension": {"width": req.width, "height": req.height},
        },
    )
    if r.status_code >= 400:
        raise MediaError(f"HeyGen could not start the clip ({r.status_code}): {r.text[:200]}")
    video_id = (r.json().get("data") or {}).get("video_id")
    if not video_id:
        raise MediaError("HeyGen did not return a video id")
    return {"video_id": video_id}


def avatar_status(req: AvatarStatusRequest, client: httpx.Client | None = None) -> dict[str, str | float | None]:
    client = client or httpx.Client(timeout=30)
    r = client.get(
        "https://api.heygen.com/v1/video_status.get",
        params={"video_id": req.video_id},
        headers={"X-Api-Key": req.api_key},
    )
    if r.status_code >= 400:
        raise MediaError(f"HeyGen status error {r.status_code}")
    data = r.json().get("data") or {}
    status = data.get("status", "processing")
    return {
        "status": status,
        "url": data.get("video_url"),
        "duration": data.get("duration"),
        "error": (data.get("error") or {}).get("message") if isinstance(data.get("error"), dict) else data.get("error"),
    }


class FetchClipRequest(BaseModel):
    url: str = Field(pattern=r"^https://")
    out_path: str
    width: int = 1280
    height: int = 720
    fps: int = 30


def fetch_clip(req: FetchClipRequest, client: httpx.Client | None = None) -> RenderResult:
    """Downloads a finished presenter clip and converts it to the lesson format."""
    started = time.monotonic()
    out = resolve(req.out_path)
    out.parent.mkdir(parents=True, exist_ok=True)
    raw = out.with_suffix(".download.mp4")
    client = client or httpx.Client(timeout=300, follow_redirects=True)
    with client.stream("GET", req.url) as r:
        if r.status_code >= 400:
            raise MediaError(f"Could not download the clip ({r.status_code})")
        with raw.open("wb") as f:
            for chunk in r.iter_bytes():
                f.write(chunk)
    normalise(raw, out, req.width, req.height, req.fps)
    raw.unlink(missing_ok=True)
    return RenderResult(
        path=req.out_path, duration=duration_of(out), frames=0, render_seconds=round(time.monotonic() - started, 1)
    )


def normalise(src: Path, dst: Path, width: int, height: int, fps: int) -> None:
    _run(
        [
            FFMPEG,
            "-y",
            "-i",
            str(src),
            "-vf",
            f"scale={width}:{height}:force_original_aspect_ratio=decrease,pad={width}:{height}:(ow-iw)/2:(oh-ih)/2:color=0x0B2F3A,fps={fps}",
            "-c:v",
            "libx264",
            "-preset",
            "veryfast",
            "-crf",
            "20",
            "-pix_fmt",
            "yuv420p",
            "-g",
            str(fps * 2),
            "-c:a",
            "aac",
            "-b:a",
            "128k",
            "-ar",
            "48000",
            "-ac",
            "1",
            "-movflags",
            "+faststart",
            str(dst),
        ]
    )


# ------------------------------------------------------------------ assembly and delivery ladder


class Cue(BaseModel):
    start: float
    end: float
    text: str


class AssembleRequest(BaseModel):
    segments: list[str] = Field(min_length=1)
    captions: list[Cue] = Field(default_factory=list)
    out_dir: str
    ladder: list[int] = Field(default_factory=lambda: [240, 360, 480, 720])
    audio_only: bool = True


RUNG_BITRATES = {144: (150, 48), 240: (250, 64), 360: (500, 64), 480: (900, 96), 720: (1800, 96), 1080: (3500, 128)}


class AssembleResult(BaseModel):
    master: str
    mp4: str
    captions: str | None
    duration: float
    bytes: int
    renditions: list[str]


def vtt_time(t: float) -> str:
    h, rem = divmod(max(0.0, t), 3600)
    m, s = divmod(rem, 60)
    return f"{int(h):02d}:{int(m):02d}:{s:06.3f}"


def write_vtt(cues: list[Cue], path: Path) -> None:
    lines = ["WEBVTT", ""]
    for i, c in enumerate(cues, 1):
        lines += [str(i), f"{vtt_time(c.start)} --> {vtt_time(c.end)}", c.text, ""]
    path.write_text("\n".join(lines), encoding="utf-8")


def assemble(req: AssembleRequest) -> AssembleResult:
    """Joins the segments, evens out loudness, and writes an HLS ladder (audio-only, 240p … 720p)
    for smooth playback on weak networks, plus an MP4 and WebVTT captions."""
    out = resolve(req.out_dir)
    if out.exists():
        shutil.rmtree(out)
    out.mkdir(parents=True)
    listing = out / "segments.txt"
    listing.write_text("".join(f"file '{resolve(s)}'\n" for s in req.segments), encoding="utf-8")
    joined = out / "lesson.mp4"
    _run(
        [
            FFMPEG,
            "-y",
            "-f",
            "concat",
            "-safe",
            "0",
            "-i",
            str(listing),
            "-c:v",
            "copy",
            "-af",
            "loudnorm=I=-16:TP=-1.5:LRA=11",
            "-c:a",
            "aac",
            "-b:a",
            "128k",
            "-ar",
            "48000",
            "-ac",
            "1",
            "-movflags",
            "+faststart",
            str(joined),
        ]
    )
    listing.unlink()

    rungs = sorted(r for r in req.ladder if r in RUNG_BITRATES)
    n = len(rungs)
    split = (
        f"[0:v]split={n}"
        + "".join(f"[s{i}]" for i in range(n))
        + ";"
        + ";".join(f"[s{i}]scale=-2:{h}[v{i}]" for i, h in enumerate(rungs))
    )
    args = [FFMPEG, "-y", "-i", str(joined), "-filter_complex", split]
    stream_map = []
    for i, h in enumerate(rungs):
        vb, ab = RUNG_BITRATES[h]
        args += [
            "-map",
            f"[v{i}]",
            "-map",
            "0:a",
            f"-b:v:{i}",
            f"{vb}k",
            f"-maxrate:v:{i}",
            f"{int(vb * 1.1)}k",
            f"-bufsize:v:{i}",
            f"{vb * 2}k",
            f"-b:a:{i}",
            f"{ab}k",
        ]
        stream_map.append(f"v:{i},a:{i},name:{h}p")
    if req.audio_only:
        args += ["-map", "0:a", f"-b:a:{n}", "48k"]
        stream_map.append(f"a:{n},name:audio")
    args += [
        "-c:v",
        "libx264",
        "-preset",
        "veryfast",
        "-profile:v",
        "main",
        "-g",
        "60",
        "-keyint_min",
        "60",
        "-sc_threshold",
        "0",
        "-c:a",
        "aac",
        "-ac",
        "1",
        "-f",
        "hls",
        "-hls_time",
        "4",
        "-hls_playlist_type",
        "vod",
        "-hls_segment_filename",
        str(out / "%v" / "seg_%03d.ts"),
        "-master_pl_name",
        "master.m3u8",
        "-var_stream_map",
        " ".join(stream_map),
        str(out / "%v" / "index.m3u8"),
    ]
    _run(args, timeout=3600)

    captions = None
    if req.captions:
        write_vtt(req.captions, out / "captions.vtt")
        captions = str((out / "captions.vtt").relative_to(media_root()))
    total = sum(f.stat().st_size for f in out.rglob("*") if f.is_file())
    rel = out.relative_to(media_root())
    return AssembleResult(
        master=str(rel / "master.m3u8"),
        mp4=str(rel / "lesson.mp4"),
        captions=captions,
        duration=duration_of(joined),
        bytes=total,
        renditions=[f"{h}p" for h in rungs] + (["audio"] if req.audio_only else []),
    )
