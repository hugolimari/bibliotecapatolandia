from __future__ import annotations

from collections import Counter
from datetime import datetime, timedelta, timezone, tzinfo
from decimal import Decimal
import logging
import re
from typing import Any
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

import httpx

from app.config import settings
from app.db import fetch_all_dicts
from app.services.chatbot_nlp import (
    ChatContext,
    ChatFilters,
    SPANISH_STOPWORDS,
    TRANSLATE_FROM,
    TRANSLATE_TO,
    classify_intent,
    expand_keywords_for_sql,
    extract_filters,
    extract_keywords,
    find_similar_books,
    normalize_text,
    rank_books_hybrid,
    suggest_closest_term,
)

__all__ = [
    "SPANISH_STOPWORDS",
    "answer_chat",
    "build_deterministic_fallback",
    "extract_keywords",
    "search_books",
]

logger = logging.getLogger(__name__)

# Intenciones cerradas donde la respuesta determinística local ya es exacta y no requiere latencia/costo LLM
LLM_SKIP_INTENTS = frozenset(
    {
        "saludo",
        "ayuda",
        "tarifas_y_pases",
        "listar_categorias",
        "listar_autores",
        "horarios_ubicacion",
        "limitaciones",
        "guardrail:prompt_injection",
        "guardrail:accion_no_soportada",
        "guardrail:fuera_de_dominio",
    }
)

MAX_RECOMMENDED_BOOKS = 5


def _format_money(value: Any) -> str:
    try:
        return f"{Decimal(str(value)):.2f}"
    except Exception:
        return "0.00"


def _to_decimal(value: Any) -> Decimal:
    try:
        return Decimal(str(value))
    except Exception:
        return Decimal("0.00")


def _serialize_book(row: dict[str, Any]) -> dict[str, Any]:
    return {
        "id": int(row["id"]),
        "titulo": str(row["titulo"]),
        "autor": str(row["autor"]),
        "precio_venta": _format_money(row["precio_venta"]),
        "stock_venta": int(row["stock_venta"]),
        "stock_sala": int(row["stock_sala"]),
    }


def _format_hora_corta(hora: Any, fallback: str) -> str:
    texto = str(hora or fallback).strip()
    return texto[:5] if len(texto) >= 5 else fallback[:5]


def _resolve_tarifas(tarifas_input: dict[str, Any] | None) -> dict[str, str]:
    por_hora = tarifas_input.get("por_hora") if tarifas_input else None
    por_dia = tarifas_input.get("por_dia") if tarifas_input else None
    mensual = tarifas_input.get("mensual") if tarifas_input else None
    cierre_semana = tarifas_input.get("hora_cierre_semana") if tarifas_input else None
    cierre_sabado = tarifas_input.get("hora_cierre_sabado") if tarifas_input else None

    return {
        "por_hora": _format_money(por_hora if por_hora is not None else settings.tarifa_por_hora),
        "por_dia": _format_money(por_dia if por_dia is not None else settings.tarifa_por_dia),
        "mensual": _format_money(mensual if mensual is not None else settings.tarifa_mensual),
        "cierre_semana": _format_hora_corta(cierre_semana, settings.hora_cierre_semana),
        "cierre_sabado": _format_hora_corta(cierre_sabado, settings.hora_cierre_sabado),
    }


def _searchable_sql_expr() -> str:
    return (
        f"TRANSLATE(LOWER(COALESCE(titulo, '') || ' ' || COALESCE(autor, '') || ' ' || "
        f"COALESCE(categoria, '') || ' ' || COALESCE(descripcion, '')), "
        f"'{TRANSLATE_FROM}', '{TRANSLATE_TO}')"
    )


def _query_books_ilike(
    keywords: list[str],
    filters: ChatFilters,
    limit: int = 24,
) -> list[dict[str, Any]]:
    """Consulta principal parametrizada en PostgreSQL usando ILIKE + sinónimos."""
    primary_terms, expanded_terms = expand_keywords_for_sql(keywords)
    all_terms = primary_terms + expanded_terms
    if not all_terms:
        return []

    searchable = _searchable_sql_expr()
    where_clauses = [f"{searchable} ILIKE %s" for _ in all_terms]
    score_clauses = [
        f"CASE WHEN {searchable} ILIKE %s THEN {2 if term in primary_terms else 1} ELSE 0 END"
        for term in all_terms
    ]

    patterns = [f"%{term}%" for term in all_terms]
    params = tuple(patterns + patterns)

    if filters.solo_sala and not filters.solo_venta:
        disponibilidad_order = "CASE WHEN stock_sala > 0 THEN 0 ELSE 1 END ASC"
    elif filters.solo_venta and not filters.solo_sala:
        disponibilidad_order = "CASE WHEN stock_venta > 0 THEN 0 ELSE 1 END ASC"
    else:
        disponibilidad_order = "CASE WHEN stock_venta > 0 OR stock_sala > 0 THEN 0 ELSE 1 END ASC"

    sql = f"""
        SELECT
            id,
            isbn,
            titulo,
            autor,
            categoria,
            descripcion,
            precio_venta,
            stock_venta,
            stock_sala,
            ({' + '.join(score_clauses)}) AS match_score
        FROM libros
        WHERE {' OR '.join(where_clauses)}
        ORDER BY
            match_score DESC,
            {disponibilidad_order},
            (stock_venta + stock_sala) DESC,
            titulo ASC
        LIMIT {int(limit)}
    """
    return fetch_all_dicts(sql, params)


def _query_books_filtered(filters: ChatFilters, limit: int = 8) -> list[dict[str, Any]]:
    """Consulta libros filtrados por disponibilidad y/o rango de precio cuando no hay keywords."""
    conditions: list[str] = []
    params: list[Any] = []

    if filters.solo_sala and not filters.solo_venta:
        conditions.append("stock_sala > 0")
        default_order = "stock_sala DESC, id ASC"
    elif filters.solo_venta and not filters.solo_sala:
        conditions.append("stock_venta > 0")
        default_order = "stock_venta DESC, id ASC"
    else:
        conditions.append("(stock_venta > 0 OR stock_sala > 0)")
        default_order = "(stock_venta + stock_sala) DESC, id ASC"

    if filters.precio_min is not None:
        conditions.append("precio_venta >= %s")
        params.append(filters.precio_min)
    if filters.precio_max is not None:
        conditions.append("precio_venta <= %s")
        params.append(filters.precio_max)

    if filters.orden_precio == "asc":
        order_clause = "precio_venta ASC, id ASC"
    elif filters.orden_precio == "desc":
        order_clause = "precio_venta DESC, id ASC"
    else:
        order_clause = default_order

    where_sql = " AND ".join(conditions)
    sql = f"""
        SELECT id, isbn, titulo, autor, categoria, descripcion, precio_venta, stock_venta, stock_sala
        FROM libros
        WHERE {where_sql}
        ORDER BY {order_clause}
        LIMIT {int(limit)}
    """
    return fetch_all_dicts(sql, tuple(params) if params else None)


def _query_book_by_isbn(isbn_digits: str) -> list[dict[str, Any]]:
    sql = """
        SELECT id, isbn, titulo, autor, categoria, descripcion, precio_venta, stock_venta, stock_sala
        FROM libros
        WHERE REPLACE(LOWER(COALESCE(isbn, '')), '-', '') = %s
        LIMIT 5
    """
    return fetch_all_dicts(sql, (isbn_digits.lower(),))


def _load_full_catalog() -> list[dict[str, Any]]:
    return fetch_all_dicts(
        """
        SELECT id, isbn, titulo, autor, categoria, descripcion, precio_venta, stock_venta, stock_sala
        FROM libros
        ORDER BY id ASC
        """
    )


def _load_books_by_ids(book_ids: list[int]) -> list[dict[str, Any]]:
    if not book_ids:
        return []
    placeholders = ", ".join(["%s"] * len(book_ids))
    rows = fetch_all_dicts(
        f"""
        SELECT id, isbn, titulo, autor, categoria, descripcion, precio_venta, stock_venta, stock_sala
        FROM libros
        WHERE id IN ({placeholders})
        """,
        tuple(book_ids),
    )
    by_id = {int(r["id"]): r for r in rows}
    return [by_id[bid] for bid in book_ids if bid in by_id]


def _query_books_by_category(
    categoria: str,
    exclude_ids: list[int] | None = None,
    filters: ChatFilters | None = None,
    limit: int = 6,
) -> list[dict[str, Any]]:
    conditions = [
        f"TRANSLATE(LOWER(categoria), '{TRANSLATE_FROM}', '{TRANSLATE_TO}') = %s"
    ]
    params: list[Any] = [normalize_text(categoria)]

    if exclude_ids:
        placeholders = ", ".join(["%s"] * len(exclude_ids))
        conditions.append(f"id NOT IN ({placeholders})")
        params.extend(exclude_ids)

    if filters:
        if filters.solo_sala and not filters.solo_venta:
            conditions.append("stock_sala > 0")
        elif filters.solo_venta and not filters.solo_sala:
            conditions.append("stock_venta > 0")
        if filters.precio_min is not None:
            conditions.append("precio_venta >= %s")
            params.append(filters.precio_min)
        if filters.precio_max is not None:
            conditions.append("precio_venta <= %s")
            params.append(filters.precio_max)

    order_clause = "(stock_venta + stock_sala) DESC, titulo ASC"
    if filters and filters.orden_precio == "asc":
        order_clause = "precio_venta ASC, titulo ASC"
    elif filters and filters.orden_precio == "desc":
        order_clause = "precio_venta DESC, titulo ASC"

    sql = f"""
        SELECT id, isbn, titulo, autor, categoria, descripcion, precio_venta, stock_venta, stock_sala
        FROM libros
        WHERE {' AND '.join(conditions)}
        ORDER BY {order_clause}
        LIMIT {int(limit)}
    """
    return fetch_all_dicts(sql, tuple(params))


def _query_categories_summary() -> list[dict[str, Any]]:
    return fetch_all_dicts(
        """
        SELECT
            categoria,
            COUNT(*) AS total_libros,
            SUM(CASE WHEN stock_venta > 0 THEN 1 ELSE 0 END) AS disponibles_venta,
            SUM(CASE WHEN stock_sala > 0 THEN 1 ELSE 0 END) AS disponibles_sala,
            MIN(precio_venta) AS precio_min,
            MAX(precio_venta) AS precio_max
        FROM libros
        GROUP BY categoria
        ORDER BY total_libros DESC, categoria ASC
        """
    )


def _query_authors_summary(limit: int = 12) -> list[dict[str, Any]]:
    return fetch_all_dicts(
        f"""
        SELECT
            autor,
            COUNT(*) AS total_libros,
            SUM(CASE WHEN stock_venta > 0 OR stock_sala > 0 THEN 1 ELSE 0 END) AS disponibles
        FROM libros
        GROUP BY autor
        ORDER BY total_libros DESC, autor ASC
        LIMIT {int(limit)}
        """
    )


def _query_bestsellers(
    filters: ChatFilters,
    keywords: list[str] | None = None,
    exclude_ids: list[int] | None = None,
    limit: int = 5,
) -> list[dict[str, Any]]:
    """Obtiene los libros más vendidos a partir del historial real en detalle_ventas."""
    conditions: list[str] = []
    params: list[Any] = []

    if filters.solo_sala and not filters.solo_venta:
        conditions.append("l.stock_sala > 0")
    elif filters.solo_venta and not filters.solo_sala:
        conditions.append("l.stock_venta > 0")
    else:
        conditions.append("(l.stock_venta > 0 OR l.stock_sala > 0)")

    if filters.precio_min is not None:
        conditions.append("l.precio_venta >= %s")
        params.append(filters.precio_min)
    if filters.precio_max is not None:
        conditions.append("l.precio_venta <= %s")
        params.append(filters.precio_max)

    if exclude_ids:
        placeholders = ", ".join(["%s"] * len(exclude_ids))
        conditions.append(f"l.id NOT IN ({placeholders})")
        params.extend(exclude_ids)

    if keywords:
        primary_terms, expanded_terms = expand_keywords_for_sql(keywords)
        terms = primary_terms + expanded_terms
        if terms:
            searchable = (
                f"TRANSLATE(LOWER(COALESCE(l.titulo, '') || ' ' || COALESCE(l.autor, '') || ' ' || "
                f"COALESCE(l.categoria, '') || ' ' || COALESCE(l.descripcion, '')), "
                f"'{TRANSLATE_FROM}', '{TRANSLATE_TO}')"
            )
            kw_or = " OR ".join(f"{searchable} ILIKE %s" for _ in terms)
            conditions.append(f"({kw_or})")
            params.extend(f"%{t}%" for t in terms)

    where_sql = f"WHERE {' AND '.join(conditions)}" if conditions else ""
    sql = f"""
        SELECT
            l.id,
            l.isbn,
            l.titulo,
            l.autor,
            l.categoria,
            l.descripcion,
            l.precio_venta,
            l.stock_venta,
            l.stock_sala,
            COALESCE(SUM(dv.cantidad), 0) AS total_vendido
        FROM libros l
        LEFT JOIN detalle_ventas dv ON dv.libro_id = l.id
        {where_sql}
        GROUP BY l.id, l.isbn, l.titulo, l.autor, l.categoria, l.descripcion, l.precio_venta, l.stock_venta, l.stock_sala
        ORDER BY total_vendido DESC, (l.stock_venta + l.stock_sala) DESC, l.titulo ASC
        LIMIT {int(limit)}
    """
    return fetch_all_dicts(sql, tuple(params) if params else None)


def _query_cooccurring_books(anchor_id: int) -> dict[int, int]:
    """Calcula co-ocurrencia en ventas: qué otros libros se compran junto al libro ancla."""
    try:
        rows = fetch_all_dicts(
            """
            SELECT dv2.libro_id, COUNT(*) AS frecuencia
            FROM detalle_ventas dv1
            INNER JOIN detalle_ventas dv2
                ON dv1.venta_id = dv2.venta_id
               AND dv2.libro_id <> dv1.libro_id
            WHERE dv1.libro_id = %s
            GROUP BY dv2.libro_id
            ORDER BY frecuencia DESC
            LIMIT 15
            """,
            (anchor_id,),
        )
    except Exception:
        return {}

    return {int(r["libro_id"]): int(r["frecuencia"]) for r in rows if r.get("libro_id") is not None}


def _apply_structured_filters(
    books: list[dict[str, Any]],
    filters: ChatFilters,
) -> tuple[list[dict[str, Any]], str | None]:
    """
    Aplica filtros de precio, stock estricto y orden por precio.
    Devuelve (libros_filtrados, nota_agotado_o_filtro).
    """
    if not books:
        return [], None

    working = list(books)
    nota: str | None = None

    # Filtro estricto de modalidad si el usuario especificó sala o compra
    if filters.solo_sala and not filters.solo_venta:
        in_sala = [b for b in working if int(b.get("stock_sala", 0)) > 0]
        if in_sala:
            working = in_sala
        elif len(working) <= 2:
            # Libro específico encontrado pero sin stock en sala
            first = working[0]
            nota = (
                f"Encontré \"{first['titulo']}\", pero actualmente no tiene ejemplares disponibles en sala "
                f"(cuenta con {int(first['stock_venta'])} unidad(es) para compra)."
            )
            return working, nota
        else:
            return [], "Ninguno de los títulos coincidentes tiene ejemplares disponibles en sala en este momento."

    elif filters.solo_venta and not filters.solo_sala:
        in_venta = [b for b in working if int(b.get("stock_venta", 0)) > 0]
        if in_venta:
            working = in_venta
        elif len(working) <= 2:
            first = working[0]
            nota = (
                f"Encontré \"{first['titulo']}\", pero actualmente está agotado para compra "
                f"(tiene {int(first['stock_sala'])} ejemplar(es) disponibles para lectura en sala)."
            )
            return working, nota
        else:
            return [], "Ninguno de los títulos coincidentes tiene stock disponible para compra en este momento."

    # Filtros de precio
    if filters.precio_min is not None:
        working = [b for b in working if _to_decimal(b.get("precio_venta")) >= filters.precio_min]
    if filters.precio_max is not None:
        working = [b for b in working if _to_decimal(b.get("precio_venta")) <= filters.precio_max]

    if not working and (filters.precio_min is not None or filters.precio_max is not None):
        rango_txt = _describe_price_filter(filters)
        return [], f"Encontré títulos relacionados, pero ninguno entra en el presupuesto solicitado ({rango_txt})."

    # Orden explícito por precio
    if filters.orden_precio == "asc":
        working.sort(key=lambda b: (_to_decimal(b.get("precio_venta")), str(b.get("titulo", ""))))
    elif filters.orden_precio == "desc":
        working.sort(key=lambda b: (-_to_decimal(b.get("precio_venta")), str(b.get("titulo", ""))))

    return working, nota


def _describe_price_filter(filters: ChatFilters) -> str:
    if filters.precio_min is not None and filters.precio_max is not None:
        return f"entre {_format_money(filters.precio_min)} y {_format_money(filters.precio_max)} Bs"
    if filters.precio_max is not None:
        return f"hasta {_format_money(filters.precio_max)} Bs"
    if filters.precio_min is not None:
        return f"desde {_format_money(filters.precio_min)} Bs"
    return ""


def search_books(mensaje: str) -> tuple[list[dict[str, Any]], list[str]]:
    """
    Interfaz compatible de búsqueda de catálogo (SQL parametrizado + ranking híbrido TF-IDF/fuzzy).
    """
    filters = extract_filters(mensaje)
    keywords = extract_keywords(mensaje)
    rows, _, _, _ = _search_catalog_detailed(mensaje, filters, keywords)
    return rows, keywords


def _search_catalog_detailed(
    mensaje: str,
    filters: ChatFilters,
    keywords: list[str],
    limit: int = 8,
) -> tuple[list[dict[str, Any]], bool, str | None, list[str]]:
    """
    Ejecuta búsqueda híbrida de catálogo:
    1) ISBN directo si aplica.
    2) Si no hay keywords -> consulta SQL filtrada por disponibilidad/precio.
    3) Consulta SQL ILIKE parametrizada; si devuelve filas -> re-ordena con TF-IDF + field boosting.
    4) Si SQL ILIKE devuelve 0 filas -> carga catálogo y ejecuta TF-IDF (word + char_wb) + fuzzy matching.
    Devuelve: (libros, usado_fuzzy, sugerencia_typo_o_nota, categorias_disponibles).
    """
    if filters.isbn:
        rows = _query_book_by_isbn(filters.isbn)
        filtered, nota = _apply_structured_filters(rows, filters)
        return filtered[:limit], False, nota, []

    if not keywords:
        rows = _query_books_filtered(filters, limit=5 if filters.orden_precio is None and filters.precio_max is None else limit)
        return rows[:limit], False, None, []

    # Paso 1: SQL ILIKE parametrizado
    sql_rows = _query_books_ilike(keywords, filters, limit=24)

    if sql_rows:
        # Re-ordenar candidatos con TF-IDF + ponderación de campos
        scored = rank_books_hybrid(mensaje, sql_rows, keywords, min_score=0.0, limit=24)
        ranked_books = [item.book for item in scored] if scored else sql_rows
        filtered, nota = _apply_structured_filters(ranked_books, filters)
        return filtered[:limit], False, nota, []

    # Paso 2: Fallback inteligente con TF-IDF char_wb + difflib sobre catálogo (typos/raíces)
    catalog = _load_full_catalog()
    categorias = sorted({str(b.get("categoria", "")).strip() for b in catalog if b.get("categoria")})
    if not catalog:
        return [], False, None, []

    scored_fuzzy = rank_books_hybrid(mensaje, catalog, keywords, min_score=0.20, limit=limit)
    if scored_fuzzy:
        fuzzy_books = [item.book for item in scored_fuzzy]
        filtered, nota = _apply_structured_filters(fuzzy_books, filters)
        if filtered:
            return filtered[:limit], True, nota, categorias
        return [], True, nota, categorias

    closest = suggest_closest_term(keywords, catalog)
    return [], False, closest, categorias


def _resolve_tz() -> tzinfo | None:
    cleaned = settings.app_timezone.strip()
    if not cleaned:
        return None
    try:
        return ZoneInfo(cleaned)
    except ZoneInfoNotFoundError:
        if cleaned == "America/La_Paz":
            return timezone(timedelta(hours=-4), name="BOT")
        return None


_DIAS_NOMBRES = {
    1: "Lunes",
    2: "Martes",
    3: "Miércoles",
    4: "Jueves",
    5: "Viernes",
    6: "Sábado",
    7: "Domingo",
}


def _format_horario_dia(item: dict[str, Any]) -> str:
    if not item.get("abierto", True):
        return "Cerrado"
    if item.get("abierto_todo_el_dia", False):
        return "Abierto todo el día (24 h)"
    return f"{str(item.get('hora_apertura', '08:30'))[:5]} – {str(item.get('hora_cierre', '20:30'))[:5]}"


def _format_horarios_resumen(horarios: list[dict[str, Any]] | None) -> str:
    if not horarios:
        return "- Lunes a Viernes: 08:30 – 20:30\n- Sábados: 09:30 – 19:00"
    ordenados = sorted(horarios, key=lambda h: int(h.get("dia_semana", 1)))
    if all(bool(h.get("abierto", True)) and bool(h.get("abierto_todo_el_dia", False)) for h in ordenados) and len(ordenados) == 7:
        return "- Lunes a Domingo: Abierto todo el día (24 h)"
    lineas: list[str] = []
    i = 0
    while i < len(ordenados):
        txt = _format_horario_dia(ordenados[i])
        j = i
        while j + 1 < len(ordenados) and _format_horario_dia(ordenados[j + 1]) == txt:
            j += 1
        d_ini = _DIAS_NOMBRES.get(int(ordenados[i].get("dia_semana", 1)), "")
        d_fin = _DIAS_NOMBRES.get(int(ordenados[j].get("dia_semana", 1)), "")
        rango = d_ini if i == j else f"{d_ini} a {d_fin}"
        lineas.append(f"- {rango}: {txt}")
        i = j + 1
    return "\n".join(lineas)


def _closing_status_note(
    tarifas: dict[str, str],
    now_override: datetime | None = None,
    horarios: list[dict[str, Any]] | None = None,
) -> str:
    """Genera un aviso breve según la hora local real de Biblioteca Patolandia y el horario vigente."""
    tz = _resolve_tz()
    ahora = now_override or (datetime.now(tz) if tz is not None else datetime.now())
    dia_iso = ahora.weekday() + 1  # 1=lun .. 7=dom

    if horarios:
        item = next((h for h in horarios if int(h.get("dia_semana", 0)) == dia_iso), None)
        if item is not None:
            if not item.get("abierto", True):
                return f"Estado actual: hoy {_DIAS_NOMBRES.get(dia_iso, '').lower()} la sala permanece cerrada."
            if item.get("abierto_todo_el_dia", False):
                return "Estado actual: abierto todo el día (24 h); los pases por hora y hasta el cierre vencen a las 23:59."
            apertura_str = str(item.get("hora_apertura", "08:30"))[:5]
            cierre_str = str(item.get("hora_cierre", "20:30"))[:5]
            try:
                apertura_h, apertura_m = [int(p) for p in apertura_str.split(":")]
                ch, cm = [int(p) for p in cierre_str.split(":")]
            except Exception:
                apertura_h, apertura_m, ch, cm = 8, 30, 20, 30
            apertura_dt = ahora.replace(hour=apertura_h, minute=apertura_m, second=0, microsecond=0)
            cierre_dt = ahora.replace(hour=ch, minute=cm, second=0, microsecond=0)
            if ahora >= cierre_dt:
                return (
                    f"Estado actual: la sala ya cerró hoy ({cierre_str}). "
                    "Los pases por hora o hasta el cierre no se emiten después del cierre porque no se guardan para mañana; "
                    "la suscripción mensual sí puede emitirse en cualquier momento."
                )
            if ahora < apertura_dt:
                return f"Estado actual: abrimos hoy a las {apertura_str} y cerramos a las {cierre_str}."
            restantes_min = max(0, int((cierre_dt - ahora).total_seconds() // 60))
            if restantes_min <= 90:
                return (
                    f"Estado actual: hoy cerramos a las {cierre_str} (quedan aprox. {restantes_min} min). "
                    "Ten en cuenta que cualquier pase por hora o hasta el cierre termina a esa hora."
                )
            return f"Estado actual: abierto hoy hasta las {cierre_str} (quedan aprox. {restantes_min // 60} h {restantes_min % 60:02d} min)."

    weekday = ahora.weekday()
    if weekday == 6:
        return "Estado actual: hoy domingo la sala no tiene horario regular (atendemos de lunes a viernes 08:30–20:30 y sábados 09:30–19:00)."

    cierre_str = tarifas.get("cierre_sabado", "19:00") if weekday == 5 else tarifas.get("cierre_semana", "20:30")
    try:
        ch, cm = [int(p) for p in cierre_str[:5].split(":")]
    except Exception:
        ch, cm = (19, 0) if weekday == 5 else (20, 30)

    cierre_dt = ahora.replace(hour=ch, minute=cm, second=0, microsecond=0)
    apertura_h, apertura_m = (9, 30) if weekday == 5 else (8, 30)
    apertura_dt = ahora.replace(hour=apertura_h, minute=apertura_m, second=0, microsecond=0)

    if ahora >= cierre_dt:
        return (
            f"Estado actual: la sala ya cerró hoy ({cierre_str}). "
            "Los pases por hora o hasta el cierre no se emiten después del cierre porque no se guardan para mañana; "
            "la suscripción mensual sí puede emitirse en cualquier momento."
        )
    if ahora < apertura_dt:
        return f"Estado actual: abrimos hoy a las {apertura_h:02d}:{apertura_m:02d} y cerramos a las {cierre_str}."

    restantes_min = max(0, int((cierre_dt - ahora).total_seconds() // 60))
    if restantes_min <= 90:
        return (
            f"Estado actual: hoy cerramos a las {cierre_str} (quedan aprox. {restantes_min} min). "
            "Ten en cuenta que cualquier pase por hora o hasta el cierre termina a esa hora."
        )
    return f"Estado actual: abierto hoy hasta las {cierre_str} (quedan aprox. {restantes_min // 60} h {restantes_min % 60:02d} min)."


def _format_tarifas_short(tarifas: dict[str, str]) -> str:
    return (
        f"Tarifas de sala de lectura: pase por hora {tarifas['por_hora']} Bs, "
        f"pase hasta el cierre {tarifas['por_dia']} Bs y suscripción mensual {tarifas['mensual']} Bs."
    )


def _format_tarifas_detailed(
    tarifas: dict[str, str],
    filters: ChatFilters,
    horarios: list[dict[str, Any]] | None = None,
) -> str:
    cierre_semana = tarifas.get("cierre_semana", "20:30")
    cierre_sabado = tarifas.get("cierre_sabado", "19:00")
    cierre_desc = (
        "la hora de cierre configurada del día"
        if horarios
        else f"el cierre de hoy ({cierre_semana} L–V / {cierre_sabado} sáb)"
    )
    partes: list[str] = []

    if filters.horas_solicitadas is not None:
        horas = filters.horas_solicitadas
        total = _to_decimal(tarifas["por_hora"]) * Decimal(horas)
        etiqueta = "hora" if horas == 1 else "horas"
        partes.append(
            f"Para {horas} {etiqueta} en sala de lectura, el costo es de {_format_money(total)} Bs "
            f"(a {tarifas['por_hora']} Bs por hora)."
        )
        if total >= _to_decimal(tarifas["por_dia"]):
            partes.append(
                f"Consejo: el pase hasta el cierre cuesta {tarifas['por_dia']} Bs y te da acceso desde la compra "
                f"hasta {cierre_desc}, por lo que te conviene más si planeas quedarte varias horas."
            )
    else:
        partes.append("Tarifas vigentes de la sala de lectura:")
        partes.append(f"- Pase por hora: {tarifas['por_hora']} Bs por cada hora contratada.")
        partes.append(f"- Pase hasta el cierre: {tarifas['por_dia']} Bs (acceso desde la compra hasta el cierre del mismo día).")
        partes.append(f"- Suscripción mensual: {tarifas['mensual']} Bs (vigente durante 30 días).")

    cond_cierre = f"({cierre_semana} L–V / {cierre_sabado} sáb)" if not horarios else "del mismo día"
    partes.append(
        f"\nCondiciones de uso: los pases por hora permiten pausar el tiempo en salidas temporales y vencen a la hora de cierre {cond_cierre}; "
        f"el pase hasta el cierre también termina a esa hora y no se guarda para el día siguiente. El mensual dura 30 días corridos desde su emisión."
    )
    partes.append(f"\n{_closing_status_note(tarifas, horarios=horarios)}")
    return "\n".join(partes)


def _format_single_book_detail(book: dict[str, Any], prefix: str = "") -> str:
    titulo = str(book["titulo"])
    autor = str(book["autor"])
    precio = _format_money(book["precio_venta"])
    stock_venta = int(book["stock_venta"])
    stock_sala = int(book["stock_sala"])
    categoria = str(book.get("categoria") or "").strip()
    descripcion = str(book.get("descripcion") or "").strip()

    disponibilidad_partes: list[str] = []
    if stock_venta > 0:
        disponibilidad_partes.append(f"{stock_venta} para compra")
    else:
        disponibilidad_partes.append("agotado para compra")
    if stock_sala > 0:
        disponibilidad_partes.append(f"{stock_sala} para lectura en sala")
    else:
        disponibilidad_partes.append("sin ejemplares en sala")

    cat_txt = f" ({categoria})" if categoria else ""
    base = (
        f"{prefix}\"{titulo}\" de {autor}{cat_txt} tiene un precio de {precio} Bs. "
        f"Disponibilidad actual: {', '.join(disponibilidad_partes)}."
    )
    if descripcion:
        base += f"\n\nSinopsis: {descripcion}"
    return base


def _dominant_category(books: list[dict[str, Any]]) -> str | None:
    cats = [str(b.get("categoria") or "").strip() for b in books if b.get("categoria")]
    if not cats:
        return None
    most_common, count = Counter(cats).most_common(1)[0]
    if count >= max(1, len(cats) // 2):
        return most_common
    return None


def _build_dynamic_suggestions(
    intent: str,
    books: list[dict[str, Any]],
    filters: ChatFilters,
    categorias: list[str] | None = None,
) -> list[str]:
    if intent in ("saludo", "ayuda", "limitaciones") or intent.startswith("guardrail:"):
        return [
            "Libros más vendidos",
            "¿Qué categorías tienen?",
            "Disponibles en sala",
            "Tarifas de sala de lectura",
        ]

    if intent == "horarios_ubicacion":
        return [
            "Tarifas de sala de lectura",
            "Libros disponibles en sala",
            "Libros más vendidos",
        ]

    if intent == "listar_autores" and categorias:
        return [f"Libros de {autor}" for autor in categorias[:4]]

    if intent == "tarifas_y_pases":
        return [
            "Libros disponibles en sala",
            "Horarios y ubicación",
            "Libros más vendidos",
            "¿Qué categorías tienen?",
        ]

    if intent == "listar_categorias" and categorias:
        return [f"Libros de {cat}" for cat in categorias[:4]]

    if not books:
        if categorias:
            return [f"Libros de {cat}" for cat in categorias[:3]] + ["Libros más vendidos"]
        return [
            "¿Qué categorías tienen?",
            "Libros más vendidos",
            "Libros disponibles en sala",
        ]

    if len(books) == 1:
        titulo = str(books[0]["titulo"])
        short_title = titulo.split(":")[0].split("(")[0].strip()
        sugerencias = [f"Libros parecidos a {short_title}"]
        if int(books[0].get("stock_sala", 0)) > 0:
            sugerencias.append("Tarifas de sala de lectura")
        cat = str(books[0].get("categoria") or "").strip()
        if cat:
            sugerencias.append(f"Más libros de {cat}")
        return sugerencias[:3]

    sugerencias = []
    if filters.orden_precio != "asc":
        sugerencias.append("¿Cuál es el más barato?")
    if not filters.solo_sala:
        sugerencias.append("Solo disponibles en sala")
    if not filters.solo_venta:
        sugerencias.append("Solo para comprar")
    sugerencias.append("Háblame del primero")
    return sugerencias[:4]


def build_deterministic_fallback(
    libros: list[dict[str, Any]],
    tarifas: dict[str, str],
    had_keywords: bool,
) -> str:
    """Construye una respuesta determinística compatible en español sin depender de LLM externo."""
    tarifas_texto = _format_tarifas_short(tarifas)

    if not libros:
        if had_keywords:
            return (
                "No encontré libros en el catálogo que coincidan con tu búsqueda actual. "
                f"{tarifas_texto}"
            )
        return f"Actualmente no hay ejemplares disponibles en inventario. {tarifas_texto}"

    if len(libros) == 1:
        return f"{_format_single_book_detail(libros[0])}\n\n{tarifas_texto}"

    encabezado = (
        "Estos son los libros del catálogo que coinciden con tu consulta:"
        if had_keywords
        else "Estos son algunos libros disponibles en nuestro catálogo:"
    )
    lineas = [
        f"- {libro['titulo']} ({libro['autor']}): {libro['precio_venta']} Bs | "
        f"Stock venta: {libro['stock_venta']} | Stock sala: {libro['stock_sala']}"
        for libro in libros
    ]
    return f"{encabezado}\n" + "\n".join(lineas) + f"\n\n{tarifas_texto}"


def _build_catalog_response(
    books: list[dict[str, Any]],
    filters: ChatFilters,
    tarifas: dict[str, str],
    had_keywords: bool,
    used_fuzzy: bool,
    note_or_suggestion: str | None,
    categorias: list[str],
) -> str:
    """Genera una respuesta natural en español basada en resultados reales sin repetir tablas crudas."""
    if not books:
        partes: list[str] = []
        if note_or_suggestion and ("Ninguno" in note_or_suggestion or "presupuesto" in note_or_suggestion):
            partes.append(note_or_suggestion)
        else:
            partes.append("No encontré títulos en el catálogo que coincidan exactamente con tu consulta.")
            if note_or_suggestion:
                partes.append(f"¿Quisiste buscar \"{note_or_suggestion}\"?")
        if categorias:
            partes.append(f"Categorías disponibles actualmente: {', '.join(categorias)}.")
        if filters.pide_tarifas:
            partes.append(_format_tarifas_short(tarifas))
        return "\n\n".join(partes)

    if len(books) == 1:
        prefix = ""
        if note_or_suggestion:
            texto = note_or_suggestion
        else:
            if used_fuzzy:
                prefix = "Encontré una coincidencia muy cercana: "
            texto = _format_single_book_detail(books[0], prefix=prefix)
        if filters.pide_tarifas:
            texto += f"\n\n{_format_tarifas_short(tarifas)}"
        return texto

    # Múltiples libros: resumen conciso + destacado (las tarjetas del frontend muestran cada ítem)
    precios = [_to_decimal(b["precio_venta"]) for b in books]
    precio_min = _format_money(min(precios))
    precio_max = _format_money(max(precios))
    destacado = books[0]

    partes = []
    if note_or_suggestion:
        partes.append(note_or_suggestion)
    elif used_fuzzy:
        partes.append(
            f"No hubo coincidencia exacta, pero encontré {len(books)} títulos muy cercanos a tu búsqueda "
            f"(entre {precio_min} Bs y {precio_max} Bs)."
        )
    elif filters.orden_precio == "asc":
        partes.append(
            f"Ordené {len(books)} opciones de menor a mayor precio: la más económica es "
            f"\"{destacado['titulo']}\" ({destacado['autor']}) a {_format_money(destacado['precio_venta'])} Bs."
        )
    elif filters.orden_precio == "desc":
        partes.append(
            f"Ordené {len(books)} opciones de mayor a menor precio: encabeza "
            f"\"{destacado['titulo']}\" ({destacado['autor']}) a {_format_money(destacado['precio_venta'])} Bs."
        )
    elif filters.solo_sala and not filters.solo_venta:
        partes.append(
            f"Encontré {len(books)} libros disponibles para lectura en sala "
            f"(precios de compra entre {precio_min} Bs y {precio_max} Bs). "
            f"Destaca \"{destacado['titulo']}\" de {destacado['autor']} ({int(destacado['stock_sala'])} en sala)."
        )
    elif filters.solo_venta and not filters.solo_sala:
        partes.append(
            f"Encontré {len(books)} libros disponibles para compra "
            f"(entre {precio_min} Bs y {precio_max} Bs). "
            f"Destaca \"{destacado['titulo']}\" de {destacado['autor']} a {_format_money(destacado['precio_venta'])} Bs."
        )
    elif filters.precio_min is not None or filters.precio_max is not None:
        rango_txt = _describe_price_filter(filters)
        partes.append(
            f"Encontré {len(books)} libros {rango_txt}. "
            f"Destaca \"{destacado['titulo']}\" de {destacado['autor']} a {_format_money(destacado['precio_venta'])} Bs."
        )
    elif had_keywords:
        partes.append(
            f"Encontré {len(books)} libros relacionados con tu búsqueda "
            f"(precios entre {precio_min} Bs y {precio_max} Bs). "
            f"La coincidencia principal es \"{destacado['titulo']}\" de {destacado['autor']} a {_format_money(destacado['precio_venta'])} Bs."
        )
    else:
        partes.append(
            f"Aquí tienes {len(books)} libros disponibles en nuestro catálogo "
            f"(entre {precio_min} Bs y {precio_max} Bs)."
        )

    partes.append("Puedes hacer clic en cualquiera de las tarjetas de abajo para ver la ficha completa o pedirme el más barato, solo en sala o títulos similares.")

    if filters.pide_tarifas:
        partes.append(_format_tarifas_short(tarifas))

    return "\n\n".join(partes)


def _handle_seguimiento(
    mensaje: str,
    filters: ChatFilters,
    context: ChatContext,
    tarifas: dict[str, str],
) -> tuple[str, list[dict[str, Any]], ChatContext, list[str]]:
    """Resuelve preguntas de seguimiento multi-turno usando el contexto de la consulta anterior."""
    prev_books = _load_books_by_ids(context.ultimos_libro_ids) if context.has_books else []

    # 1. "Algo parecido al primero / a ese"
    if filters.pide_similares and prev_books:
        idx = filters.referencia_ordinal if filters.referencia_ordinal is not None else 0
        if idx < 0:
            idx = len(prev_books) - 1
        anchor = prev_books[min(max(idx, 0), len(prev_books) - 1)]
        catalog = _load_full_catalog()
        cooc = _query_cooccurring_books(int(anchor["id"]))
        similares = find_similar_books(anchor, catalog, cooc, limit=5)
        filtered, _ = _apply_structured_filters(similares, filters)
        similares = filtered or similares
        if similares:
            respuesta = (
                f"Si te interesa \"{anchor['titulo']}\" ({anchor['autor']}), estos {len(similares)} títulos guardan "
                "mayor afinidad temática y de compra en nuestro catálogo:"
            )
        else:
            respuesta = f"No encontré otros títulos similares a \"{anchor['titulo']}\" en este momento."
        new_ctx = ChatContext(
            ultimos_libro_ids=[int(b["id"]) for b in similares],
            ultima_categoria=_dominant_category(similares) or context.ultima_categoria,
            ultima_intencion="similares",
            ultima_modalidad="sala" if filters.solo_sala else ("venta" if filters.solo_venta else context.ultima_modalidad),
        )
        return respuesta, similares, new_ctx, _build_dynamic_suggestions("similares", similares, filters)

    # 2. Referencia ordinal ("háblame del primero", "cuánto cuesta el segundo")
    if filters.referencia_ordinal is not None and prev_books:
        idx = filters.referencia_ordinal
        if idx < 0:
            idx = len(prev_books) - 1
        if 0 <= idx < len(prev_books):
            selected = prev_books[idx]
            respuesta = _format_single_book_detail(selected)
            if filters.pide_tarifas:
                respuesta += f"\n\n{_format_tarifas_short(tarifas)}"
            new_ctx = ChatContext(
                ultimos_libro_ids=[int(selected["id"])],
                ultima_categoria=str(selected.get("categoria") or "") or context.ultima_categoria,
                ultima_intencion="seguimiento",
                ultima_modalidad=context.ultima_modalidad,
            )
            return respuesta, [selected], new_ctx, _build_dynamic_suggestions("busqueda_catalogo", [selected], filters)

    # 3. "Muéstrame otros / más opciones"
    if filters.pide_otros:
        if context.ultima_categoria:
            otros = _query_books_by_category(
                context.ultima_categoria,
                exclude_ids=context.ultimos_libro_ids,
                filters=filters,
                limit=5,
            )
            if otros:
                respuesta = f"Aquí tienes otras {len(otros)} opciones de la categoría {context.ultima_categoria}:"
                new_ctx = ChatContext(
                    ultimos_libro_ids=[int(b["id"]) for b in otros],
                    ultima_categoria=context.ultima_categoria,
                    ultima_intencion="seguimiento",
                    ultima_modalidad="sala" if filters.solo_sala else ("venta" if filters.solo_venta else context.ultima_modalidad),
                )
                return respuesta, otros, new_ctx, _build_dynamic_suggestions("busqueda_catalogo", otros, filters)

        otros = _query_bestsellers(filters, exclude_ids=context.ultimos_libro_ids, limit=5)
        if otros:
            respuesta = f"Te muestro otras {len(otros)} opciones destacadas del catálogo:"
            new_ctx = ChatContext(
                ultimos_libro_ids=[int(b["id"]) for b in otros],
                ultima_categoria=_dominant_category(otros),
                ultima_intencion="seguimiento",
                ultima_modalidad=context.ultima_modalidad,
            )
            return respuesta, otros, new_ctx, _build_dynamic_suggestions("busqueda_catalogo", otros, filters)

        return (
            "Ya te mostré todas las opciones disponibles para esa consulta. ¿Quieres explorar otra categoría?",
            [],
            context,
            ["¿Qué categorías tienen?", "Libros más vendidos", "Tarifas de sala de lectura"],
        )

    # 4. Refinamiento sobre los libros anteriores ("¿cuál es el más barato?", "solo en sala", "menos de 100 bs")
    if prev_books:
        filtered, nota = _apply_structured_filters(prev_books, filters)
        if filters.orden_precio in ("asc", "desc") and filtered:
            top = filtered[0]
            etiqueta = "más económica" if filters.orden_precio == "asc" else "de mayor precio"
            respuesta = _format_single_book_detail(
                top,
                prefix=f"De los títulos anteriores, esta es la opción {etiqueta}:\n",
            )
            if filters.pide_tarifas:
                respuesta += f"\n\n{_format_tarifas_short(tarifas)}"
            new_ctx = ChatContext(
                ultimos_libro_ids=[int(b["id"]) for b in filtered],
                ultima_categoria=_dominant_category(filtered) or context.ultima_categoria,
                ultima_intencion="seguimiento",
                ultima_modalidad="sala" if filters.solo_sala else ("venta" if filters.solo_venta else context.ultima_modalidad),
            )
            return respuesta, filtered[:5], new_ctx, _build_dynamic_suggestions("busqueda_catalogo", filtered[:5], filters)

        respuesta = _build_catalog_response(
            filtered[:6],
            filters,
            tarifas,
            had_keywords=True,
            used_fuzzy=False,
            note_or_suggestion=nota,
            categorias=[],
        )
        new_ctx = ChatContext(
            ultimos_libro_ids=[int(b["id"]) for b in filtered[:6]],
            ultima_categoria=_dominant_category(filtered) or context.ultima_categoria,
            ultima_intencion="seguimiento",
            ultima_modalidad="sala" if filters.solo_sala else ("venta" if filters.solo_venta else context.ultima_modalidad),
        )
        return respuesta, filtered[:6], new_ctx, _build_dynamic_suggestions("busqueda_catalogo", filtered[:6], filters)

    # 5. Si solo tenía ultima_categoria, filtrar esa categoría
    if context.ultima_categoria:
        cat_books = _query_books_by_category(context.ultima_categoria, filters=filters, limit=6)
        respuesta = _build_catalog_response(
            cat_books,
            filters,
            tarifas,
            had_keywords=True,
            used_fuzzy=False,
            note_or_suggestion=None,
            categorias=[],
        )
        new_ctx = ChatContext(
            ultimos_libro_ids=[int(b["id"]) for b in cat_books],
            ultima_categoria=context.ultima_categoria,
            ultima_intencion="seguimiento",
            ultima_modalidad="sala" if filters.solo_sala else ("venta" if filters.solo_venta else context.ultima_modalidad),
        )
        return respuesta, cat_books, new_ctx, _build_dynamic_suggestions("busqueda_catalogo", cat_books, filters)

    # Fallback seguro
    rows = _query_books_filtered(filters, limit=5)
    respuesta = _build_catalog_response(rows, filters, tarifas, False, False, None, [])
    new_ctx = ChatContext(ultimos_libro_ids=[int(b["id"]) for b in rows], ultima_intencion="busqueda_catalogo")
    return respuesta, rows, new_ctx, _build_dynamic_suggestions("busqueda_catalogo", rows, filters)


def _handle_similares(
    mensaje: str,
    filters: ChatFilters,
    keywords: list[str],
    tarifas: dict[str, str],
) -> tuple[str, list[dict[str, Any]], ChatContext, list[str]]:
    """Busca un libro ancla y recomienda títulos similares por contenido TF-IDF + co-ocurrencia."""
    catalog = _load_full_catalog()
    if not catalog:
        return (
            "Actualmente no hay libros registrados en el catálogo para comparar.",
            [],
            ChatContext(ultima_intencion="similares"),
            ["Tarifas de sala de lectura"],
        )

    matches = rank_books_hybrid(mensaje, catalog, keywords, min_score=0.16, limit=1)
    if not matches:
        categorias = sorted({str(b.get("categoria", "")).strip() for b in catalog if b.get("categoria")})
        sug = suggest_closest_term(keywords, catalog)
        msg = "No logré identificar el libro de referencia para buscar similares."
        if sug:
            msg += f" ¿Te referías a \"{sug}\"?"
        return (
            msg,
            [],
            ChatContext(ultima_intencion="similares"),
            _build_dynamic_suggestions("busqueda_catalogo", [], filters, categorias),
        )

    anchor = matches[0].book
    cooc = _query_cooccurring_books(int(anchor["id"]))
    similares = find_similar_books(anchor, catalog, cooc, limit=5)
    filtered, _ = _apply_structured_filters(similares, filters)
    final_books = filtered or similares

    if not final_books:
        return (
            f"Encontré \"{anchor['titulo']}\", pero no hay otros títulos similares disponibles en este momento.",
            [anchor],
            ChatContext(ultimos_libro_ids=[int(anchor["id"])], ultima_categoria=str(anchor.get("categoria") or ""), ultima_intencion="similares"),
            ["Libros más vendidos", "¿Qué categorías tienen?"],
        )

    respuesta = (
        f"Tomando como referencia \"{anchor['titulo']}\" de {anchor['autor']} ({anchor.get('categoria', 'Catálogo')}), "
        f"te recomiendo estos {len(final_books)} títulos por afinidad temática e historial de lectores:"
    )
    if filters.pide_tarifas:
        respuesta += f"\n\n{_format_tarifas_short(tarifas)}"

    new_ctx = ChatContext(
        ultimos_libro_ids=[int(b["id"]) for b in final_books],
        ultima_categoria=_dominant_category(final_books) or str(anchor.get("categoria") or ""),
        ultima_intencion="similares",
        ultima_modalidad="sala" if filters.solo_sala else ("venta" if filters.solo_venta else None),
    )
    return respuesta, final_books, new_ctx, _build_dynamic_suggestions("similares", final_books, filters)


def _format_historial_block(historial: list[dict[str, str]] | None) -> str:
    if not historial:
        return ""
    lineas: list[str] = []
    for turno in historial[-6:]:
        rol = "Usuario" if str(turno.get("emisor") or "") == "usuario" else "Asistente"
        texto = str(turno.get("texto") or "").strip().replace("\n", " ")
        if texto:
            lineas.append(f"- {rol}: {texto[:240]}")
    if not lineas:
        return ""
    return "\n\nHistorial reciente de la conversación:\n" + "\n".join(lineas)


def _build_system_prompt(
    libros: list[dict[str, Any]],
    tarifas: dict[str, str],
    intent: str = "busqueda_catalogo",
    deterministic_answer: str = "",
    context: ChatContext | None = None,
    historial: list[dict[str, str]] | None = None,
    horarios: list[dict[str, Any]] | None = None,
) -> str:
    if libros:
        lineas: list[str] = []
        for b in libros:
            cat = str(b.get("categoria") or "").strip()
            cat_txt = f" | Categoría: {cat}" if cat else ""
            vendidos = b.get("total_vendido")
            vendidos_txt = f" | Vendidos históricos: {int(vendidos)}" if vendidos is not None else ""
            desc = str(b.get("descripcion") or "").strip()
            desc_corta = f" | Sinopsis: {desc[:180]}" if desc else ""
            lineas.append(
                f"- ID {b['id']}: {b['titulo']} — {b['autor']}{cat_txt} | "
                f"Precio: {_format_money(b['precio_venta'])} Bs | "
                f"Stock venta: {int(b['stock_venta'])} | Stock sala: {int(b['stock_sala'])}"
                f"{vendidos_txt}{desc_corta}"
            )
        catalogo_lineas = "\n".join(lineas)
    else:
        catalogo_lineas = "(Sin coincidencias encontradas en la base de datos para esta búsqueda.)"

    contexto_partes: list[str] = [f"Intención detectada: {intent}"]
    if context and context.ultima_categoria:
        contexto_partes.append(f"Categoría en contexto: {context.ultima_categoria}")
    if context and context.ultima_modalidad:
        contexto_partes.append(f"Modalidad en contexto: {context.ultima_modalidad}")

    referencia_bloque = ""
    if deterministic_answer.strip():
        referencia_bloque = (
            "\n\nResumen verificado del motor local (úsalos como hechos base; puedes redactarlo "
            "de forma más natural y cercana sin omitir ni alterar cifras, disponibilidad ni alertas):\n"
            f"{deterministic_answer.strip()}"
        )

    return (
        "Eres el asistente virtual de la librería y sala de lectura Biblioteca Patolandia. "
        "Responde siempre en español de forma clara, concisa y amable. "
        "REGLA ESTRICTA: Usa únicamente los libros, precios, stocks y tarifas reales listados abajo; "
        "nunca inventes títulos, autores, precios, cantidades ni promociones. "
        "LÍMITES DE RESPUESTA: Responde en máximo 4 oraciones o una lista breve de hasta 5 puntos. "
        "No procesas pagos, no realizas reservas en línea, no accedes a cuentas personales ni respondes temas ajenos a Biblioteca Patolandia.\n\n"
        f"{' | '.join(contexto_partes)}\n\n"
        f"Horarios de atención vigentes:\n{_format_horarios_resumen(horarios)}\n\n"
        f"Tarifas oficiales de sala de lectura (en Bs):\n"
        f"- Pase por hora: {tarifas['por_hora']} Bs (vence al cierre del mismo día)\n"
        f"- Pase hasta el cierre: {tarifas['por_dia']} Bs (solo desde la compra hasta el cierre del mismo día; no se guarda para el día siguiente)\n"
        f"- Suscripción mensual: {tarifas['mensual']} Bs (30 días corridos)\n\n"
        f"Catálogo consultado en tiempo real:\n{catalogo_lineas}"
        f"{_format_historial_block(historial)}"
        f"{referencia_bloque}"
    )


def _call_llm(mensaje: str, system_prompt: str) -> str | None:
    api_key = settings.llm_api_key.strip()
    if not api_key:
        return None

    timeout = min(float(settings.llm_timeout_seconds), 8.0)
    provider = settings.llm_provider.strip().lower()

    try:
        with httpx.Client(timeout=timeout) as client:
            if provider == "groq":
                response = client.post(
                    "https://api.groq.com/openai/v1/chat/completions",
                    headers={"Authorization": f"Bearer {api_key}"},
                    json={
                        "model": settings.llm_model,
                        "messages": [
                            {"role": "system", "content": system_prompt},
                            {"role": "user", "content": mensaje},
                        ],
                        "temperature": 0.2,
                        "max_tokens": 320,
                    },
                )
                response.raise_for_status()
                data = response.json()
                text = data["choices"][0]["message"]["content"]
                return str(text).strip() or None

            url = (
                f"https://generativelanguage.googleapis.com/v1beta/models/"
                f"{settings.llm_model}:generateContent"
            )
            response = client.post(
                url,
                headers={"x-goog-api-key": api_key},
                json={
                    "systemInstruction": {"parts": [{"text": system_prompt}]},
                    "contents": [{"role": "user", "parts": [{"text": mensaje}]}],
                    "generationConfig": {"temperature": 0.2, "maxOutputTokens": 320},
                },
            )
            response.raise_for_status()
            data = response.json()
            candidates = data.get("candidates", [])
            if candidates:
                parts = candidates[0].get("content", {}).get("parts", [])
                text = "".join(str(p.get("text", "")) for p in parts).strip()
                return text or None
            logger.warning("LLM (%s/%s) devolvió respuesta sin candidatos; usando fallback local.", provider, settings.llm_model)
    except httpx.TimeoutException:
        logger.warning("Timeout al consultar LLM (%s/%s) tras %.1fs; usando fallback local.", provider, settings.llm_model, timeout)
        return None
    except httpx.HTTPStatusError as exc:
        logger.warning(
            "Error HTTP %s del proveedor LLM (%s/%s); usando fallback local.",
            exc.response.status_code,
            provider,
            settings.llm_model,
        )
        return None
    except Exception as exc:
        logger.warning("Error inesperado llamando al LLM (%s/%s): %s; usando fallback local.", provider, settings.llm_model, type(exc).__name__)
        return None

    return None


def answer_chat(
    mensaje: str,
    tarifas_input: dict[str, Any] | None = None,
    contexto_input: dict[str, Any] | None = None,
    historial_input: list[dict[str, str]] | None = None,
    horarios_input: list[dict[str, Any]] | None = None,
) -> dict[str, Any]:
    """
    Motor conversacional local (NLP + scikit-learn + SQL de solo lectura):
    - Clasifica intención y extrae filtros estructurados (precio, stock, ISBN, modalidad, horas).
    - Soporta seguimiento multi-turno usando contexto opcional.
    - Ejecuta búsqueda híbrida SQL + TF-IDF (word + char_wb) + fuzzy matching y recomendaciones por ventas reales.
    - Si LLM_API_KEY está configurada, puede enriquecer la redacción con timeout <= 8s y fallback determinístico.
    """
    tarifas = _resolve_tarifas(tarifas_input)
    context = ChatContext.from_dict(contexto_input)
    filters = extract_filters(mensaje)
    keywords = extract_keywords(mensaje)
    intent, _ = classify_intent(mensaje, filters, keywords, context)

    raw_books: list[dict[str, Any]] = []
    deterministic_answer: str
    new_context = ChatContext(ultima_intencion=intent)
    sugerencias: list[str] = []

    if intent.startswith("guardrail:"):
        motivo = intent.split(":", 1)[1]
        if motivo == "prompt_injection":
            deterministic_answer = (
                "Por seguridad, mantengo mis reglas internas de consulta. "
                "Solo puedo ayudarte con información real del catálogo de Biblioteca Patolandia, disponibilidad, precios y pases de sala de lectura."
            )
        elif motivo == "accion_no_soportada":
            deterministic_answer = (
                "Por este chat solo puedo informar disponibilidad, precios y reglas del servicio; no proceso pagos en línea, reservas ni operaciones administrativas o privadas.\n\n"
                "Para comprar ejemplares, emitir un pase o consultar tu cuenta, acércate al mostrador de atención en Biblioteca Patolandia."
            )
        else:
            deterministic_answer = (
                "Mi alcance está limitado exclusivamente a Biblioteca Patolandia (búsqueda de libros, stock para compra o sala, recomendaciones, horarios y tarifas de lectura).\n\n"
                "No respondo consultas generales ajenas a la librería. ¿Deseas buscar algún título, autor o tarifa?"
            )
        sugerencias = _build_dynamic_suggestions(intent, [], filters)

    elif intent == "limitaciones":
        deterministic_answer = (
            "Alcance y limitaciones del Asistente Editorial:\n"
            "- Qué sí hago: buscar títulos, autores e ISBN en tiempo real, filtrar por presupuesto o disponibilidad (compra/sala), recomendar los más vendidos o similares, e informar tarifas y horarios.\n"
            "- Limitaciones: muestro hasta 5 recomendaciones por respuesta, no invento libros fuera del catálogo, no proceso pagos ni reservas en línea, no consulto cuentas personales/ventas internas ni respondo temas ajenos a la librería."
        )
        sugerencias = _build_dynamic_suggestions("limitaciones", [], filters)

    elif intent == "horarios_ubicacion":
        deterministic_answer = (
            "Horarios y ubicación de Biblioteca Patolandia:\n"
            f"{_format_horarios_resumen(horarios_input)}\n"
            "- Dirección: Zona Sopocachi, Calle Pedro Salazar · La Paz, Bolivia\n\n"
            f"{_closing_status_note(tarifas, horarios=horarios_input)}\n\n"
            f"{_format_tarifas_short(tarifas)}"
        )
        sugerencias = _build_dynamic_suggestions("horarios_ubicacion", [], filters)

    elif intent == "listar_autores":
        authors = _query_authors_summary(limit=10)
        autores_nombres = [str(r["autor"]) for r in authors if r.get("autor")]
        if authors:
            lineas = [
                f"- {r['autor']}: {int(r['total_libros'])} "
                f"{'título' if int(r['total_libros']) == 1 else 'títulos'}"
                for r in authors
            ]
            deterministic_answer = (
                "Algunos de los autores destacados en nuestro catálogo:\n"
                + "\n".join(lineas)
                + "\n\nPuedes preguntarme por cualquier autor para ver sus libros y precios."
            )
        else:
            deterministic_answer = "Actualmente no hay autores registrados en el catálogo."
        sugerencias = _build_dynamic_suggestions("listar_autores", [], filters, autores_nombres)

    elif intent == "saludo":
        deterministic_answer = (
            "¡Hola! Bienvenido a Biblioteca Patolandia. "
            "Puedo ayudarte a buscar libros por título, autor, categoría o presupuesto, consultar stock para compra o sala, "
            "recomendar los más vendidos o títulos similares, e informarte sobre las tarifas de sala de lectura."
        )
        sugerencias = _build_dynamic_suggestions("saludo", [], filters)

    elif intent == "ayuda":
        deterministic_answer = (
            "Puedo responder consultas reales del catálogo y la sala de lectura sin esperas. Por ejemplo:\n"
            "- Buscar por tema, autor o ISBN (ej. \"libros de programación\", \"Gabriel García Márquez\").\n"
            "- Filtrar por presupuesto o disponibilidad (ej. \"novelas de menos de 100 Bs en sala\").\n"
            "- Recomendar los más vendidos o libros parecidos a uno que te haya gustado.\n"
            "- Informar tarifas y reglas de los pases de sala (por hora, hasta el cierre y mensual).\n"
            "- Responder preguntas de seguimiento como \"¿cuál es el más barato?\" o \"háblame del primero\"."
        )
        sugerencias = _build_dynamic_suggestions("ayuda", [], filters)

    elif intent == "tarifas_y_pases":
        deterministic_answer = _format_tarifas_detailed(tarifas, filters, horarios=horarios_input)
        sugerencias = _build_dynamic_suggestions("tarifas_y_pases", [], filters)

    elif intent == "listar_categorias":
        summary = _query_categories_summary()
        categorias = [str(r["categoria"]) for r in summary if r.get("categoria")]
        if summary:
            lineas = [
                f"- {r['categoria']}: {int(r['total_libros'])} títulos "
                f"(desde {_format_money(r['precio_min'])} Bs)"
                for r in summary
            ]
            deterministic_answer = (
                "Estas son las categorías disponibles actualmente en nuestro catálogo:\n"
                + "\n".join(lineas)
                + "\n\nElige una categoría o pregúntame por un tema, autor o presupuesto."
            )
        else:
            deterministic_answer = "Actualmente no hay categorías registradas en el catálogo."
        sugerencias = _build_dynamic_suggestions("listar_categorias", [], filters, categorias)

    elif intent == "mas_vendidos":
        raw_books = _query_bestsellers(filters, keywords=keywords, limit=5)
        if raw_books:
            top = raw_books[0]
            vendidos_top = int(top.get("total_vendido") or 0)
            sufijo_tema = f" en tu búsqueda" if keywords else ""
            if vendidos_top > 0:
                deterministic_answer = (
                    f"Según nuestro historial real de ventas, estos son los {len(raw_books)} libros más vendidos{sufijo_tema}. "
                    f"Encabeza \"{top['titulo']}\" de {top['autor']} ({_format_money(top['precio_venta'])} Bs, {vendidos_top} unidades vendidas)."
                )
            else:
                deterministic_answer = (
                    f"Te recomiendo estos {len(raw_books)} títulos destacados disponibles en nuestro catálogo. "
                    f"Encabeza \"{top['titulo']}\" de {top['autor']} a {_format_money(top['precio_venta'])} Bs."
                )
            if filters.pide_tarifas:
                deterministic_answer += f"\n\n{_format_tarifas_short(tarifas)}"
        else:
            deterministic_answer = "No encontré libros disponibles con esos criterios en este momento."
        new_context = ChatContext(
            ultimos_libro_ids=[int(b["id"]) for b in raw_books],
            ultima_categoria=_dominant_category(raw_books),
            ultima_intencion="mas_vendidos",
            ultima_modalidad="sala" if filters.solo_sala else ("venta" if filters.solo_venta else None),
        )
        sugerencias = _build_dynamic_suggestions("mas_vendidos", raw_books, filters)

    elif intent == "similares":
        deterministic_answer, raw_books, new_context, sugerencias = _handle_similares(
            mensaje, filters, keywords, tarifas
        )

    elif intent == "seguimiento":
        deterministic_answer, raw_books, new_context, sugerencias = _handle_seguimiento(
            mensaje, filters, context, tarifas
        )

    else:
        raw_books, used_fuzzy, note_or_suggestion, categorias = _search_catalog_detailed(
            mensaje, filters, keywords, limit=MAX_RECOMMENDED_BOOKS
        )
        deterministic_answer = _build_catalog_response(
            raw_books,
            filters,
            tarifas,
            had_keywords=len(keywords) > 0,
            used_fuzzy=used_fuzzy,
            note_or_suggestion=note_or_suggestion,
            categorias=categorias,
        )
        new_context = ChatContext(
            ultimos_libro_ids=[int(b["id"]) for b in raw_books],
            ultima_categoria=_dominant_category(raw_books),
            ultima_intencion="busqueda_catalogo",
            ultima_modalidad="sala" if filters.solo_sala else ("venta" if filters.solo_venta else None),
        )
        sugerencias = _build_dynamic_suggestions("busqueda_catalogo", raw_books, filters, categorias)

    libros_recomendados = [_serialize_book(row) for row in raw_books[:MAX_RECOMMENDED_BOOKS]]

    # Solo invoca LLM externo cuando aporta valor conversacional; omite intenciones cerradas y pasa contexto completo
    llm_respuesta: str | None = None
    if settings.llm_api_key.strip() and intent not in LLM_SKIP_INTENTS:
        system_prompt = _build_system_prompt(
            raw_books,
            tarifas,
            intent=intent,
            deterministic_answer=deterministic_answer,
            context=new_context,
            historial=historial_input,
            horarios=horarios_input,
        )
        llm_respuesta = _call_llm(mensaje, system_prompt)

    return {
        "respuesta": llm_respuesta or deterministic_answer,
        "libros_recomendados": libros_recomendados,
        "sugerencias": sugerencias,
        "contexto": new_context.to_dict(),
    }
