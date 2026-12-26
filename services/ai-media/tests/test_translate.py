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
