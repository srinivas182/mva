from app.translate import TranslateRequest, keeps_placeholders, translate


class Offline:
    offline = True


def test_placeholders_numbers_and_formulas_must_survive():
    assert keeps_placeholders("Step {n} of {total}", "{total}ರಲ್ಲಿ {n}ನೇ ಹಂತ")
    assert not keeps_placeholders("Step {n} of {total}", "ಹಂತ")
    assert keeps_placeholders("f = 20 cm", "f = 20 cm ನಾಭಿ ದೂರ")
    assert not keeps_placeholders("f = 20 cm", "f = 2 cm")


def test_offline_returns_nothing_translated():
    r = translate(Offline(), TranslateRequest(language="te", texts={"a": "Today"}))
    assert r.offline and r.texts == {}


def test_kannada_sentences_split_and_voice_language():
    from app.media import split_sentences
    from app.media_providers import VoiceRequest

    assert split_sentences("ಬೆಳಕು ಬಾಗುತ್ತದೆ. ಇದನ್ನು ವಕ್ರೀಭವನ ಎನ್ನುತ್ತಾರೆ.") == ["ಬೆಳಕು ಬಾಗುತ್ತದೆ.", "ಇದನ್ನು ವಕ್ರೀಭವನ ಎನ್ನುತ್ತಾರೆ."]
    assert (
        VoiceRequest(provider="azure", api_key="k", voice="kn-IN-SapnaNeural", text="ನಮಸ್ತೆ", language="kn-IN").language
        == "kn-IN"
    )
