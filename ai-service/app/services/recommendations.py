from __future__ import annotations

from collections import Counter, defaultdict
from decimal import Decimal
from typing import Any

from app.db import fetch_all_dicts


def _format_money(value: Any) -> str:
    try:
        return f"{Decimal(str(value)):.2f}"
    except Exception:
        return "0.00"


def _load_baskets() -> tuple[int, dict[int, int], dict[tuple[int, int], int]]:
    """Lee carritos reales (venta_id -> conjunto de libro_id) en modo solo lectura."""
    rows = fetch_all_dicts(
        """
        SELECT venta_id, libro_id
        FROM detalle_ventas
        ORDER BY venta_id ASC, libro_id ASC
        """
    )

    baskets: dict[int, set[int]] = defaultdict(set)
    for row in rows:
        baskets[int(row["venta_id"])].add(int(row["libro_id"]))

    total_tickets = len(baskets)
    book_counts: dict[int, int] = Counter()
    pair_counts: dict[tuple[int, int], int] = Counter()

    for items in baskets.values():
        ordered = sorted(items)
        for lid in ordered:
            book_counts[lid] += 1
        if len(ordered) < 2:
            continue
        for i in range(len(ordered)):
            for j in range(i + 1, len(ordered)):
                pair_counts[(ordered[i], ordered[j])] += 1

    return total_tickets, book_counts, pair_counts


def _load_catalog_map() -> dict[int, dict[str, Any]]:
    rows = fetch_all_dicts(
        """
        SELECT id, isbn, titulo, autor, categoria, precio_venta, stock_venta, stock_sala, portada_url
        FROM libros
        ORDER BY id ASC
        """
    )
    return {int(r["id"]): r for r in rows}


def recommend_bought_together(libro_ids: list[int], limit: int = 3) -> list[dict[str, Any]]:
    """
    Sugiere libros frecuentemente comprados junto con los IDs indicados usando reglas
    de asociación (soporte, confianza y lift) sobre `detalle_ventas`.
    Si aún no hay suficientes co-compras, completa con títulos de la misma categoría con stock.
    """
    anchors = sorted({int(x) for x in libro_ids if int(x) > 0})
    if not anchors:
        return []

    capped_limit = max(1, min(int(limit), 8))
    catalog = _load_catalog_map()
    valid_anchors = [aid for aid in anchors if aid in catalog]
    if not valid_anchors:
        return []

    anchor_set = set(valid_anchors)
    total_tickets, book_counts, pair_counts = _load_baskets()

    # Puntaje por co-ocurrencia usando soporte, confianza y lift
    candidate_scores: dict[int, dict[str, Any]] = {}
    if total_tickets > 0:
        for (a, b), count in pair_counts.items():
            if count <= 0:
                continue
            for src, dst in ((a, b), (b, a)):
                if src not in anchor_set or dst in anchor_set:
                    continue
                book = catalog.get(dst)
                if not book or int(book.get("stock_venta") or 0) <= 0:
                    continue

                src_count = max(1, book_counts.get(src, 1))
                dst_count = max(1, book_counts.get(dst, 1))
                confianza = count / src_count
                soporte = count / total_tickets
                lift = (count * total_tickets) / (src_count * dst_count)
                score = round(confianza * 0.55 + min(lift, 5.0) / 5.0 * 0.35 + soporte * 0.10, 4)

                prev = candidate_scores.get(dst)
                if prev is None:
                    candidate_scores[dst] = {
                        "score": score,
                        "co_compras": count,
                        "confianza": round(min(100.0, confianza * 100.0), 1),
                        "lift": round(lift, 2),
                    }
                else:
                    prev["score"] = round(prev["score"] + score * 0.65, 4)
                    prev["co_compras"] += count
                    prev["confianza"] = round(min(100.0, max(prev["confianza"], confianza * 100.0)), 1)
                    prev["lift"] = round(max(prev["lift"], lift), 2)

    ranked_ids = sorted(
        candidate_scores.keys(),
        key=lambda cid: (candidate_scores[cid]["score"], candidate_scores[cid]["co_compras"]),
        reverse=True,
    )

    results: list[dict[str, Any]] = []
    used_ids: set[int] = set(anchor_set)

    for cid in ranked_ids[:capped_limit]:
        book = catalog[cid]
        meta = candidate_scores[cid]
        results.append(
            {
                "id": int(book["id"]),
                "isbn": str(book["isbn"]),
                "titulo": str(book["titulo"]),
                "autor": str(book["autor"]),
                "categoria": str(book["categoria"]),
                "precio_venta": _format_money(book["precio_venta"]),
                "stock_venta": int(book["stock_venta"]),
                "stock_sala": int(book["stock_sala"]),
                "portada_url": book.get("portada_url"),
                "origen": "co_compra",
                "co_compras": int(meta["co_compras"]),
                "confianza": float(meta["confianza"]),
                "lift": float(meta["lift"]),
                "motivo": f"Comprado junto {meta['co_compras']} {'vez' if meta['co_compras'] == 1 else 'veces'}",
            }
        )
        used_ids.add(cid)

    # Respaldo limpio por misma categoría (priorizando los más vendidos) si faltan ítems
    if len(results) < capped_limit:
        anchor_cats = {str(catalog[aid]["categoria"]).strip().lower() for aid in valid_anchors}
        fallbacks = [
            b
            for bid, b in catalog.items()
            if bid not in used_ids
            and int(b.get("stock_venta") or 0) > 0
            and str(b.get("categoria") or "").strip().lower() in anchor_cats
        ]
        fallbacks.sort(key=lambda b: (book_counts.get(int(b["id"]), 0), int(b.get("stock_venta") or 0)), reverse=True)

        for book in fallbacks[: capped_limit - len(results)]:
            results.append(
                {
                    "id": int(book["id"]),
                    "isbn": str(book["isbn"]),
                    "titulo": str(book["titulo"]),
                    "autor": str(book["autor"]),
                    "categoria": str(book["categoria"]),
                    "precio_venta": _format_money(book["precio_venta"]),
                    "stock_venta": int(book["stock_venta"]),
                    "stock_sala": int(book["stock_sala"]),
                    "portada_url": book.get("portada_url"),
                    "origen": "categoria_similar",
                    "co_compras": 0,
                    "confianza": 0.0,
                    "lift": 0.0,
                    "motivo": f"Popular en {book['categoria']}",
                }
            )

    return results
