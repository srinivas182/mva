"""Voice providers with mocked HTTP (Sprint 27: Sarvam first; no avatar providers)."""

import base64
import json

import httpx
import pytest

from app.media_providers import DEFAULT_VOICES, ProviderError, VoiceRequest, synthesise


def client(handler) -> httpx.Client:
    return httpx.Client(transport=httpx.MockTransport(handler))


def test_azure_sends_ssml_to_the_region_endpoint() -> None:
    seen = {}

    def handler(request: httpx.Request) -> httpx.Response:
        seen["url"], seen["body"], seen["key"] = (
            str(request.url),
            request.content.decode(),
            request.headers["Ocp-Apim-Subscription-Key"],
        )
        return httpx.Response(200, content=b"ID3mp3")

    r = synthesise(
        VoiceRequest(
            provider="azure",
            api_key="k",
            region="centralindia",
            voice="en-IN-NeerjaNeural",
            text="Light bends <here> & there",
            rate=0.9,
        ),
        client(handler),
    )
    assert seen["url"] == "https://centralindia.tts.speech.microsoft.com/cognitiveservices/v1"
    assert (
        'name="en-IN-NeerjaNeural"' in seen["body"]
        and "&lt;here&gt; &amp; there" in seen["body"]
        and 'rate="-10%"' in seen["body"]
    )
    assert seen["key"] == "k" and base64.b64decode(r.audio_base64) == b"ID3mp3"


def test_google_decodes_audio_content() -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        body = json.loads(request.content)
        assert request.url.params["key"] == "g" and body["voice"] == {
            "languageCode": "en-IN",
            "name": "en-IN-Neural2-A",
        }
        return httpx.Response(200, json={"audioContent": base64.b64encode(b"mp3").decode()})

    r = synthesise(VoiceRequest(provider="google", api_key="g", voice="en-IN-Neural2-A", text="Hello"), client(handler))
    assert r.bytes == 3


def test_voice_errors_are_clear() -> None:
    with pytest.raises(ProviderError, match="region"):
        synthesise(
            VoiceRequest(provider="azure", api_key="k", voice="v", text="t"), client(lambda r: httpx.Response(200))
        )
    with pytest.raises(ProviderError, match="401"):
        synthesise(
            VoiceRequest(provider="google", api_key="bad", voice="v", text="t"),
            client(lambda r: httpx.Response(401, text="denied")),
        )


def test_sarvam_speaks_kannada_with_the_chosen_model_and_voice() -> None:
    mp3 = b"ID3-sarvam-audio"

    def handler(request: httpx.Request) -> httpx.Response:
        assert str(request.url) == "https://api.sarvam.ai/text-to-speech"
        assert request.headers["api-subscription-key"] == "sk"
        body = json.loads(request.content)
        assert body == {
            "text": "ಬೆಳಕು ಮಸೂರದ ಮೂಲಕ ಬಾಗುತ್ತದೆ.",
            "language_code": "kn-IN",
            "model": "bulbul:v4-flash",
            "speaker": "shreya",
            "pace": 0.95,
            "speech_sample_rate": 24000,
            "output_audio_codec": "mp3",
        }
        return httpx.Response(200, json={"request_id": "r1", "audios": [base64.b64encode(mp3).decode()]})

    r = synthesise(
        VoiceRequest(
            provider="sarvam",
            api_key="sk",
            voice="shreya",
            text="ಬೆಳಕು ಮಸೂರದ ಮೂಲಕ ಬಾಗುತ್ತದೆ.",
            rate=0.95,
            language="kn-IN",
            model="bulbul:v4-flash",
        ),
        client(handler),
    )
    assert base64.b64decode(r.audio_base64) == mp3 and r.provider == "sarvam"


def test_sarvam_defaults_to_bulbul_v3_and_reports_errors() -> None:
    seen = {}

    def ok(request: httpx.Request) -> httpx.Response:
        seen.update(json.loads(request.content))
        return httpx.Response(200, json={"audios": [base64.b64encode(b"x").decode()]})

    synthesise(VoiceRequest(provider="sarvam", api_key="sk", voice="", text="Hello", model="unknown"), client(ok))
    assert seen["model"] == "bulbul:v3" and seen["speaker"] == "shubh" and seen["language_code"] == "en-IN"
    with pytest.raises(ProviderError, match="Sarvam error 403"):
        synthesise(
            VoiceRequest(provider="sarvam", api_key="bad", voice="shubh", text="Hello"),
            client(lambda r: httpx.Response(403, text="invalid key")),
        )
    with pytest.raises(ProviderError, match="no audio"):
        synthesise(
            VoiceRequest(provider="sarvam", api_key="sk", voice="shubh", text="Hello"),
            client(lambda r: httpx.Response(200, json={"audios": []})),
        )
    assert list(DEFAULT_VOICES)[0] == "sarvam"
