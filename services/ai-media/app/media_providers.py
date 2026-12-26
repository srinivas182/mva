"""Voice (text-to-speech) and avatar providers chosen by HQ.

HQ picks Azure AI Speech or Google Cloud Text-to-Speech for narration and HeyGen for the
presenter. Credentials are sent by the backend with each request (they live encrypted in the
backend's settings), so switching provider needs no change here.
"""

from __future__ import annotations

import base64
from typing import Literal
from xml.sax.saxutils import escape

import httpx
from pydantic import BaseModel, Field

VoiceProvider = Literal["azure", "google"]

DEFAULT_VOICES: dict[str, list[str]] = {
    "azure": ["en-IN-NeerjaNeural", "en-IN-PrabhatNeural", "kn-IN-SapnaNeural", "kn-IN-GaganNeural"],
    "google": [
        "en-IN-Neural2-A",
        "en-IN-Neural2-B",
        "en-IN-Neural2-C",
        "en-IN-Neural2-D",
        "kn-IN-Standard-A",
        "kn-IN-Standard-B",
    ],
}

# Sprint 24E: the spoken languages MVA narrates in.
Language = Literal["en-IN", "kn-IN"]


class ProviderError(RuntimeError):
    pass


class VoiceRequest(BaseModel):
    provider: VoiceProvider
    api_key: str = Field(min_length=1)
    region: str | None = Field(None, description="Azure region, e.g. centralindia")
    voice: str
    text: str = Field(min_length=1, max_length=2000)
    rate: float = Field(1.0, ge=0.5, le=1.5, description="Speaking speed; 0.9 suits rural learners")
    language: Language = "en-IN"


class VoiceResult(BaseModel):
    provider: str
    voice: str
    mime: str = "audio/mpeg"
    audio_base64: str
    bytes: int


def synthesise(req: VoiceRequest, client: httpx.Client | None = None) -> VoiceResult:
    client = client or httpx.Client(timeout=60)
    if req.provider == "azure":
        if not req.region:
            raise ProviderError("Azure needs a region, for example centralindia")
        ssml = (
            f'<speak version="1.0" xml:lang="{req.language}" xmlns="http://www.w3.org/2001/10/synthesis">'
            f'<voice name="{escape(req.voice)}"><prosody rate="{round((req.rate - 1) * 100)}%">'
            f"{escape(req.text)}</prosody></voice></speak>"
        )
        r = client.post(
            f"https://{req.region}.tts.speech.microsoft.com/cognitiveservices/v1",
            headers={
                "Ocp-Apim-Subscription-Key": req.api_key,
                "Content-Type": "application/ssml+xml",
                "X-Microsoft-OutputFormat": "audio-24khz-48kbitrate-mono-mp3",
                "User-Agent": "mayura-virtual-academy",
            },
            content=ssml.encode("utf-8"),
        )
        if r.status_code >= 400:
            raise ProviderError(f"Azure Speech error {r.status_code}: {r.text[:200] or 'check key and region'}")
        audio = r.content
    else:
        r = client.post(
            "https://texttospeech.googleapis.com/v1/text:synthesize",
            params={"key": req.api_key},
            json={
                "input": {"text": req.text},
                "voice": {"languageCode": req.language, "name": req.voice},
                "audioConfig": {"audioEncoding": "MP3", "speakingRate": req.rate},
            },
        )
        if r.status_code >= 400:
            raise ProviderError(f"Google Text-to-Speech error {r.status_code}: {r.text[:200]}")
        audio = base64.b64decode(r.json().get("audioContent", ""))
    if not audio:
        raise ProviderError("The voice service returned no audio")
    return VoiceResult(
        provider=req.provider, voice=req.voice, audio_base64=base64.b64encode(audio).decode(), bytes=len(audio)
    )


class AvatarRequest(BaseModel):
    api_key: str = Field(min_length=1)
    avatar_id: str | None = None


class AvatarOption(BaseModel):
    avatar_id: str
    name: str
    gender: str | None = None
    preview_image_url: str | None = None


class AvatarResult(BaseModel):
    connected: bool
    total: int
    selected_found: bool | None = None
    avatars: list[AvatarOption]


def heygen_avatars(req: AvatarRequest, client: httpx.Client | None = None) -> AvatarResult:
    client = client or httpx.Client(timeout=30)
    r = client.get(
        "https://api.heygen.com/v2/avatars", headers={"X-Api-Key": req.api_key, "Accept": "application/json"}
    )
    if r.status_code >= 400:
        raise ProviderError(f"HeyGen error {r.status_code}: check the API key")
    raw = (r.json().get("data") or {}).get("avatars") or []
    avatars = [
        AvatarOption(
            avatar_id=a.get("avatar_id", ""),
            name=a.get("avatar_name") or a.get("avatar_id", ""),
            gender=a.get("gender"),
            preview_image_url=a.get("preview_image_url"),
        )
        for a in raw
        if a.get("avatar_id")
    ]
    found = None if not req.avatar_id else any(a.avatar_id == req.avatar_id for a in avatars)
    return AvatarResult(connected=True, total=len(avatars), selected_found=found, avatars=avatars[:200])
