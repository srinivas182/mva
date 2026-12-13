"""Voice and avatar providers with mocked HTTP."""

import base64
import json

import httpx
import pytest

from app.media_providers import AvatarRequest, ProviderError, VoiceRequest, heygen_avatars, synthesise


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


def test_heygen_lists_avatars_and_checks_selection() -> None:
    def handler(request: httpx.Request) -> httpx.Response:
        assert request.headers["X-Api-Key"] == "h"
        return httpx.Response(
            200,
            json={
                "data": {
                    "avatars": [
                        {
                            "avatar_id": "a1",
                            "avatar_name": "Teacher A",
                            "gender": "female",
                            "preview_image_url": "https://x/a1.png",
                        },
                        {"avatar_id": "a2", "avatar_name": "Teacher B"},
                    ]
                }
            },
        )

    r = heygen_avatars(AvatarRequest(api_key="h", avatar_id="a2"), client(handler))
    assert r.total == 2 and r.selected_found is True and r.avatars[0].gender == "female"
