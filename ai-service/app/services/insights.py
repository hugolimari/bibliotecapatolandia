from __future__ import annotations

from collections import Counter
from decimal import Decimal
import math
import re
from statistics import median
from typing import Any

import numpy as np
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.metrics.pairwise import cosine_similarity

from app.db import fetch_all_dicts
from app.services.chatbot_nlp import normalize_text


def _money(value: Any) -> str:
    try:
        return f"{Decimal(str(value or '0')):.2f}"
    except Exception:
        return "0.00"


def _to_float(value: Any) -> float:
    try:
        return float(value or 0.0)
    except Exception:
        return 0.0


def _detect_cash_anomalies() -> dict[str, Any]:
    cajas = fetch_all_dicts(
        """
        SELECT
            c.id,
            c.empleado_id,
            u.nombre AS empleado_nombre,
            c.fecha_apertura,
            c.fecha_cierre,
            c.monto_inicial,
            c.monto_esperado,
            c.monto_final_declarado,
            c.abierta,
            c.fuera_de_turno,
            c.observacion_apertura
        FROM cajas c
        LEFT JOIN users u ON u.id = c.empleado_id
        ORDER BY c.fecha_apertura DESC
        LIMIT 120
        """
    )

    alertas: list[dict[str, Any]] = []
    diffs: list[tuple[dict[str, Any], float]] = []
    fuera_turno_por_emp: Counter[str] = Counter()

    for caja in cajas:
        if caja.get("fuera_de_turno"):
            nombre = str(caja.get("empleado_nombre") or f"Usuario #{caja['empleado_id']}")
            fuera_turno_por_emp[nombre] += 1

        if not caja.get("abierta") and caja.get("monto_esperado") is not None and caja.get("monto_final_declarado") is not None:
            diff = _to_float(caja["monto_final_declarado"]) - _to_float(caja["monto_esperado"])
            diffs.append((caja, diff))

    # Detección por IQR / z-score robusto sobre diferencias absolutas de arqueo
    if len(diffs) >= 4:
        abs_diffs = np.array([abs(d) for _, d in diffs], dtype=float)
        q1, q3 = np.percentile(abs_diffs, [25, 75])
        iqr = float(q3 - q1)
        med = float(np.median(abs_diffs))
        umbral = max(25.0, float(q3 + 1.5 * iqr), med * 2.5)
    else:
        umbral = 25.0

    for caja, diff in diffs:
        if abs(diff) >= umbral:
            severidad = "alta" if abs(diff) >= umbral * 2 else "media"
            signo = "+" if diff > 0 else ""
            alertas.append(
                {
                    "tipo": "arqueo_atipico",
                    "severidad": severidad,
                    "titulo": f"Diferencia de arqueo en Caja #{caja['id']}",
                    "detalle": (
                        f"{caja.get('empleado_nombre') or 'Personal'}: diferencia de "
                        f"{signo}{diff:.2f} Bs (umbral estadístico: ±{umbral:.2f} Bs)."
                    ),
                    "valor": round(diff, 2),
                }
            )

    for nombre, cnt in fuera_turno_por_emp.items():
        if cnt >= 2:
            alertas.append(
                {
                    "tipo": "fuera_de_turno",
                    "severidad": "media" if cnt < 4 else "alta",
                    "titulo": f"Aperturas fuera de turno recurrentes ({nombre})",
                    "detalle": f"Registró {cnt} aperturas de caja fuera de su horario asignado en los últimos registros.",
                    "valor": cnt,
                }
            )

    # Egresos / ajustes manuales atípicos
    ajustes = fetch_all_dicts(
        """
        SELECT id, caja_id, tipo_movimiento, monto, descripcion, created_at
        FROM movimientos_caja
        WHERE origen_tipo = 'ajuste'
        ORDER BY created_at DESC
        LIMIT 80
        """
    )
    if len(ajustes) >= 4:
        montos = np.array([_to_float(a["monto"]) for a in ajustes], dtype=float)
        umbral_ajuste = max(100.0, float(np.mean(montos) + 2.0 * np.std(montos)))
    else:
        umbral_ajuste = 150.0

    for mov in ajustes[:25]:
        monto = _to_float(mov["monto"])
        if monto >= umbral_ajuste:
            alertas.append(
                {
                    "tipo": "ajuste_inusual",
                    "severidad": "media",
                    "titulo": f"{str(mov['tipo_movimiento']).capitalize()} manual elevado (Caja #{mov['caja_id']})",
                    "detalle": f"{monto:.2f} Bs — {mov.get('descripcion') or 'Sin descripción'}.",
                    "valor": round(monto, 2),
                }
            )

    return {
        "alertas_caja": alertas[:10],
        "cajas_analizadas": len(cajas),
    }


def _detect_dead_stock(days: int = 90) -> list[dict[str, Any]]:
    rows = fetch_all_dicts(
        """
        SELECT
            l.id,
            l.titulo,
            l.autor,
            l.categoria,
            l.precio_venta,
            l.stock_venta,
            l.stock_sala,
            COALESCE(SUM(CASE WHEN v.fecha >= NOW() - (%s || ' days')::interval THEN dv.cantidad ELSE 0 END), 0) AS ventas_recientes
        FROM libros l
        LEFT JOIN detalle_ventas dv ON dv.libro_id = l.id
        LEFT JOIN ventas v ON v.id = dv.venta_id
        WHERE l.stock_venta > 0
        GROUP BY l.id, l.titulo, l.autor, l.categoria, l.precio_venta, l.stock_venta, l.stock_sala
        HAVING COALESCE(SUM(CASE WHEN v.fecha >= NOW() - (%s || ' days')::interval THEN dv.cantidad ELSE 0 END), 0) = 0
        ORDER BY (l.stock_venta * l.precio_venta) DESC
        LIMIT 8
        """,
        (str(days), str(days)),
    )

    items: list[dict[str, Any]] = []
    for r in rows:
        stock_venta = int(r["stock_venta"])
        stock_sala = int(r["stock_sala"])
        valor_inmov = round(stock_venta * _to_float(r["precio_venta"]), 2)
        if stock_sala == 0 and stock_venta >= 2:
            accion = "Mover 1 ejemplar a sala de lectura y evaluar promoción"
        elif stock_venta >= 10:
            accion = "Evaluar descuento o combo con un título más vendido"
        else:
            accion = "Destacar en escaparate o sugerir en chatbot"
        items.append(
            {
                "id": int(r["id"]),
                "titulo": str(r["titulo"]),
                "autor": str(r["autor"]),
                "categoria": str(r["categoria"]),
                "stock_venta": stock_venta,
                "stock_sala": stock_sala,
                "precio_venta": _money(r["precio_venta"]),
                "valor_inmovilizado": f"{valor_inmov:.2f}",
                "dias_sin_ventas": days,
                "recomendacion": accion,
            }
        )
    return items


def _analyze_pases_and_traffic() -> dict[str, Any]:
    rows = fetch_all_dicts(
        """
        SELECT
            tipo,
            estado,
            COUNT(*) AS total,
            COALESCE(SUM(tarifa), 0) AS ingreso
        FROM pases_lectura
        GROUP BY tipo, estado
        """
    )

    total_pases = 0
    cancelados = 0
    por_tipo: dict[str, dict[str, Any]] = {}
    for r in rows:
        tipo = str(r["tipo"])
        estado = str(r["estado"])
        cnt = int(r["total"] or 0)
        ing = _to_float(r["ingreso"])
        total_pases += cnt
        if estado == "cancelado":
            cancelados += cnt
        bucket = por_tipo.setdefault(tipo, {"tipo": tipo, "cantidad": 0, "ingresos": 0.0})
        bucket["cantidad"] += cnt
        bucket["ingresos"] += ing

    horas_rows = fetch_all_dicts(
        """
        SELECT
            EXTRACT(HOUR FROM COALESCE(ultima_entrada_at, fecha_inicio_vigencia))::int AS hora,
            COUNT(*) AS entradas
        FROM pases_lectura
        WHERE COALESCE(ultima_entrada_at, fecha_inicio_vigencia) IS NOT NULL
        GROUP BY hora
        ORDER BY entradas DESC, hora ASC
        LIMIT 5
        """
    )

    horas_pico = [
        {"hora": f"{int(r['hora']):02d}:00", "entradas": int(r["entradas"])}
        for r in horas_rows
        if r.get("hora") is not None
    ]

    tasa_cancelacion = round((cancelados / total_pases) * 100.0, 1) if total_pases > 0 else 0.0
    alerta_cancelacion = None
    if total_pases >= 5 and tasa_cancelacion >= 15.0:
        alerta_cancelacion = {
            "tipo": "cancelaciones_pases",
            "severidad": "alta" if tasa_cancelacion >= 25.0 else "media",
            "titulo": "Tasa elevada de cancelación de pases",
            "detalle": f"{cancelados} de {total_pases} pases emitidos ({tasa_cancelacion}%) fueron cancelados.",
            "valor": tasa_cancelacion,
        }

    return {
        "total_pases": total_pases,
        "cancelados": cancelados,
        "tasa_cancelacion": tasa_cancelacion,
        "por_tipo": [
            {"tipo": v["tipo"], "cantidad": v["cantidad"], "ingresos": f"{v['ingresos']:.2f}"}
            for v in por_tipo.values()
        ],
        "horas_pico": horas_pico,
        "alerta_cancelacion": alerta_cancelacion,
    }


def analyze_anomalies() -> dict[str, Any]:
    """Consolida anomalías operativas, stock muerto y picos de afluencia de sala."""
    caja_info = _detect_cash_anomalies()
    dead_stock = _detect_dead_stock(days=90)
    pases_info = _analyze_pases_and_traffic()

    alertas = list(caja_info["alertas_caja"])
    if pases_info["alerta_cancelacion"] is not None:
        alertas.append(pases_info["alerta_cancelacion"])

    recomendacion_turno = None
    if pases_info["horas_pico"]:
        pico = pases_info["horas_pico"][0]
        recomendacion_turno = (
            f"Mayor afluencia registrada alrededor de las {pico['hora']} "
            f"({pico['entradas']} ingresos). Prioriza cobertura de caja en esa franja."
        )

    return {
        "alertas": alertas,
        "stock_muerto": dead_stock,
        "afluencia_sala": {
            "total_pases": pases_info["total_pases"],
            "tasa_cancelacion": pases_info["tasa_cancelacion"],
            "por_tipo": pases_info["por_tipo"],
            "horas_pico": pases_info["horas_pico"],
            "recomendacion_turno": recomendacion_turno,
        },
        "resumen": {
            "total_alertas": len(alertas),
            "total_stock_muerto": len(dead_stock),
            "cajas_analizadas": caja_info["cajas_analizadas"],
        },
    }


def answer_copilot(pregunta: str) -> dict[str, Any]:
    """
    Copiloto ejecutivo para gerencia basado en plantillas SQL estrictamente parametrizadas
    (sin SQL generado por LLM) sobre ventas, pagos, stock muerto, pases y anomalías de caja.
    """
    norm = normalize_text(pregunta)
    metricas: list[dict[str, str]] = []

    # 1. Métodos de pago
    if re.search(r"\b(metodo|pago|qr|efectivo|tarjeta|transferencia)\b", norm):
        rows = fetch_all_dicts(
            """
            SELECT metodo_pago, COUNT(*) AS ventas, COALESCE(SUM(total), 0) AS monto
            FROM ventas
            WHERE fecha >= DATE_TRUNC('month', NOW()) - INTERVAL '30 days'
            GROUP BY metodo_pago
            ORDER BY monto DESC
            """
        )
        if not rows:
            return {"respuesta": "No hay ventas registradas en los últimos 30 días para desglosar métodos de pago.", "metricas": [], "sugerencias": ["Resumen de ventas", "Stock muerto"]}
        total = sum(_to_float(r["monto"]) for r in rows) or 1.0
        lineas = []
        for r in rows:
            pct = (_to_float(r["monto"]) / total) * 100.0
            metodo = str(r["metodo_pago"]).capitalize()
            lineas.append(f"- {metodo}: {_money(r['monto'])} Bs ({int(r['ventas'])} ventas, {pct:.1f}%)")
            metricas.append({"etiqueta": metodo, "valor": f"{_money(r['monto'])} Bs"})
        return {
            "respuesta": "Distribución de ventas por método de pago (últimos 30 días):\n" + "\n".join(lineas),
            "metricas": metricas[:4],
            "sugerencias": ["Resumen de ventas vs mes anterior", "¿Qué categorías vendieron más?", "Anomalías de caja"],
        }

    # 2. Stock muerto / sin rotación
    if re.search(r"\b(muerto|rotacion|sin\s+vent|estancad|no\s+se\s+vend)\b", norm):
        dead = _detect_dead_stock(days=90)
        if not dead:
            return {
                "respuesta": "Excelente: no se detectaron libros con stock de venta sin rotación en los últimos 90 días.",
                "metricas": [{"etiqueta": "Stock muerto", "valor": "0 títulos"}],
                "sugerencias": ["Resumen de ventas vs mes anterior", "Afluencia de sala", "Anomalías de caja"],
            }
        total_inmov = sum(_to_float(d["valor_inmovilizado"]) for d in dead)
        lineas = [
            f"- {d['titulo']} ({d['stock_venta']} unid., {_money(d['valor_inmovilizado'])} Bs) → {d['recomendacion']}"
            for d in dead[:5]
        ]
        return {
            "respuesta": (
                f"Se encontraron {len(dead)} títulos con stock de venta sin movimiento en 90 días "
                f"(capital inmovilizado aprox.: {total_inmov:.2f} Bs):\n" + "\n".join(lineas)
            ),
            "metricas": [
                {"etiqueta": "Títulos afectados", "valor": str(len(dead))},
                {"etiqueta": "Capital inmovilizado", "valor": f"{total_inmov:.2f} Bs"},
            ],
            "sugerencias": ["¿Qué categorías vendieron más?", "Resumen de ventas vs mes anterior", "Anomalías de caja"],
        }

    # 3. Anomalías de caja / arqueos / fuera de turno
    if re.search(r"\b(anomal|arqueo|diferencia|caja|fuera\s+de\s+turno|cancelacion)\b", norm):
        data = analyze_anomalies()
        alertas = data["alertas"]
        if not alertas:
            return {
                "respuesta": f"Sin anomalías críticas tras analizar {data['resumen']['cajas_analizadas']} registros de caja y los pases emitidos.",
                "metricas": [{"etiqueta": "Alertas", "valor": "0"}],
                "sugerencias": ["Stock muerto", "Afluencia de sala", "Ingresos por método de pago"],
            }
        lineas = [f"- [{a['severidad'].upper()}] {a['titulo']}: {a['detalle']}" for a in alertas[:5]]
        return {
            "respuesta": f"Se detectaron {len(alertas)} alertas operativas relevantes:\n" + "\n".join(lineas),
            "metricas": [
                {"etiqueta": "Alertas activas", "valor": str(len(alertas))},
                {"etiqueta": "Cajas revisadas", "valor": str(data["resumen"]["cajas_analizadas"])},
            ],
            "sugerencias": ["Ingresos por método de pago", "Stock muerto", "Afluencia de sala"],
        }

    # 4. Afluencia de sala / pases
    if re.search(r"\b(sala|pase|afluencia|hora\s+pico|turno|lectores)\b", norm):
        pases = _analyze_pases_and_traffic()
        etiquetas = {"por_hora": "Por hora", "por_dia": "Hasta el cierre", "mensual": "Mensual"}
        partes = [
            f"- {etiquetas.get(item['tipo'], item['tipo'])}: {item['cantidad']} pases ({item['ingresos']} Bs)"
            for item in pases["por_tipo"]
        ]
        pico_txt = ""
        if pases["horas_pico"]:
            p = pases["horas_pico"][0]
            pico_txt = f"\nFranja pico de ingreso: {p['hora']} ({p['entradas']} entradas)."
            metricas.append({"etiqueta": "Hora pico", "valor": p["hora"]})
        metricas.insert(0, {"etiqueta": "Total pases", "valor": str(pases["total_pases"])})
        return {
            "respuesta": (
                "Resumen histórico de sala de lectura:\n"
                + ("\n".join(partes) if partes else "- Aún no hay pases registrados.")
                + pico_txt
            ),
            "metricas": metricas,
            "sugerencias": ["Anomalías de caja", "Ingresos por método de pago", "Resumen de ventas vs mes anterior"],
        }

    # 5. Categorías con mejor/peor desempeño
    if re.search(r"\b(categoria|categorias|genero|generos|bajo|subio)\b", norm):
        rows = fetch_all_dicts(
            """
            SELECT
                l.categoria,
                COALESCE(SUM(CASE WHEN v.fecha >= DATE_TRUNC('month', NOW()) THEN dv.subtotal ELSE 0 END), 0) AS actual,
                COALESCE(SUM(CASE WHEN v.fecha >= DATE_TRUNC('month', NOW()) - INTERVAL '1 month'
                                  AND v.fecha < DATE_TRUNC('month', NOW()) THEN dv.subtotal ELSE 0 END), 0) AS previo
            FROM libros l
            LEFT JOIN detalle_ventas dv ON dv.libro_id = l.id
            LEFT JOIN ventas v ON v.id = dv.venta_id
            GROUP BY l.categoria
            ORDER BY actual DESC, previo DESC
            """
        )
        lineas = []
        for r in rows:
            act = _to_float(r["actual"])
            prev = _to_float(r["previo"])
            if prev > 0:
                var = ((act - prev) / prev) * 100.0
                var_txt = f"{'+' if var >= 0 else ''}{var:.1f}% vs mes previo"
            else:
                var_txt = "sin base mes previo"
            lineas.append(f"- {r['categoria']}: {act:.2f} Bs ({var_txt})")
        return {
            "respuesta": "Desempeño por categoría (mes actual vs mes anterior):\n" + "\n".join(lineas),
            "metricas": [{"etiqueta": str(r["categoria"]), "valor": f"{_money(r['actual'])} Bs"} for r in rows[:4]],
            "sugerencias": ["Ingresos por método de pago", "Stock muerto", "Anomalías de caja"],
        }

    # 6. Resumen general de ventas vs mes anterior (default)
    resumen = fetch_all_dicts(
        """
        SELECT
            COALESCE(SUM(CASE WHEN fecha >= DATE_TRUNC('month', NOW()) THEN total ELSE 0 END), 0) AS total_actual,
            COUNT(CASE WHEN fecha >= DATE_TRUNC('month', NOW()) THEN 1 END) AS cant_actual,
            COALESCE(SUM(CASE WHEN fecha >= DATE_TRUNC('month', NOW()) - INTERVAL '1 month'
                              AND fecha < DATE_TRUNC('month', NOW()) THEN total ELSE 0 END), 0) AS total_previo,
            COUNT(CASE WHEN fecha >= DATE_TRUNC('month', NOW()) - INTERVAL '1 month'
                       AND fecha < DATE_TRUNC('month', NOW()) THEN 1 END) AS cant_previo
        FROM ventas
        """
    )
    row = resumen[0] if resumen else {"total_actual": 0, "cant_actual": 0, "total_previo": 0, "cant_previo": 0}
    act = _to_float(row["total_actual"])
    prev = _to_float(row["total_previo"])
    cant_act = int(row["cant_actual"] or 0)
    ticket_prom = (act / cant_act) if cant_act > 0 else 0.0
    if prev > 0:
        var = ((act - prev) / prev) * 100.0
        comp_txt = f"({'+' if var >= 0 else ''}{var:.1f}% respecto al mes anterior: {prev:.2f} Bs)."
    else:
        comp_txt = "(sin ventas registradas en el mes previo para comparar)."

    return {
        "respuesta": (
            f"Resumen ejecutivo del mes en curso: {act:.2f} Bs en {cant_act} ventas "
            f"(ticket promedio {ticket_prom:.2f} Bs) {comp_txt}"
        ),
        "metricas": [
            {"etiqueta": "Mes actual", "valor": f"{act:.2f} Bs"},
            {"etiqueta": "Ventas", "valor": str(cant_act)},
            {"etiqueta": "Ticket prom.", "valor": f"{ticket_prom:.2f} Bs"},
            {"etiqueta": "Mes previo", "valor": f"{prev:.2f} Bs"},
        ],
        "sugerencias": ["Ingresos por método de pago", "¿Qué categorías vendieron más?", "Stock muerto", "Anomalías de caja"],
    }


def _clean_synopsis(text: str | None) -> str | None:
    if not text:
        return None
    limpio = re.sub(r"<[^>]+>", " ", str(text))
    limpio = re.sub(r"\s+", " ", limpio).strip()
    if not limpio:
        return None
    if len(limpio) <= 380:
        return limpio
    corte = limpio[:377].rsplit(" ", 1)[0].rstrip(",;:")
    return f"{corte}..."


def suggest_book_metadata(titulo: str, autor: str = "", descripcion: str = "") -> dict[str, Any]:
    """
    Sugiere categoría, rango de precio competitivo y sinopsis limpia comparando
    el borrador del libro contra el catálogo real mediante similitud TF-IDF.
    """
    query_text = normalize_text(f"{titulo} {autor} {descripcion}").strip()
    catalogo = fetch_all_dicts(
        """
        SELECT id, titulo, autor, categoria, descripcion, precio_venta
        FROM libros
        ORDER BY id ASC
        """
    )

    sinopsis_limpia = _clean_synopsis(descripcion)
    if not catalogo or not query_text:
        return {
            "categoria_sugerida": None,
            "confianza_categoria": 0.0,
            "precio_sugerido": None,
            "precio_min": None,
            "precio_max": None,
            "sinopsis_limpia": sinopsis_limpia,
            "similares": [],
        }

    corpus = [
        normalize_text(f"{b['titulo']} {b['autor']} {b['categoria']} {b.get('descripcion') or ''}")
        for b in catalogo
    ]

    vectorizer = TfidfVectorizer(ngram_range=(1, 2), sublinear_tf=True)
    matrix = vectorizer.fit_transform(corpus + [query_text])
    sims = cosine_similarity(matrix[-1:], matrix[:-1]).ravel()

    ranked_indices = np.argsort(sims)[::-1][:5]
    top_matches = [(catalogo[int(i)], float(sims[int(i)])) for i in ranked_indices]

    # Votación ponderada por similitud para elegir la categoría más probable
    cat_weights: dict[str, float] = {}
    for book, score in top_matches:
        cat = str(book["categoria"])
        cat_weights[cat] = cat_weights.get(cat, 0.0) + max(0.01, score)

    best_cat, best_w = max(cat_weights.items(), key=lambda kv: kv[1])
    total_w = sum(cat_weights.values()) or 1.0
    confianza = round(min(98.0, max(35.0, (best_w / total_w) * 100.0)), 1)

    # Precios competitivos basados en los libros más similares (o en la categoría sugerida si similitud baja)
    precios = [_to_float(b["precio_venta"]) for b, s in top_matches if s >= 0.08]
    if not precios:
        precios = [_to_float(b["precio_venta"]) for b in catalogo if str(b["categoria"]) == best_cat]
    if not precios:
        precios = [_to_float(b["precio_venta"]) for b in catalogo]

    p_min = round(min(precios), 2)
    p_max = round(max(precios), 2)
    p_sug = round(float(median(precios)), 2)

    return {
        "categoria_sugerida": best_cat,
        "confianza_categoria": confianza,
        "precio_sugerido": f"{p_sug:.2f}",
        "precio_min": f"{p_min:.2f}",
        "precio_max": f"{p_max:.2f}",
        "sinopsis_limpia": sinopsis_limpia,
        "similares": [
            {
                "id": int(b["id"]),
                "titulo": str(b["titulo"]),
                "categoria": str(b["categoria"]),
                "precio_venta": _money(b["precio_venta"]),
            }
            for b, s in top_matches[:3]
            if s > 0.02
        ],
    }
