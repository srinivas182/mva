"""A small, realistic test model: a biconvex lens, the principal axis and an object arrow, as
separate named parts with their own colours (like a good CGTrader AI export)."""

from __future__ import annotations

import json
import math
import struct


def _ellipsoid(rx: float, ry: float, rz: float, seg: int = 32) -> tuple[list[float], list[float], list[int]]:
    pos, nor, idx = [], [], []
    for i in range(seg + 1):
        th = math.pi * i / seg
        for j in range(seg + 1):
            ph = 2 * math.pi * j / seg
            x, y, z = math.sin(th) * math.cos(ph), math.cos(th), math.sin(th) * math.sin(ph)
            pos += [rx * x, ry * y, rz * z]
            n = (x / rx, y / ry, z / rz)
            length = math.sqrt(sum(c * c for c in n)) or 1
            nor += [c / length for c in n]
    for i in range(seg):
        for j in range(seg):
            a, b = i * (seg + 1) + j, (i + 1) * (seg + 1) + j
            idx += [a, b, a + 1, b, b + 1, a + 1]
    return pos, nor, idx


def _box(
    cx: float, cy: float, cz: float, sx: float, sy: float, sz: float
) -> tuple[list[float], list[float], list[int]]:
    pos, nor, idx = [], [], []
    faces = [
        ((1, 0, 0), (0, 1, 0), (0, 0, 1)),
        ((-1, 0, 0), (0, 1, 0), (0, 0, -1)),
        ((0, 1, 0), (1, 0, 0), (0, 0, -1)),
        ((0, -1, 0), (1, 0, 0), (0, 0, 1)),
        ((0, 0, 1), (1, 0, 0), (0, 1, 0)),
        ((0, 0, -1), (-1, 0, 0), (0, 1, 0)),
    ]
    for n, u, v in faces:
        base = len(pos) // 3
        for a, b in ((-1, -1), (1, -1), (1, 1), (-1, 1)):
            p = [n[k] + a * u[k] + b * v[k] for k in range(3)]
            pos += [cx + p[0] * sx / 2, cy + p[1] * sy / 2, cz + p[2] * sz / 2]
            nor += list(n)
        idx += [base, base + 1, base + 2, base, base + 2, base + 3]
    return pos, nor, idx


def lens_model() -> bytes:
    parts = {
        "Lens": (_ellipsoid(0.15, 1.0, 1.0), [0.55, 0.85, 0.95, 0.85]),
        "Principal axis": (_box(0, 0, 0, 6, 0.03, 0.03), [0.2, 0.25, 0.3, 1]),
        "Object arrow": (_box(-2, 0.5, 0, 0.06, 1.0, 0.06), [0.23, 0.3, 0.8, 1]),
    }
    binary = bytearray()
    views, accessors, meshes, nodes, materials = [], [], [], [], []

    def add(data: bytes, target: int | None = None) -> int:
        while len(binary) % 4:
            binary.append(0)
        view = {"buffer": 0, "byteOffset": len(binary), "byteLength": len(data)}
        if target:
            view["target"] = target
        views.append(view)
        binary.extend(data)
        return len(views) - 1

    for name, ((pos, nor, idx), colour) in parts.items():
        xs, ys, zs = pos[0::3], pos[1::3], pos[2::3]
        accessors.append(
            {
                "bufferView": add(struct.pack(f"<{len(pos)}f", *pos), 34962),
                "componentType": 5126,
                "count": len(pos) // 3,
                "type": "VEC3",
                "min": [min(xs), min(ys), min(zs)],
                "max": [max(xs), max(ys), max(zs)],
            }
        )
        p = len(accessors) - 1
        accessors.append(
            {
                "bufferView": add(struct.pack(f"<{len(nor)}f", *nor), 34962),
                "componentType": 5126,
                "count": len(nor) // 3,
                "type": "VEC3",
            }
        )
        n = len(accessors) - 1
        accessors.append(
            {
                "bufferView": add(struct.pack(f"<{len(idx)}H", *idx), 34963),
                "componentType": 5123,
                "count": len(idx),
                "type": "SCALAR",
            }
        )
        materials.append(
            {
                "name": name,
                "pbrMetallicRoughness": {"baseColorFactor": colour, "metallicFactor": 0, "roughnessFactor": 0.4},
            }
        )
        meshes.append(
            {
                "primitives": [
                    {
                        "attributes": {"POSITION": p, "NORMAL": n},
                        "indices": len(accessors) - 1,
                        "material": len(materials) - 1,
                    }
                ]
            }
        )
        nodes.append({"name": name, "mesh": len(meshes) - 1})
    while len(binary) % 4:
        binary.append(0)
    doc = {
        "asset": {"version": "2.0"},
        "scene": 0,
        "scenes": [{"nodes": list(range(len(nodes)))}],
        "nodes": nodes,
        "meshes": meshes,
        "materials": materials,
        "accessors": accessors,
        "bufferViews": views,
        "buffers": [{"byteLength": len(binary)}],
    }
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
