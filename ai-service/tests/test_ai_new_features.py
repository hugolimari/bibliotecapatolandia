from datetime import datetime
from decimal import Decimal
from zoneinfo import ZoneInfo

from fastapi.testclient import TestClient
import pytest

from app.main import app
from app.services.chatbot import _closing_status_note
from app.services.chatbot_nlp import expand_keywords_for_sql
from app.services.predictor import predict_demand

client = TestClient(app)


def test_closing_status_note_reports_open_soon_and_closed() -> None:
    tz = ZoneInfo("America/La_Paz") if False else None
    tarifas = {"cierre_semana": "20:30", "cierre_sabado": "19:00"}

    # Lunes 21:00 -> ya cerró
    nota_cerrado = _closing_status_note(tarifas, now_override=datetime(2026, 12, 21, 21, 0, tzinfo=tz))
    assert "cerró" in nota_cerrado.lower()
    assert "20:30" in nota_cerrado

    # Lunes 20:00 -> faltan 30 min
    nota_pronto = _closing_status_note(tarifas, now_override=datetime(2026, 12, 21, 20, 0, tzinfo=tz))
    assert "30 min" in nota_pronto

    # Sábado 10:00 -> abierto hasta 19:00
    nota_sab = _closing_status_note(tarifas, now_override=datetime(2026, 12, 12, 10, 0, tzinfo=tz))
    assert "19:00" in nota_sab

    # Domingo -> sin horario regular
    nota_dom = _closing_status_note(tarifas, now_override=datetime(2026, 12, 13, 11, 0, tzinfo=tz))
    assert "domingo" in nota_dom.lower()

    # Horario dinámico 24h desde BD -> abierto todo el día incluso de noche
    horarios_24h = [
        {"dia_semana": d, "abierto": True, "abierto_todo_el_dia": True, "hora_apertura": "00:00", "hora_cierre": "23:59"}
        for d in range(1, 8)
    ]
    nota_24h = _closing_status_note(tarifas, now_override=datetime(2026, 12, 21, 22, 30, tzinfo=tz), horarios=horarios_24h)
    assert "24 h" in nota_24h.lower()


def test_expand_keywords_incluye_conceptos_semanticos() -> None:
    _, expanded = expand_keywords_for_sql(["ahorrar", "suspenso"])
    assert "finanzas" in expanded
    assert "misterio" in expanded


def test_predictor_devuelve_intervalo_y_cold_start(monkeypatch: pytest.MonkeyPatch) -> None:
    libros = [
        {"id": 1, "titulo": "Clean Code", "categoria": "Programación", "precio_venta": Decimal("180.00")},
        {"id": 2, "titulo": "Nuevo sin ventas", "categoria": "Programación", "precio_venta": Decimal("160.00")},
    ]
    ventas = [
        {"libro_id": 1, "mes": "2026-07", "unidades": 6},
        {"libro_id": 1, "mes": "2026-08", "unidades": 8},
        {"libro_id": 1, "mes": "2026-09", "unidades": 7},
        {"libro_id": 1, "mes": "2026-10", "unidades": 9},
        {"libro_id": 1, "mes": "2026-11", "unidades": 8},
    ]

    monkeypatch.setattr("app.services.predictor._load_libros", lambda: libros)
    monkeypatch.setattr("app.services.predictor._load_monthly_sales", lambda: ventas)

    preds = predict_demand("2027-01")
    assert len(preds) == 2
    by_id = {p["libro_id"]: p for p in preds}

    assert by_id[1]["rango_bajo"] <= by_id[1]["demanda_estimada"] <= by_id[1]["rango_alto"]
    assert by_id[2]["demanda_estimada"] >= 0
    assert by_id[2]["rango_bajo"] <= by_id[2]["demanda_estimada"] <= by_id[2]["rango_alto"]
    assert by_id[2]["confianza"] < by_id[1]["confianza"]


def test_recommendations_together_usa_cocompra_y_fallback_categoria(monkeypatch: pytest.MonkeyPatch) -> None:
    def fake_fetch(sql: str, params=None):
        if "FROM detalle_ventas" in sql:
            return [
                {"venta_id": 1, "libro_id": 1},
                {"venta_id": 1, "libro_id": 2},
                {"venta_id": 2, "libro_id": 1},
                {"venta_id": 2, "libro_id": 2},
                {"venta_id": 3, "libro_id": 1},
            ]
        return [
            {
                "id": 1, "isbn": "111", "titulo": "Clean Code", "autor": "Martin",
                "categoria": "Programación", "precio_venta": Decimal("180.00"),
                "stock_venta": 10, "stock_sala": 2, "portada_url": None,
            },
            {
                "id": 2, "isbn": "222", "titulo": "Pragmatic Programmer", "autor": "Hunt",
                "categoria": "Programación", "precio_venta": Decimal("170.00"),
                "stock_venta": 8, "stock_sala": 2, "portada_url": None,
            },
            {
                "id": 3, "isbn": "333", "titulo": "Patrones de Diseño", "autor": "Gamma",
                "categoria": "Programación", "precio_venta": Decimal("190.00"),
                "stock_venta": 5, "stock_sala": 1, "portada_url": None,
            },
        ]

    monkeypatch.setattr("app.services.recommendations.fetch_all_dicts", fake_fetch)

    res = client.post("/recommendations/together", json={"libro_ids": [1], "limit": 2})
    assert res.status_code == 200
    body = res.json()
    assert len(body) == 2
    assert body[0]["id"] == 2
    assert body[0]["origen"] == "co_compra"
    assert body[0]["co_compras"] == 2
    assert body[1]["id"] == 3
    assert body[1]["origen"] == "categoria_similar"


def test_insights_anomalias_y_copiloto(monkeypatch: pytest.MonkeyPatch) -> None:
    def fake_fetch(sql: str, params=None):
        if "FROM cajas c" in sql:
            return [
                {
                    "id": 10, "empleado_id": 2, "empleado_nombre": "Mateo",
                    "fecha_apertura": "2026-12-20T08:00:00Z", "fecha_cierre": "2026-12-20T14:00:00Z",
                    "monto_inicial": Decimal("100.00"), "monto_esperado": Decimal("300.00"),
                    "monto_final_declarado": Decimal("240.00"), "abierta": False,
                    "fuera_de_turno": True, "observacion_apertura": "Reemplazo",
                },
                {
                    "id": 11, "empleado_id": 2, "empleado_nombre": "Mateo",
                    "fecha_apertura": "2026-12-21T08:00:00Z", "fecha_cierre": "2026-12-21T14:00:00Z",
                    "monto_inicial": Decimal("100.00"), "monto_esperado": Decimal("200.00"),
                    "monto_final_declarado": Decimal("200.00"), "abierta": False,
                    "fuera_de_turno": True, "observacion_apertura": "Reemplazo",
                },
            ]
        if "FROM movimientos_caja" in sql:
            return []
        if "HAVING COALESCE" in sql:
            return [
                {
                    "id": 5, "titulo": "Libro Estancado", "autor": "Autor",
                    "categoria": "Historia", "precio_venta": Decimal("90.00"),
                    "stock_venta": 12, "stock_sala": 0, "ventas_recientes": 0,
                }
            ]
        if "GROUP BY tipo, estado" in sql:
            return [
                {"tipo": "por_dia", "estado": "activo", "total": 4, "ingreso": Decimal("60.00")},
                {"tipo": "por_hora", "estado": "cancelado", "total": 2, "ingreso": Decimal("10.00")},
            ]
        if "EXTRACT(HOUR" in sql:
            return [{"hora": 16, "entradas": 5}]
        if "GROUP BY metodo_pago" in sql:
            return [{"metodo_pago": "qr", "ventas": 8, "monto": Decimal("950.00")}]
        return [{"total_actual": Decimal("1200.00"), "cant_actual": 10, "total_previo": Decimal("1000.00"), "cant_previo": 8}]

    monkeypatch.setattr("app.services.insights.fetch_all_dicts", fake_fetch)

    res_anom = client.get("/insights/anomalias")
    assert res_anom.status_code == 200
    body = res_anom.json()
    assert body["resumen"]["total_alertas"] >= 2
    assert body["resumen"]["total_stock_muerto"] == 1
    assert body["afluencia_sala"]["horas_pico"][0]["hora"] == "16:00"

    res_cop = client.post("/insights/copiloto", json={"pregunta": "¿Cuánto entró por QR?"})
    assert res_cop.status_code == 200
    assert "950.00 Bs" in res_cop.json()["respuesta"]

    res_resumen = client.post("/insights/copiloto", json={"pregunta": "Resumen de ventas"})
    assert res_resumen.status_code == 200
    assert "+20.0%" in res_resumen.json()["respuesta"]


def test_sugerir_libro_devuelve_categoria_precio_y_sinopsis_limpia(monkeypatch: pytest.MonkeyPatch) -> None:
    catalogo = [
        {
            "id": 1, "titulo": "Código Limpio", "autor": "Robert C. Martin",
            "categoria": "Programación", "descripcion": "Manual de software ágil, SOLID y refactorización.",
            "precio_venta": Decimal("180.00"),
        },
        {
            "id": 2, "titulo": "Patrones de Diseño", "autor": "Erich Gamma",
            "categoria": "Programación", "descripcion": "Arquitectura de software reutilizable y modular.",
            "precio_venta": Decimal("200.00"),
        },
        {
            "id": 3, "titulo": "Cien Años de Soledad", "autor": "Gabriel García Márquez",
            "categoria": "Literatura", "descripcion": "Realismo mágico latinoamericano en Macondo.",
            "precio_venta": Decimal("95.00"),
        },
    ]
    monkeypatch.setattr("app.services.insights.fetch_all_dicts", lambda sql, params=None: catalogo)

    res = client.post(
        "/libros/sugerir",
        json={
            "titulo": "Arquitectura Limpia de Software",
            "autor": "Robert C. Martin",
            "descripcion": "<p>Guía   de principios SOLID   y diseño modular.</p>",
        },
    )
    assert res.status_code == 200
    body = res.json()
    assert body["categoria_sugerida"] == "Programación"
    assert body["precio_sugerido"] == "190.00"
    assert "<p>" not in body["sinopsis_limpia"]
