from contextlib import contextmanager
from typing import Any, Iterator

import psycopg2
from psycopg2.extras import RealDictCursor

from app.config import settings


@contextmanager
def get_readonly_connection() -> Iterator[psycopg2.extensions.connection]:
    """Abre una conexión PostgreSQL en modo estricto de solo lectura."""
    conn = psycopg2.connect(settings.database_url)
    try:
        conn.set_session(readonly=True, autocommit=True)
        if settings.app_timezone.strip():
            with conn.cursor() as cursor:
                cursor.execute("SET TIME ZONE %s", (settings.app_timezone.strip(),))
        yield conn
    finally:
        conn.close()


def fetch_all_dicts(sql: str, params: tuple[Any, ...] | list[Any] | None = None) -> list[dict[str, Any]]:
    """Ejecuta únicamente sentencias SELECT parametrizadas y devuelve filas como diccionarios."""
    normalized = sql.lstrip().upper()
    if not normalized.startswith("SELECT"):
        raise ValueError("Solo se permiten consultas SELECT en el servicio de IA.")

    with get_readonly_connection() as conn:
        with conn.cursor(cursor_factory=RealDictCursor) as cursor:
            cursor.execute(sql, params or ())
            rows = cursor.fetchall()
            return [dict(row) for row in rows]
