from __future__ import annotations

from datetime import datetime, timedelta, timezone, tzinfo
import logging
import math
from typing import Any
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

import numpy as np
from sklearn.compose import ColumnTransformer
from sklearn.linear_model import PoissonRegressor, Ridge
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import OneHotEncoder, StandardScaler

from app.config import settings
from app.db import fetch_all_dicts

logger = logging.getLogger(__name__)

NUMERIC_COLS = [
    "trend_damped",
    "mes_sin",
    "mes_cos",
    "rolling_3m",
    "book_hist_mean",
    "cat_hist_mean",
    "precio_venta",
]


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


def _current_year_month() -> str:
    tz = _resolve_timezone(settings.app_timezone)
    today = datetime.now(tz).date() if tz is not None else datetime.now().date()
    return f"{today.year:04d}-{today.month:02d}"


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


def _add_months(ym: str, delta: int) -> str:
    y, m = _parse_year_month(ym)
    total = y * 12 + (m - 1) + delta
    ny, nm0 = divmod(total, 12)
    return f"{ny:04d}-{nm0 + 1:02d}"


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


def _damped_trend(idx: int, num_months: int) -> float:
    """Normaliza la tendencia mensual y amortigua logarítmicamente horizontes futuros."""
    span = max(1, num_months - 1)
    last_idx = num_months - 1
    if idx <= last_idx:
        return float(idx) / float(span)
    future_steps = idx - last_idx
    return 1.0 + (1.0 / float(span)) * math.log1p(future_steps)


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


def _to_combined_matrix(records: list[dict[str, Any]]) -> np.ndarray:
    num_arr = np.array([[r[col] for col in NUMERIC_COLS] for r in records], dtype=float)
    cat_arr = np.array([[r["categoria"]] for r in records], dtype=object)
    return np.hstack([num_arr, cat_arr])


def _fit_regression_pipeline(X_records: list[dict[str, Any]], y_values: list[float]) -> Pipeline:
    """Entrena un modelo de conteo (PoissonRegressor) con fallback seguro a Ridge."""
    X_mat = _to_combined_matrix(X_records)
    y_arr = np.array(y_values, dtype=float)

    def _make_preprocessor() -> ColumnTransformer:
        return ColumnTransformer(
            transformers=[
                ("num", StandardScaler(), list(range(len(NUMERIC_COLS)))),
                ("cat", OneHotEncoder(handle_unknown="ignore"), [len(NUMERIC_COLS)]),
            ]
        )

    if len(y_arr) >= 4 and float(np.sum(y_arr)) > 0.0:
        try:
            poisson_pipe = Pipeline(
                steps=[
                    ("prep", _make_preprocessor()),
                    ("reg", PoissonRegressor(alpha=1.0, max_iter=300)),
                ]
            )
            poisson_pipe.fit(X_mat, y_arr)
            sample_preds = poisson_pipe.predict(X_mat[: min(5, len(X_mat))])
            if np.all(np.isfinite(sample_preds)):
                return poisson_pipe
        except Exception as exc:
            logger.warning("Fallback de PoissonRegressor a Ridge en predictor: %s", exc)

    ridge_pipe = Pipeline(
        steps=[
            ("prep", _make_preprocessor()),
            ("reg", Ridge(alpha=5.0)),
        ]
    )
    ridge_pipe.fit(X_mat, y_arr)
    return ridge_pipe


def _causal_category_means_before(
    libros: list[dict[str, Any]],
    book_series: dict[int, list[float]],
    first_sale_idx: dict[int, int | None],
    up_to_idx: int,
) -> dict[str, float]:
    """Calcula la media histórica por categoría usando estrictamente meses < up_to_idx (sin fuga)."""
    if up_to_idx <= 0:
        return {}

    cat_totals: dict[str, float] = {}
    cat_counts: dict[str, int] = {}

    for libro in libros:
        libro_id = int(libro["id"])
        categoria = str(libro["categoria"])
        series = book_series[libro_id]
        start = first_sale_idx[libro_id]
        active_start = start if (start is not None and start < up_to_idx) else 0
        window = series[active_start:up_to_idx]
        if not window:
            continue
        cat_totals[categoria] = cat_totals.get(categoria, 0.0) + sum(window)
        cat_counts[categoria] = cat_counts.get(categoria, 0) + len(window)

    return {
        cat: (cat_totals[cat] / cat_counts[cat]) if cat_counts[cat] > 0 else 0.0
        for cat in cat_totals
    }


def _build_training_dataset(
    libros: list[dict[str, Any]],
    months: list[str],
    book_series: dict[int, list[float]],
    first_sale_idx: dict[int, int | None],
    num_months: int,
) -> tuple[list[dict[str, Any]], list[float], list[int], list[int]]:
    """
    Construye el dataset tabular causal:
    - Excluye ceros iniciales previos a la primera venta de libros recién incorporados.
    - Calcula promedios por libro y por categoría usando solo meses estrictamente anteriores (< idx).
    """
    X_rows: list[dict[str, Any]] = []
    y_values: list[float] = []
    row_book_ids: list[int] = []
    row_month_indices: list[int] = []

    cat_means_by_idx = [
        _causal_category_means_before(libros, book_series, first_sale_idx, idx)
        for idx in range(num_months)
    ]

    min_train_idx = 1 if num_months >= 3 else 0

    for libro in libros:
        libro_id = int(libro["id"])
        categoria = str(libro["categoria"])
        precio = float(libro["precio_venta"] or 0.0)
        series = book_series[libro_id]
        f_idx = first_sale_idx[libro_id]

        # Evitar rellenar con ceros falsos antes de la primera aparición en ventas
        book_start = f_idx if f_idx is not None else 0
        start_idx = max(min_train_idx, book_start)
        if start_idx >= num_months:
            start_idx = num_months - 1

        for idx in range(start_idx, num_months):
            mes = months[idx]
            _, mes_num = _parse_year_month(mes)
            cat_hist_mean = cat_means_by_idx[idx].get(categoria, 0.0)

            hist_slice = series[book_start:idx] if idx > book_start else []
            prev_3 = hist_slice[-3:]
            rolling_3m = (sum(prev_3) / len(prev_3)) if prev_3 else cat_hist_mean
            book_hist_mean = (sum(hist_slice) / len(hist_slice)) if hist_slice else cat_hist_mean

            angle = 2.0 * math.pi * (mes_num / 12.0)
            X_rows.append(
                {
                    "trend_damped": _damped_trend(idx, num_months),
                    "mes_sin": math.sin(angle),
                    "mes_cos": math.cos(angle),
                    "rolling_3m": rolling_3m,
                    "book_hist_mean": book_hist_mean,
                    "cat_hist_mean": cat_hist_mean,
                    "precio_venta": precio,
                    "categoria": categoria,
                }
            )
            y_values.append(series[idx])
            row_book_ids.append(libro_id)
            row_month_indices.append(idx)

    return X_rows, y_values, row_book_ids, row_month_indices


def predict_demand(periodo_objetivo: str | None = None) -> list[dict[str, Any]]:
    """
    Entrena un modelo tabular de conteo con validación temporal out-of-sample,
    excluyendo el mes calendario incompleto y aplicando pronóstico recursivo amortiguado.
    """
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

    # Excluir el mes en curso incompleto si ya existen al menos 2 meses cerrados previos
    current_ym = _current_year_month()
    closed_sales_rows = [row for row in sales_rows if str(row["mes"]) < current_ym]
    closed_distinct_months = {str(row["mes"]) for row in closed_sales_rows}
    effective_sales = closed_sales_rows if len(closed_distinct_months) >= 2 else sales_rows

    sales_map: dict[tuple[int, str], float] = {}
    observed_months: list[str] = []
    for row in effective_sales:
        libro_id = int(row["libro_id"])
        mes = str(row["mes"])
        unidades = float(row["unidades"] or 0.0)
        sales_map[(libro_id, mes)] = unidades
        observed_months.append(mes)

    months = _month_sequence(min(observed_months), max(observed_months))
    num_months = len(months)

    book_series: dict[int, list[float]] = {}
    first_sale_idx: dict[int, int | None] = {}
    nonzero_months_by_book: dict[int, int] = {}
    book_max_sales: dict[int, float] = {}
    cat_max_sales: dict[str, float] = {}

    for libro in libros:
        libro_id = int(libro["id"])
        categoria = str(libro["categoria"])
        series = [sales_map.get((libro_id, mes), 0.0) for mes in months]
        book_series[libro_id] = series

        f_idx = next((i for i, v in enumerate(series) if v > 0.0), None)
        first_sale_idx[libro_id] = f_idx
        nonzero_months_by_book[libro_id] = sum(1 for v in series if v > 0.0)
        b_max = max(series) if series else 0.0
        book_max_sales[libro_id] = b_max
        cat_max_sales[categoria] = max(cat_max_sales.get(categoria, 0.0), b_max)

    X_rows, y_values, row_book_ids, row_month_indices = _build_training_dataset(
        libros, months, book_series, first_sale_idx, num_months
    )

    # 1. Validación temporal out-of-sample (holdout de los últimos 1–2 meses cerrados)
    errors_by_book: dict[int, list[float]] = {int(b["id"]): [] for b in libros}
    all_val_errors: list[float] = []
    used_out_of_sample = False

    if num_months >= 4:
        val_size = 2 if num_months >= 6 else 1
        split_idx = num_months - val_size
        train_idx_mask = [i for i, m_idx in enumerate(row_month_indices) if m_idx < split_idx]
        val_idx_mask = [i for i, m_idx in enumerate(row_month_indices) if m_idx >= split_idx]

        if len(train_idx_mask) >= 4 and val_idx_mask:
            val_X_train = [X_rows[i] for i in train_idx_mask]
            val_y_train = [y_values[i] for i in train_idx_mask]
            val_X_test = [X_rows[i] for i in val_idx_mask]

            val_pipeline = _fit_regression_pipeline(val_X_train, val_y_train)
            val_preds = val_pipeline.predict(_to_combined_matrix(val_X_test))
            used_out_of_sample = True

            for pred_i, orig_i in enumerate(val_idx_mask):
                libro_id = row_book_ids[orig_i]
                pred_val = max(0.0, float(val_preds[pred_i]))
                if not math.isfinite(pred_val):
                    pred_val = 0.0
                err = abs(y_values[orig_i] - pred_val)
                errors_by_book[libro_id].append(err)
                all_val_errors.append(err)

    # 2. Modelo final entrenado con toda la ventana cerrada
    pipeline = _fit_regression_pipeline(X_rows, y_values)

    if not used_out_of_sample:
        y_pred_in = pipeline.predict(_to_combined_matrix(X_rows))
        for idx, libro_id in enumerate(row_book_ids):
            pred_val = max(0.0, float(y_pred_in[idx]))
            if not math.isfinite(pred_val):
                pred_val = 0.0
            err = abs(y_values[idx] - pred_val)
            errors_by_book[libro_id].append(err)
            all_val_errors.append(err)

    global_mae = (sum(all_val_errors) / len(all_val_errors)) if all_val_errors else 1.0

    # 3. Pronóstico recursivo paso a paso hasta target_period (tope 24 pasos para estabilidad)
    last_observed_ym = months[-1]
    horizon = _month_distance(last_observed_ym, target_period)
    sim_series: dict[int, list[float]] = {bid: list(s) for bid, s in book_series.items()}

    if horizon <= 0:
        steps_to_run = [(target_period, _month_distance(months[0], target_period))]
    else:
        capped_horizon = min(horizon, 24)
        steps_to_run = [
            (_add_months(last_observed_ym, step), num_months - 1 + step)
            for step in range(1, capped_horizon + 1)
        ]

    final_raw_by_book: dict[int, float] = {int(b["id"]): 0.0 for b in libros}

    for step_ym, step_idx in steps_to_run:
        _, step_month_num = _parse_year_month(step_ym)
        step_angle = 2.0 * math.pi * (step_month_num / 12.0)

        # Medias causales de categoría sobre la serie acumulada hasta el paso anterior
        sim_len = len(next(iter(sim_series.values())))
        cat_means_now = _causal_category_means_before(libros, sim_series, first_sale_idx, sim_len)

        X_step_rows: list[dict[str, Any]] = []
        for libro in libros:
            libro_id = int(libro["id"])
            categoria = str(libro["categoria"])
            precio = float(libro["precio_venta"] or 0.0)
            series = sim_series[libro_id]
            f_idx = first_sale_idx[libro_id]
            active = series[f_idx:] if f_idx is not None else series

            rolling_3m = (sum(active[-3:]) / len(active[-3:])) if active else 0.0
            book_hist_mean = (sum(active) / len(active)) if active else 0.0
            cat_hist_mean = cat_means_now.get(categoria, 0.0)

            X_step_rows.append(
                {
                    "trend_damped": _damped_trend(step_idx, num_months),
                    "mes_sin": math.sin(step_angle),
                    "mes_cos": math.cos(step_angle),
                    "rolling_3m": rolling_3m,
                    "book_hist_mean": book_hist_mean,
                    "cat_hist_mean": cat_hist_mean,
                    "precio_venta": precio,
                    "categoria": categoria,
                }
            )

        step_preds = pipeline.predict(_to_combined_matrix(X_step_rows))

        for idx, libro in enumerate(libros):
            libro_id = int(libro["id"])
            categoria = str(libro["categoria"])
            raw_val = float(step_preds[idx])
            if not math.isfinite(raw_val) or raw_val < 0.0:
                raw_val = 0.0

            # Cota superior razonable para impedir explosiones en horizontes lejanos
            upper_bound = max(
                10.0,
                3.0 * max(book_max_sales[libro_id], cat_max_sales.get(categoria, 0.0), 1.0),
            )
            raw_val = min(raw_val, upper_bound)

            final_raw_by_book[libro_id] = raw_val
            if horizon > 0:
                sim_series[libro_id].append(raw_val)

    # 4. Cálculo de demanda entera, rango de incertidumbre (residuales OOS), cold-start y confianza [50.00, 98.00]
    cobertura = min(1.0, num_months / 12.0)
    effective_horizon = max(1, horizon)
    horizon_factor = 1.0 / (1.0 + 0.12 * (effective_horizon - 1))
    oos_factor = 1.0 if used_out_of_sample else 0.85

    # Medias por categoría para respaldo cold-start en libros nuevos sin ventas
    cat_avg_active: dict[str, list[float]] = {}
    for libro in libros:
        lid = int(libro["id"])
        cat = str(libro["categoria"])
        f_i = first_sale_idx[lid]
        if f_i is not None:
            active_s = book_series[lid][f_i:]
            if active_s:
                cat_avg_active.setdefault(cat, []).append(sum(active_s) / len(active_s))

    results: list[dict[str, Any]] = []
    for libro in libros:
        libro_id = int(libro["id"])
        categoria = str(libro["categoria"])
        raw_val = final_raw_by_book[libro_id]
        nonzero_months = nonzero_months_by_book[libro_id]

        # Cold-start: si el libro no tiene ninguna venta registrada, mezclar ligeramente con su categoría
        if nonzero_months == 0 and raw_val < 0.5:
            cat_vals = cat_avg_active.get(categoria, [])
            if cat_vals:
                raw_val = max(raw_val, min(3.0, 0.35 * (sum(cat_vals) / len(cat_vals))))

        demanda_estimada = max(0, int(round(raw_val)))

        book_errors = errors_by_book.get(libro_id, [])
        mae = (sum(book_errors) / len(book_errors)) if book_errors else global_mae

        f_idx = first_sale_idx[libro_id]
        series = book_series[libro_id]
        active_series = series[f_idx:] if f_idx is not None else series
        mean_active = (sum(active_series) / len(active_series)) if active_series else 0.0

        precision = 1.0 / (1.0 + (mae / max(1.0, mean_active + 1.0)))
        soporte_libro = min(1.0, nonzero_months / max(1.0, min(6.0, float(num_months))))

        base_score = (0.25 * cobertura + 0.50 * precision + 0.25 * soporte_libro) * oos_factor
        if nonzero_months == 0:
            # Sin historial real de ventas -> confianza conservadora (evita falso 98% por MAE=0)
            base_score *= 0.45

        raw_conf = 50.0 + 48.0 * base_score * horizon_factor
        confianza = round(min(98.0, max(50.0, raw_conf)), 2)

        # Intervalo estimado basado en error medio absoluto (MAE) out-of-sample
        spread = max(1, int(round(max(mae, raw_val * 0.12)))) if demanda_estimada > 0 else (1 if nonzero_months == 0 else 0)
        rango_bajo = max(0, demanda_estimada - spread)
        rango_alto = max(rango_bajo, demanda_estimada + spread)

        results.append(
            {
                "libro_id": libro_id,
                "periodo": target_period,
                "demanda_estimada": demanda_estimada,
                "confianza": confianza,
                "rango_bajo": rango_bajo,
                "rango_alto": rango_alto,
            }
        )

    return results
