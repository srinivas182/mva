"""Builds small GLB files for tests: a grid mesh with named parts and an optional embedded PNG."""

from __future__ import annotations

import json
import struct
import zlib


def png(width: int, height: int) -> bytes:
    raw = b"".join(
        b"\x00" + b"".join(bytes(((x * 7) % 256, (y * 5) % 256, 128)) for x in range(width)) for y in range(height)
    )

    def chunk(kind: bytes, data: bytes) -> bytes:
        return struct.pack(">I", len(data)) + kind + data + struct.pack(">I", zlib.crc32(kind + data) & 0xFFFFFFFF)

    return (
        b"\x89PNG\r\n\x1a\n"
        + chunk(b"IHDR", struct.pack(">IIBBBBB", width, height, 8, 2, 0, 0, 0))
        + chunk(b"IDAT", zlib.compress(raw))
        + chunk(b"IEND", b"")
    )


def glb(parts: dict[str, int], texture: tuple[int, int] | None = None) -> bytes:
    """parts maps node name → number of triangles (each part is a strip of separate triangles)."""
    binary = bytearray()
    views, accessors, meshes, nodes = [], [], [], []
    for i, (name, tris) in enumerate(parts.items()):
        positions = []
        for t in range(tris):
            x = float(t)
            positions += [x, 0.0, float(i), x + 1, 0.0, float(i), x, 1.0, float(i)]
        data = struct.pack(f"<{len(positions)}f", *positions)
        views.append({"buffer": 0, "byteOffset": len(binary), "byteLength": len(data)})
        binary += data
        xs, ys, zs = positions[0::3], positions[1::3], positions[2::3]
        accessors.append(
            {
                "bufferView": len(views) - 1,
                "componentType": 5126,
                "count": tris * 3,
                "type": "VEC3",
                "min": [min(xs), min(ys), min(zs)],
                "max": [max(xs), max(ys), max(zs)],
            }
        )
        pos_accessor = len(accessors) - 1
        uv = struct.pack(f"<{tris * 6}f", *([0.0, 0.0, 1.0, 0.0, 0.0, 1.0] * tris))
        views.append({"buffer": 0, "byteOffset": len(binary), "byteLength": len(uv)})
        binary += uv
        accessors.append({"bufferView": len(views) - 1, "componentType": 5126, "count": tris * 3, "type": "VEC2"})
        meshes.append({"primitives": [{"attributes": {"POSITION": pos_accessor, "TEXCOORD_0": len(accessors) - 1}}]})
        nodes.append({"name": name, "mesh": len(meshes) - 1})
    doc: dict = {
        "asset": {"version": "2.0"},
        "scenes": [{"nodes": list(range(len(nodes)))}],
        "scene": 0,
        "nodes": nodes,
        "meshes": meshes,
        "accessors": accessors,
        "bufferViews": views,
    }
    if texture:
        img = png(*texture)
        while len(binary) % 4:
            binary += b"\x00"
        views.append({"buffer": 0, "byteOffset": len(binary), "byteLength": len(img)})
        binary += img
        doc["images"] = [{"name": "albedo", "bufferView": len(views) - 1, "mimeType": "image/png"}]
        doc["textures"] = [{"source": 0}]
        doc["materials"] = [{"pbrMetallicRoughness": {"baseColorTexture": {"index": 0}}}]
        for mesh in meshes:
            mesh["primitives"][0]["material"] = 0
    while len(binary) % 4:
        binary += b"\x00"
    doc["buffers"] = [{"byteLength": len(binary)}]
    js = json.dumps(doc).encode()
    js += b" " * (-len(js) % 4)
    total = 12 + 8 + len(js) + 8 + len(binary)
    return (
        struct.pack("<III", 0x46546C67, 2, total)
        + struct.pack("<II", len(js), 0x4E4F534A)
        + js
        + struct.pack("<II", len(binary), 0x004E4942)
        + bytes(binary)
    )
