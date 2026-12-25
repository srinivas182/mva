from fastapi.testclient import TestClient

from app.main import app


def test_offline_past_solution_ends_with_the_key():
    client = TestClient(app)
    r = client.post(
        "/v1/past/solve",
        json={
            "exam": "JEE Main",
            "subject": "Mathematics",
            "stem": "Sum of roots of x^2 - 5x + 6 = 0 is",
            "answer": "5",
            "concept": "Vieta",
        },
    )
    assert r.status_code == 200
    body = r.json()
    assert body["agrees_with_key"] is True
    assert body["steps"][-1].endswith("5")
    assert 3 <= len(body["steps"]) <= 7
