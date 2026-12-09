from __future__ import annotations

from datetime import datetime, timedelta, timezone, tzinfo
import math
from typing import Any
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

import numpy as np
from sklearn.compose import ColumnTransformer
from sklearn.linear_model import Ridge
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder, StandardScaler

from app.config import settings
from app.db import fetch_all_dicts


def _resolve_timezone(tz_name: str) -> tzinfo | None:
    cleaned = tz_name.strip()
    if not cleaned:
        return None
    try:
        return ZoneInfo(cleaned)
    except ZoneInfoNotFoundError:
        if cleaned == "America/La_Paz":
            return timezone(timedelta(hours=-4), name="BOT")
        return None


def resolve_target_period(periodo_objetivo: str | None) -> str:
    """Devuelve YYYY-MM explícito o el mes calendario siguiente al actual."""
    if periodo_objetivo and periodo_objetivo.strip():
        return periodo_objetivo.strip()

    tz = _resolve_timezone(settings.app_timezone)
    today = datetime.now(tz).date() if tz is not None else datetime.now().date()
    if today.month == 12:
        return f"{today.year + 1:04d}-01"
    return f"{today.year:04d}-{today.month + 1:02d}"


def _parse_year_month(ym: str) -> tuple[int, int]:
    parts = ym.split("-")
    return int(parts[0]), int(parts[1])


def _month_sequence(start_ym: str, end_ym: str) -> list[str]:
    sy, sm = _parse_year_month(start_ym)
    ey, em = _parse_year_month(end_ym)

    months: list[str] = []
    y, m = sy, sm
    while (y, m) <= (ey, em):
        months.append(f"{y:04d}-{m:02d}")
        m += 1
        if m > 12:
            m = 1
            y += 1
    return months


def _month_distance(start_ym: str, target_ym: str) -> int:
    sy, sm = _parse_year_month(start_ym)
    ty, tm = _parse_year_month(target_ym)
    return (ty - sy) * 12 + (tm - sm)


def _load_libros() -> list[dict[str, Any]]:
    return fetch_all_dicts(
        """
        SELECT id, titulo, categoria, precio_venta
        FROM libros
        ORDER BY id ASC
        """
    )


def _load_monthly_sales() -> list[dict[str, Any]]:
    return fetch_all_dicts(
        """
        SELECT
            dv.libro_id,
            TO_CHAR(DATE_TRUNC('month', v.fecha), 'YYYY-MM') AS mes,
            COALESCE(SUM(dv.cantidad), 0) AS unidades
        FROM detalle_ventas dv
        INNER JOIN ventas v ON v.id = dv.venta_id
        GROUP BY dv.libro_id, DATE_TRUNC('month', v.fecha)
        ORDER BY mes ASC, dv.libro_id ASC
        """
    )


def predict_demand(periodo_objetivo: str | None = None) -> list[dict[str, Any]]:
    """Entrena un modelo tabular global (Ridge) con meses en cero y predice demanda por libro."""
    target_period = resolve_target_period(periodo_objetivo)
    libros = _load_libros()
    if not libros:
        return []

    sales_rows = _load_monthly_sales()
    if not sales_rows:
        return [
            {
                "libro_id": int(libro["id"]),
                "periodo": target_period,
                "demanda_estimada": 0,
                "confianza": 50.00,
            }
            for libro in libros
        ]

    sales_map: dict[tuple[int, str], float] = {}
    observed_months: list[str] = []
    for row in sales_rows:
        libro_id = int(row["libro_id"])
        mes = str(row["mes"])
        unidades = float(row["unidades"] or 0.0)
        sales_map[(libro_id, mes)] = unidades
        observed_months.append(mes)

    months = _month_sequence(min(observed_months), max(observed_months))
    num_months = len(months)

    # Medias históricas por categoría sobre la ventana observada con ceros incluidos
    cat_totals: dict[str, float] = {}
    cat_counts: dict[str, int] = {}
    book_series: dict[int, list[float]] = {}

    for libro in libros:
        libro_id = int(libro["id"])
        categoria = str(libro["categoria"])
        series = [sales_map.get((libro_id, mes), 0.0) for mes in months]
        book_series[libro_id] = series
        cat_totals[categoria] = cat_totals.get(categoria, 0.0) + sum(series)
        cat_counts[categoria] = cat_counts.get(categoria, 0) + len(series)

    cat_means = {
        cat: (cat_totals[cat] / cat_counts[cat]) if cat_counts[cat] > 0 else 0.0
        for cat in cat_totals
    }

    # Construcción del dataset tabular global (sin fuga del mes objetivo en promedio móvil)
    X_rows: list[dict[str, Any]] = []
    y_values: list[float] = []
    row_book_ids: list[int] = []

    for libro in libros:
        libro_id = int(libro["id"])
        categoria = str(libro["categoria"])
        precio = float(libro["precio_venta"] or 0.0)
        series = book_series[libro_id]
        cat_mean = cat_means.get(categoria, 0.0)

        for idx, mes in enumerate(months):
            _, mes_num = _parse_year_month(mes)
            prev_window = series[max(0, idx - 3) : idx]
            rolling_3m = (sum(prev_window) / len(prev_window)) if prev_window else cat_mean
            prev_all = series[:idx]
            book_hist_mean = (sum(prev_all) / len(prev_all)) if prev_all else cat_mean

            angle = 2.0 * math.pi * (mes_num / 12.0)
            X_rows.append(
                {
                    "mes_index": float(idx),
                    "mes_sin": math.sin(angle),
                    "mes_cos": math.cos(angle),
                    "rolling_3m": rolling_3m,
                    "book_hist_mean": book_hist_mean,
                    "cat_mean": cat_mean,
                    "precio_venta": precio,
                    "categoria": categoria,
                }
            )
            y_values.append(series[idx])
            row_book_ids.append(libro_id)

    numeric_cols = [
        "mes_index",
        "mes_sin",
        "mes_cos",
        "rolling_3m",
        "book_hist_mean",
        "cat_mean",
        "precio_venta",
    ]

    def _to_matrix(records: list[dict[str, Any]]) -> tuple[np.ndarray, np.ndarray]:
        num_arr = np.array([[r[col] for col in numeric_cols] for r in records], dtype=float)
        cat_arr = np.array([[r["categoria"]] for r in records], dtype=object)
        return num_arr, cat_arr

    num_train, cat_train = _to_matrix(X_rows)
    y_train = np.array(y_values, dtype=float)

    # Concatenar manualmente para usar ColumnTransformer sobre arreglo combinado
    X_train_combined = np.hstack([num_train, cat_train])

    preprocessor = ColumnTransformer(
        transformers=[
            ("num", StandardScaler(), list(range(len(numeric_cols)))),
            ("cat", OneHotEncoder(handle_unknown="ignore"), [len(numeric_cols)]),
        ]
    )

    pipeline = Pipeline(
        steps=[
            ("prep", preprocessor),
            ("reg", Ridge(alpha=5.0)),
        ]
    )
    pipeline.fit(X_train_combined, y_train)

    y_pred_train = pipeline.predict(X_train_combined)

    # Calcular MAE por libro para estimar estabilidad/confianza acotada en [50.00, 98.00]
    errors_by_book: dict[int, list[float]] = {int(b["id"]): [] for b in libros}
    for idx, libro_id in enumerate(row_book_ids):
        pred_val = max(0.0, float(y_pred_train[idx]))
        errors_by_book[libro_id].append(abs(y_values[idx] - pred_val))

    target_idx = float(_month_distance(months[0], target_period))
    _, target_month_num = _parse_year_month(target_period)
    target_angle = 2.0 * math.pi * (target_month_num / 12.0)

    X_pred_rows: list[dict[str, Any]] = []
    for libro in libros:
        libro_id = int(libro["id"])
        categoria = str(libro["categoria"])
        precio = float(libro["precio_venta"] or 0.0)
        series = book_series[libro_id]
        rolling_3m = sum(series[-3:]) / len(series[-3:]) if series else 0.0
        book_hist_mean = sum(series) / len(series) if series else 0.0
        cat_mean = cat_means.get(categoria, 0.0)

        X_pred_rows.append(
            {
                "mes_index": target_idx,
                "mes_sin": math.sin(target_angle),
                "mes_cos": math.cos(target_angle),
                "rolling_3m": rolling_3m,
                "book_hist_mean": book_hist_mean,
                "cat_mean": cat_mean,
                "precio_venta": precio,
                "categoria": categoria,
            }
        )

    num_pred, cat_pred = _to_matrix(X_pred_rows)
    X_pred_combined = np.hstack([num_pred, cat_pred])
    raw_predictions = pipeline.predict(X_pred_combined)

    cobertura = min(1.0, num_months / 12.0)
    results: list[dict[str, Any]] = []

    for idx, libro in enumerate(libros):
        libro_id = int(libro["id"])
        raw_val = float(raw_predictions[idx])
        if not math.isfinite(raw_val):
            raw_val = 0.0
        demanda_estimada = max(0, int(round(raw_val)))

        book_errors = errors_by_book.get(libro_id, [])
        mae = (sum(book_errors) / len(book_errors)) if book_errors else 1.0
        series = book_series[libro_id]
        mean_units = (sum(series) / len(series)) if series else 0.0
        precision = 1.0 / (1.0 + (mae / max(1.0, mean_units + 1.0)))

        raw_conf = 50.0 + 48.0 * (0.35 * cobertura + 0.65 * precision)
        confianza = round(min(98.0, max(50.0, raw_conf)), 2)

        results.append(
            {
                "libro_id": libro_id,
                "periodo": target_period,
                "demanda_estimada": demanda_estimada,
                "confianza": confianza,
            }
        )

    return results
