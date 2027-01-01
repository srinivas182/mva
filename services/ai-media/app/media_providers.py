"""Voice (text-to-speech) providers chosen by HQ.

Sprint 27: Sarvam (Bulbul) is the first choice for native Indian English and Kannada voices;
Azure AI Speech and Google Cloud Text-to-Speech stay as alternatives for a blind listening test.
There are no avatar presenters (decided 25 Dec 2026; HeyGen removed in Sprint 27).
Credentials are sent by the backend with each request (they live encrypted in the backend's
settings), so switching provider needs no change here.
"""

from __future__ import annotations

import base64
from typing import Literal
from xml.sax.saxutils import escape

import httpx
from pydantic import BaseModel, Field

VoiceProvider = Literal["sarvam", "azure", "google"]

SARVAM_TTS = "https://api.sarvam.ai/text-to-speech"
SARVAM_MODELS = ("bulbul:v3", "bulbul:v4-flash")

DEFAULT_VOICES: dict[str, list[str]] = {
    # Bulbul voices that speak both Indian English and Kannada (HQ can type any other Sarvam voice).
    "sarvam": ["shubh", "shreya", "manan", "ishita"],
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
    model: str | None = Field(None, description="Sarvam model: bulbul:v3 (default) or bulbul:v4-flash")


class VoiceResult(BaseModel):
    provider: str
    voice: str
    mime: str = "audio/mpeg"
    audio_base64: str
    bytes: int


def synthesise(req: VoiceRequest, client: httpx.Client | None = None) -> VoiceResult:
    client = client or httpx.Client(timeout=60)
    if req.provider == "sarvam":
        model = req.model if req.model in SARVAM_MODELS else "bulbul:v3"
        r = client.post(
            SARVAM_TTS,
            headers={"api-subscription-key": req.api_key, "Content-Type": "application/json"},
            json={
                "text": req.text,
                "language_code": req.language,
                "model": model,
                "speaker": req.voice or "shubh",
                "pace": req.rate,
                "speech_sample_rate": 24000,
                "output_audio_codec": "mp3",
            },
        )
        if r.status_code >= 400:
            raise ProviderError(f"Sarvam error {r.status_code}: {r.text[:200] or 'check the API key'}")
        audios = r.json().get("audios") or []
        audio = base64.b64decode(audios[0]) if audios else b""
        return _result(req, audio, "audio/mpeg")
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
    return _result(req, audio, "audio/mpeg")


def _result(req: VoiceRequest, audio: bytes, mime: str) -> VoiceResult:
    if not audio:
        raise ProviderError("The voice service returned no audio")
    return VoiceResult(
        provider=req.provider,
        voice=req.voice,
        mime=mime,
        audio_base64=base64.b64encode(audio).decode(),
        bytes=len(audio),
    )
