"""3D model inspection and optimisation for the lesson model library.

Models come from CGTrader AI as GLB files. Every model must stay light enough for low-cost
phones (see ``app.budgets``): we read its size, triangles and textures, list its named parts
(so the scene builder can label or animate them), and shrink it with glTF-Transform.
"""

from __future__ import annotations

import json
import shutil
import struct
import subprocess
from pathlib import Path

from pydantic import BaseModel, Field

from app.budgets import BudgetViolation, ModelMeta, check_model_budget

GLB_MAGIC = 0x46546C67  # "glTF"
CHUNK_JSON = 0x4E4F534A
CHUNK_BIN = 0x004E4942


class ModelError(ValueError):
    pass


class Texture(BaseModel):
    name: str
    mime: str
    width: int
    height: int


class Inspection(BaseModel):
    bytes: int
    triangles: int
    vertices: int
    textures: list[Texture] = Field(default_factory=list)
    max_texture: int = 0
    parts: list[str] = Field(default_factory=list)
    size: list[float] = Field(default_factory=list, description="Bounding box size x, y, z in model units")
    violations: list[BudgetViolation] = Field(default_factory=list)
    publishable: bool = False


def _image_size(data: bytes) -> tuple[str, int, int]:
    if data[:8] == b"\x89PNG\r\n\x1a\n":
        w, h = struct.unpack(">II", data[16:24])
        return "image/png", w, h
    if data[:2] == b"\xff\xd8":  # JPEG: walk segments to the start-of-frame marker
        i = 2
        while i < len(data) - 9:
            if data[i] != 0xFF:
                i += 1
                continue
            marker = data[i + 1]
            length = struct.unpack(">H", data[i + 2 : i + 4])[0]
            if marker in (0xC0, 0xC1, 0xC2):
                h, w = struct.unpack(">HH", data[i + 5 : i + 9])
                return "image/jpeg", w, h
            i += 2 + length
        return "image/jpeg", 0, 0
    if data[:4] == b"RIFF" and data[8:12] == b"WEBP":
        chunk = data[12:16]
        if chunk == b"VP8X":
            w = int.from_bytes(data[24:27], "little") + 1
            h = int.from_bytes(data[27:30], "little") + 1
            return "image/webp", w, h
        if chunk == b"VP8 ":
            w, h = struct.unpack("<HH", data[26:30])
            return "image/webp", w & 0x3FFF, h & 0x3FFF
        if chunk == b"VP8L":
            b = data[21:25]
            w = 1 + (((b[1] & 0x3F) << 8) | b[0])
            h = 1 + (((b[3] & 0xF) << 10) | (b[2] << 2) | ((b[1] & 0xC0) >> 6))
            return "image/webp", w, h
    if data[:12] == b"\xabKTX 20\xbb\r\n\x1a\n":
        w, h = struct.unpack("<II", data[20:28])
        return "image/ktx2", w, h
    return "application/octet-stream", 0, 0


def read_glb(data: bytes) -> tuple[dict, bytes]:
    if len(data) < 20:
        raise ModelError("File is too small to be a GLB model")
    magic, version, length = struct.unpack("<III", data[:12])
    if magic != GLB_MAGIC:
        raise ModelError("Not a GLB file. Export the model from CGTrader as GLB")
    if version != 2:
        raise ModelError(f"GLB version {version} is not supported (needs glTF 2.0)")
    offset, doc, binary = 12, None, b""
    while offset + 8 <= min(length, len(data)):
        chunk_len, chunk_type = struct.unpack("<II", data[offset : offset + 8])
        chunk = data[offset + 8 : offset + 8 + chunk_len]
        if chunk_type == CHUNK_JSON:
            doc = json.loads(chunk.decode("utf-8"))
        elif chunk_type == CHUNK_BIN:
            binary = chunk
        offset += 8 + chunk_len
    if doc is None:
        raise ModelError("GLB has no scene description")
    return doc, binary


def inspect_glb(data: bytes) -> Inspection:
    doc, binary = read_glb(data)
    accessors = doc.get("accessors", [])
    triangles = vertices = 0
    lo = [float("inf")] * 3
    hi = [float("-inf")] * 3

    # Count per mesh instance so a mesh used by several nodes is counted each time it is drawn.
    use_count: dict[int, int] = {}
    for node in doc.get("nodes", []):
        if "mesh" in node:
            use_count[node["mesh"]] = use_count.get(node["mesh"], 0) + 1
    for mi, mesh in enumerate(doc.get("meshes", [])):
        uses = use_count.get(mi, 1)
        for prim in mesh.get("primitives", []):
            if prim.get("mode", 4) != 4:
                continue
            pos = accessors[prim["attributes"]["POSITION"]] if "POSITION" in prim.get("attributes", {}) else None
            n_vert = pos["count"] if pos else 0
            n_idx = accessors[prim["indices"]]["count"] if "indices" in prim else n_vert
            triangles += uses * (n_idx // 3)
            vertices += uses * n_vert
            if pos and "min" in pos and "max" in pos:
                lo = [min(a, b) for a, b in zip(lo, pos["min"], strict=False)]
                hi = [max(a, b) for a, b in zip(hi, pos["max"], strict=False)]

    textures: list[Texture] = []
    views = doc.get("bufferViews", [])
    for i, image in enumerate(doc.get("images", [])):
        name = image.get("name") or f"image-{i}"
        if "bufferView" in image:
            v = views[image["bufferView"]]
            start = v.get("byteOffset", 0)
            mime, w, h = _image_size(binary[start : start + v["byteLength"]])
            textures.append(Texture(name=name, mime=image.get("mimeType", mime), width=w, height=h))
        else:
            textures.append(Texture(name=name, mime="external", width=0, height=0))

    parts = sorted({n["name"] for n in doc.get("nodes", []) if n.get("name") and "mesh" in n})
    max_tex = max((max(t.width, t.height) for t in textures), default=0)
    size = [round(top - low, 4) for low, top in zip(lo, hi, strict=False)] if lo[0] != float("inf") else []
    meta = ModelMeta(triangles=triangles, largest_texture=max_tex, glb_bytes=len(data))
    violations = check_model_budget(meta)
    if any(t.mime == "external" for t in textures):
        violations.append(BudgetViolation(rule="external_textures", limit=0, actual=1))
    return Inspection(
        bytes=len(data),
        triangles=triangles,
        vertices=vertices,
        textures=textures,
        max_texture=max_tex,
        parts=parts,
        size=size,
        violations=violations,
        publishable=not violations,
    )


def optimiser_available() -> bool:
    return shutil.which("gltf-transform") is not None


def optimise(src: Path, dst: Path, triangles: int, max_triangles: int, texture_px: int) -> None:
    """Shrink a model for low-cost phones with glTF-Transform, step by step:
    remove duplicates and unused data, merge identical vertices, simplify only when over the
    triangle budget, resize textures and convert them to WebP, then quantise the geometry.

    Quantisation (KHR_mesh_quantization) needs no decoder, so models load in the React Native
    app, where the WebAssembly decoders for Draco or meshopt are not available. Named parts,
    the part hierarchy and per-part materials are kept for labels, highlights and exploded views.
    """
    if not optimiser_available():
        raise ModelError("Model optimiser (gltf-transform) is not installed on the AI service")
    steps: list[list[str]] = [["dedup"], ["prune"], ["weld"]]
    if triangles > max_triangles:
        ratio = max(0.05, (max_triangles * 0.9) / triangles)  # keep some headroom below the limit
        steps.append(["simplify", "--ratio", f"{ratio:.3f}", "--error", "0.01"])
    steps += [
        ["resize", "--width", str(texture_px), "--height", str(texture_px)],
        ["webp", "--effort", "70"],
        ["quantize"],
    ]
    current = src
    for i, step in enumerate(steps):
        out = dst if i == len(steps) - 1 else dst.with_name(f"step{i}.glb")
        run = subprocess.run(
            ["gltf-transform", step[0], str(current), str(out), *step[1:]], capture_output=True, text=True, timeout=300
        )
        if run.returncode != 0 or not out.exists():
            raise ModelError(f"Optimiser step '{step[0]}' failed: {(run.stderr or run.stdout)[-400:]}")
        current = out
