from decimal import Decimal

from fastapi.testclient import TestClient
import httpx
import pytest

from datetime import timedelta

from app.config import settings
from app.db import fetch_all_dicts
from app.main import app
from app.services.predictor import _resolve_timezone, resolve_target_period

client = TestClient(app)


def test_healthcheck() -> None:
    response = client.get("/health")
    assert response.status_code == 200
    assert response.json() == {"status": "ok", "service": "ai-service"}


def test_db_rejects_non_select_queries() -> None:
    with pytest.raises(ValueError):
        fetch_all_dicts("DELETE FROM libros WHERE id = %s", (1,))


def test_predict_returns_valid_non_negative_demand_and_bounded_confidence(monkeypatch: pytest.MonkeyPatch) -> None:
    sample_libros = [
        {"id": 1, "titulo": "Código Limpio", "categoria": "Programación", "precio_venta": Decimal("185.00")},
        {"id": 2, "titulo": "Pedro Páramo", "categoria": "Literatura", "precio_venta": Decimal("80.00")},
        {"id": 3, "titulo": "Libro Sin Ventas", "categoria": "Programación", "precio_venta": Decimal("120.00")},
    ]
    sample_sales = [
        {"libro_id": 1, "mes": "2026-07", "unidades": 4},
        {"libro_id": 1, "mes": "2026-08", "unidades": 6},
        {"libro_id": 1, "mes": "2026-10", "unidades": 5},
        {"libro_id": 1, "mes": "2026-11", "unidades": 8},
        {"libro_id": 2, "mes": "2026-07", "unidades": 2},
        {"libro_id": 2, "mes": "2026-09", "unidades": 1},
        {"libro_id": 2, "mes": "2026-11", "unidades": 3},
    ]

    def fake_fetch(sql: str, params=None):
        if "FROM libros" in sql:
            return sample_libros
        return sample_sales

    monkeypatch.setattr("app.services.predictor.fetch_all_dicts", fake_fetch)

    response = client.post("/predict", json={"periodo_objetivo": "2027-01"})
    assert response.status_code == 200

    data = response.json()
    assert len(data) == 3

    for item in data:
        assert item["periodo"] == "2027-01"
        assert isinstance(item["demanda_estimada"], int)
        assert item["demanda_estimada"] >= 0
        assert 50.0 <= item["confianza"] <= 98.0


def test_predict_rejects_invalid_period() -> None:
    response = client.post("/predict", json={"periodo_objetivo": "2027-13"})
    assert response.status_code == 422


def test_chat_deterministic_fallback_without_api_key(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(settings, "llm_api_key", "")

    sample_books = [
        {
            "id": 1,
            "titulo": "Código Limpio (Clean Code)",
            "autor": "Robert C. Martin",
            "categoria": "Programación",
            "descripcion": "Buenas prácticas de programación.",
            "precio_venta": Decimal("185.00"),
            "stock_venta": 14,
            "stock_sala": 4,
        }
    ]

    def fake_fetch(sql: str, params=None):
        assert "ILIKE" in sql
        return sample_books

    monkeypatch.setattr("app.services.chatbot.fetch_all_dicts", fake_fetch)

    response = client.post(
        "/chat",
        json={
            "mensaje": "¿Tienen libros de programación y cuánto cuesta el pase por hora?",
            "tarifas": {"por_hora": "10.00", "por_dia": "35.00", "mensual": "200.00"},
        },
    )
    assert response.status_code == 200
    body = response.json()

    assert "Código Limpio (Clean Code)" in body["respuesta"]
    assert "185.00 Bs" in body["respuesta"]
    assert "10.00 Bs" in body["respuesta"]
    assert "35.00 Bs" in body["respuesta"]
    assert "200.00 Bs" in body["respuesta"]

    assert len(body["libros_recomendados"]) == 1
    assert body["libros_recomendados"][0] == {
        "id": 1,
        "titulo": "Código Limpio (Clean Code)",
        "autor": "Robert C. Martin",
        "precio_venta": "185.00",
        "stock_venta": 14,
        "stock_sala": 4,
    }


def test_chat_falls_back_on_llm_timeout(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(settings, "llm_api_key", "fake-key-for-timeout-test")

    def fake_fetch(sql: str, params=None):
        return [
            {
                "id": 5,
                "titulo": "1984",
                "autor": "George Orwell",
                "categoria": "Literatura",
                "descripcion": "Novela distópica.",
                "precio_venta": Decimal("95.00"),
                "stock_venta": 6,
                "stock_sala": 2,
            }
        ]

    class TimeoutClient:
        def __init__(self, *args, **kwargs):
            pass

        def __enter__(self):
            return self

        def __exit__(self, exc_type, exc, tb):
            return False

        def post(self, *args, **kwargs):
            raise httpx.ReadTimeout("Timed out")

    monkeypatch.setattr("app.services.chatbot.fetch_all_dicts", fake_fetch)
    monkeypatch.setattr("app.services.chatbot.httpx.Client", TimeoutClient)

    response = client.post("/chat", json={"mensaje": "Busco 1984"})
    assert response.status_code == 200
    body = response.json()
    assert "1984" in body["respuesta"]
    assert "95.00 Bs" in body["respuesta"]
    assert body["libros_recomendados"][0]["stock_venta"] == 6
    assert body["libros_recomendados"][0]["stock_sala"] == 2


def test_chat_normalizes_enie_and_filters_sala_for_stopwords_query(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(settings, "llm_api_key", "")
    captured_queries: list[tuple[str, tuple | None]] = []

    def fake_fetch(sql: str, params=None):
        captured_queries.append((sql, params))
        return [
            {
                "id": 4,
                "titulo": "Diseño de Aplicaciones Intensivas en Datos",
                "autor": "Martin Kleppmann",
                "categoria": "Programación",
                "descripcion": "Bases de datos.",
                "precio_venta": Decimal("225.00"),
                "stock_venta": 9,
                "stock_sala": 3,
            }
        ]

    monkeypatch.setattr("app.services.chatbot.fetch_all_dicts", fake_fetch)

    res_enie = client.post("/chat", json={"mensaje": "Busco libros de diseño"})
    assert res_enie.status_code == 200
    sql_enie, params_enie = captured_queries[0]
    assert "áéíóúüñ" in sql_enie
    assert "aeiouun" in sql_enie
    assert "%diseno%" in params_enie

    res_sala = client.post("/chat", json={"mensaje": "Libros disponibles en sala"})
    assert res_sala.status_code == 200
    sql_sala, _ = captured_queries[1]
    assert "WHERE stock_sala > 0" in sql_sala


def test_resolve_timezone_handles_la_paz_without_tzdata() -> None:
    tz = _resolve_timezone("America/La_Paz")
    assert tz is not None
    assert tz.utcoffset(None) == timedelta(hours=-4)

    period = resolve_target_period(None)
    assert len(period) == 7
    assert period[4] == "-"


def test_predict_excludes_partial_current_month_and_calibrates_confidence(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    sample_libros = [
        {"id": 1, "titulo": "Código Limpio", "categoria": "Programación", "precio_venta": Decimal("185.00")},
        {"id": 2, "titulo": "Rayuela", "categoria": "Literatura", "precio_venta": Decimal("110.00")},
        {"id": 3, "titulo": "Sin Historial", "categoria": "Literatura", "precio_venta": Decimal("90.00")},
    ]
    sample_sales = [
        {"libro_id": 1, "mes": "2026-06", "unidades": 8},
        {"libro_id": 1, "mes": "2026-07", "unidades": 9},
        {"libro_id": 1, "mes": "2026-08", "unidades": 10},
        {"libro_id": 1, "mes": "2026-09", "unidades": 10},
        {"libro_id": 1, "mes": "2026-10", "unidades": 11},
        {"libro_id": 1, "mes": "2026-11", "unidades": 12},
        # Mes en curso incompleto que no debe distorsionar la serie
        {"libro_id": 1, "mes": "2026-12", "unidades": 1},
        {"libro_id": 2, "mes": "2026-06", "unidades": 4},
        {"libro_id": 2, "mes": "2026-07", "unidades": 5},
        {"libro_id": 2, "mes": "2026-08", "unidades": 4},
        {"libro_id": 2, "mes": "2026-09", "unidades": 5},
        {"libro_id": 2, "mes": "2026-10", "unidades": 6},
        {"libro_id": 2, "mes": "2026-11", "unidades": 5},
        {"libro_id": 2, "mes": "2026-12", "unidades": 1},
    ]

    def fake_fetch(sql: str, params=None):
        if "FROM libros" in sql:
            return sample_libros
        return sample_sales

    monkeypatch.setattr("app.services.predictor.fetch_all_dicts", fake_fetch)
    monkeypatch.setattr("app.services.predictor._current_year_month", lambda: "2026-12")

    near_res = client.post("/predict", json={"periodo_objetivo": "2027-01"})
    far_res = client.post("/predict", json={"periodo_objetivo": "2028-06"})
    assert near_res.status_code == 200
    assert far_res.status_code == 200

    near_by_id = {item["libro_id"]: item for item in near_res.json()}
    far_by_id = {item["libro_id"]: item for item in far_res.json()}

    # Al excluir el mes parcial (1 unidad), la demanda de Código Limpio no colapsa
    assert near_by_id[1]["demanda_estimada"] >= 6
    # Un libro sin historial de ventas no debe tener mayor confianza que uno con serie sólida
    assert near_by_id[3]["confianza"] < near_by_id[1]["confianza"]
    assert near_by_id[3]["confianza"] <= 72.0
    # Un horizonte lejano (18+ meses) decae en confianza y permanece acotado sin explotar
    assert far_by_id[1]["confianza"] < near_by_id[1]["confianza"]
    assert far_by_id[1]["demanda_estimada"] <= 36


def test_internal_token_protects_predict_and_chat_when_configured(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setattr(settings, "internal_api_token", "super-secret-token")

    # /health permanece público
    assert client.get("/health").status_code == 200

    # Sin header -> 401
    assert client.post("/chat", json={"mensaje": "Hola"}).status_code == 401
    assert client.post("/predict", json={"periodo_objetivo": "2027-01"}).status_code == 401

    # Header incorrecto -> 401
    assert (
        client.post(
            "/chat",
            json={"mensaje": "Hola"},
            headers={"X-Internal-Token": "wrong-token"},
        ).status_code
        == 401
    )

    # Header correcto -> 200
    ok = client.post(
        "/chat",
        json={"mensaje": "Hola"},
        headers={"X-Internal-Token": "super-secret-token"},
    )
    assert ok.status_code == 200


def test_gemini_sends_api_key_in_header_not_query_string(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.setattr(settings, "llm_provider", "gemini")
    monkeypatch.setattr(settings, "llm_api_key", "gemini-secret-key")

    captured: dict[str, object] = {}

    class FakeResponse:
        def raise_for_status(self) -> None:
            return None

        def json(self) -> dict:
            return {
                "candidates": [
                    {"content": {"parts": [{"text": "Respuesta Gemini verificada."}]}}
                ]
            }

    class CaptureClient:
        def __init__(self, *args, **kwargs):
            pass

        def __enter__(self):
            return self

        def __exit__(self, exc_type, exc, tb):
            return False

        def post(self, url, **kwargs):
            captured["url"] = url
            captured["headers"] = kwargs.get("headers", {})
            return FakeResponse()

    monkeypatch.setattr(
        "app.services.chatbot.fetch_all_dicts",
        lambda sql, params=None: [
            {
                "id": 1,
                "titulo": "1984",
                "autor": "George Orwell",
                "categoria": "Literatura",
                "descripcion": "Novela distópica.",
                "precio_venta": Decimal("95.00"),
                "stock_venta": 6,
                "stock_sala": 2,
            }
        ],
    )
    monkeypatch.setattr("app.services.chatbot.httpx.Client", CaptureClient)

    res = client.post("/chat", json={"mensaje": "Busco 1984"})
    assert res.status_code == 200
    assert res.json()["respuesta"] == "Respuesta Gemini verificada."
    assert "?key=" not in str(captured["url"])
    assert captured["headers"] == {"x-goog-api-key": "gemini-secret-key"}
