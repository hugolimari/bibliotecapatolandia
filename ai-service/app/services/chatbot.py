from __future__ import annotations

from decimal import Decimal
import re
from typing import Any
import unicodedata

import httpx

from app.config import settings
from app.db import fetch_all_dicts

SPANISH_STOPWORDS = {
    "a",
    "al",
    "algo",
    "algun",
    "alguna",
    "algunas",
    "alguno",
    "algunos",
    "buenas",
    "buenos",
    "busco",
    "como",
    "con",
    "cual",
    "cuales",
    "cuanto",
    "cuesta",
    "cuestan",
    "de",
    "del",
    "dia",
    "dias",
    "disponible",
    "disponibles",
    "el",
    "ella",
    "ellas",
    "ellos",
    "en",
    "es",
    "esa",
    "esas",
    "ese",
    "esos",
    "esta",
    "estan",
    "estas",
    "este",
    "estos",
    "hay",
    "hola",
    "hora",
    "horas",
    "la",
    "las",
    "leer",
    "libro",
    "libros",
    "lo",
    "los",
    "me",
    "mensual",
    "necesito",
    "noches",
    "o",
    "para",
    "pase",
    "pases",
    "por",
    "precio",
    "precios",
    "puede",
    "pueden",
    "que",
    "quiero",
    "recomendar",
    "recomiendas",
    "recomiendan",
    "sala",
    "se",
    "sobre",
    "son",
    "su",
    "sus",
    "tardes",
    "tarifa",
    "tarifas",
    "tiene",
    "tienen",
    "tienes",
    "un",
    "una",
    "unas",
    "uno",
    "unos",
    "vale",
    "venta",
    "y",
}

SHORT_ALLOWED_TOKENS = {"ia", "ml", "qr", "js", "go"}

TRANSLATE_FROM = "áéíóúüñ"
TRANSLATE_TO = "aeiouun"


def _normalize_text(text: str) -> str:
    decomposed = unicodedata.normalize("NFKD", text.lower())
    without_accents = "".join(ch for ch in decomposed if not unicodedata.combining(ch))
    return without_accents


def extract_keywords(mensaje: str) -> list[str]:
    """Extrae palabras clave normalizadas (sin tildes ni stopwords) desde el mensaje."""
    normalized = _normalize_text(mensaje)
    raw_tokens = re.findall(r"[a-z0-9ñ]+", normalized)

    keywords: list[str] = []
    seen: set[str] = set()
    for token in raw_tokens:
        if token in SPANISH_STOPWORDS:
            continue
        if len(token) < 3 and token not in SHORT_ALLOWED_TOKENS:
            continue
        if token not in seen:
            seen.add(token)
            keywords.append(token)
    return keywords[:8]


def _format_money(value: Any) -> str:
    try:
        return f"{Decimal(str(value)):.2f}"
    except Exception:
        return "0.00"


def search_books(mensaje: str) -> tuple[list[dict[str, Any]], list[str]]:
    """Consulta en PostgreSQL los libros coincidentes mediante ILIKE parametrizado."""
    keywords = extract_keywords(mensaje)
    normalized_msg = _normalize_text(mensaje)
    tokens_msg = set(re.findall(r"[a-z0-9]+", normalized_msg))
    priorizar_sala = "sala" in tokens_msg
    priorizar_venta = "venta" in tokens_msg or "comprar" in tokens_msg

    if not keywords:
        if priorizar_sala and not priorizar_venta:
            where_fallback = "stock_sala > 0"
            order_fallback = "stock_sala DESC, id ASC"
        elif priorizar_venta and not priorizar_sala:
            where_fallback = "stock_venta > 0"
            order_fallback = "stock_venta DESC, id ASC"
        else:
            where_fallback = "stock_venta > 0 OR stock_sala > 0"
            order_fallback = "(stock_venta + stock_sala) DESC, id ASC"

        rows = fetch_all_dicts(
            f"""
            SELECT id, titulo, autor, categoria, descripcion, precio_venta, stock_venta, stock_sala
            FROM libros
            WHERE {where_fallback}
            ORDER BY {order_fallback}
            LIMIT 5
            """
        )
        return rows, keywords

    searchable_expr = (
        f"TRANSLATE(LOWER(COALESCE(titulo, '') || ' ' || COALESCE(autor, '') || ' ' || "
        f"COALESCE(categoria, '') || ' ' || COALESCE(descripcion, '')), '{TRANSLATE_FROM}', '{TRANSLATE_TO}')"
    )

    where_clauses = [f"{searchable_expr} ILIKE %s" for _ in keywords]
    score_clauses = [f"CASE WHEN {searchable_expr} ILIKE %s THEN 1 ELSE 0 END" for _ in keywords]

    patterns = [f"%{kw}%" for kw in keywords]
    params = tuple(patterns + patterns)

    if priorizar_sala and not priorizar_venta:
        disponibilidad_order = "CASE WHEN stock_sala > 0 THEN 0 ELSE 1 END ASC"
    elif priorizar_venta and not priorizar_sala:
        disponibilidad_order = "CASE WHEN stock_venta > 0 THEN 0 ELSE 1 END ASC"
    else:
        disponibilidad_order = "CASE WHEN stock_venta > 0 OR stock_sala > 0 THEN 0 ELSE 1 END ASC"

    sql = f"""
        SELECT
            id,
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
        LIMIT 8
    """

    rows = fetch_all_dicts(sql, params)
    return rows, keywords


def _serialize_book(row: dict[str, Any]) -> dict[str, Any]:
    return {
        "id": int(row["id"]),
        "titulo": str(row["titulo"]),
        "autor": str(row["autor"]),
        "precio_venta": _format_money(row["precio_venta"]),
        "stock_venta": int(row["stock_venta"]),
        "stock_sala": int(row["stock_sala"]),
    }


def _resolve_tarifas(tarifas_input: dict[str, Any] | None) -> dict[str, str]:
    por_hora = tarifas_input.get("por_hora") if tarifas_input else None
    por_dia = tarifas_input.get("por_dia") if tarifas_input else None
    mensual = tarifas_input.get("mensual") if tarifas_input else None

    return {
        "por_hora": _format_money(por_hora if por_hora is not None else settings.tarifa_por_hora),
        "por_dia": _format_money(por_dia if por_dia is not None else settings.tarifa_por_dia),
        "mensual": _format_money(mensual if mensual is not None else settings.tarifa_mensual),
    }


def build_deterministic_fallback(
    libros: list[dict[str, Any]],
    tarifas: dict[str, str],
    had_keywords: bool,
) -> str:
    """Construye una respuesta determinística útil en español sin depender de LLM externo."""
    tarifas_texto = (
        f"Tarifas de sala de lectura: pase por hora {tarifas['por_hora']} Bs, "
        f"pase por día {tarifas['por_dia']} Bs y suscripción mensual {tarifas['mensual']} Bs."
    )

    if not libros:
        if had_keywords:
            return (
                "No encontré libros en el catálogo que coincidan con tu búsqueda actual. "
                f"{tarifas_texto}"
            )
        return f"Actualmente no hay ejemplares disponibles en inventario. {tarifas_texto}"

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


def _build_system_prompt(libros: list[dict[str, Any]], tarifas: dict[str, str]) -> str:
    if libros:
        catalogo_lineas = "\n".join(
            f"- ID {b['id']}: {b['titulo']} — {b['autor']} | Precio: {b['precio_venta']} Bs | "
            f"Stock venta: {b['stock_venta']} | Stock sala: {b['stock_sala']}"
            for b in libros
        )
    else:
        catalogo_lineas = "(Sin coincidencias encontradas en la base de datos para esta búsqueda.)"

    return (
        "Eres el asistente virtual de la librería y sala de lectura Biblioteca Patolandia. "
        "Responde siempre en español de forma clara y amable. "
        "REGLA ESTRICTA: Usa únicamente los libros y datos reales listados abajo; nunca inventes títulos, autores, precios ni stock.\n\n"
        f"Tarifas oficiales de sala de lectura (en Bs):\n"
        f"- Pase por hora: {tarifas['por_hora']} Bs\n"
        f"- Pase por día: {tarifas['por_dia']} Bs\n"
        f"- Suscripción mensual: {tarifas['mensual']} Bs\n\n"
        f"Catálogo consultado en tiempo real:\n{catalogo_lineas}"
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
                    },
                )
                response.raise_for_status()
                data = response.json()
                text = data["choices"][0]["message"]["content"]
                return str(text).strip() or None

            # Proveedor Gemini por defecto
            url = (
                f"https://generativelanguage.googleapis.com/v1beta/models/"
                f"{settings.llm_model}:generateContent?key={api_key}"
            )
            response = client.post(
                url,
                json={
                    "systemInstruction": {"parts": [{"text": system_prompt}]},
                    "contents": [{"role": "user", "parts": [{"text": mensaje}]}],
                    "generationConfig": {"temperature": 0.2},
                },
            )
            response.raise_for_status()
            data = response.json()
            candidates = data.get("candidates", [])
            if candidates:
                parts = candidates[0].get("content", {}).get("parts", [])
                text = "".join(str(p.get("text", "")) for p in parts).strip()
                return text or None
    except Exception:
        return None

    return None


def answer_chat(mensaje: str, tarifas_input: dict[str, Any] | None = None) -> dict[str, Any]:
    """Ejecuta búsqueda SQL real, intenta LLM con timeout <= 8s y aplica fallback determinístico."""
    raw_books, keywords = search_books(mensaje)
    libros_recomendados = [_serialize_book(row) for row in raw_books]
    tarifas = _resolve_tarifas(tarifas_input)

    system_prompt = _build_system_prompt(libros_recomendados, tarifas)
    llm_respuesta = _call_llm(mensaje, system_prompt)

    respuesta = llm_respuesta or build_deterministic_fallback(
        libros_recomendados,
        tarifas,
        had_keywords=len(keywords) > 0,
    )

    return {
        "respuesta": respuesta,
        "libros_recomendados": libros_recomendados,
    }
