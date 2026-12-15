from contextlib import contextmanager
import logging
import threading
from typing import Any, Iterator

import psycopg2
from psycopg2.extras import RealDictCursor
from psycopg2.pool import ThreadedConnectionPool

from app.config import settings

logger = logging.getLogger(__name__)

_pool_lock = threading.Lock()
_pool: ThreadedConnectionPool | None = None
_pool_dsn: str | None = None


def _get_pool() -> ThreadedConnectionPool:
    """Inicializa y devuelve un pool thread-safe de conexiones PostgreSQL."""
    global _pool, _pool_dsn

    dsn = settings.database_url.strip()
    if not dsn:
        raise RuntimeError(
            "DATABASE_URL no está configurada. Define la conexión PostgreSQL en ai-service/.env."
        )
    with _pool_lock:
        if _pool is None or _pool_dsn != dsn:
            if _pool is not None:
                try:
                    _pool.closeall()
                except Exception:
                    pass
            _pool = ThreadedConnectionPool(minconn=1, maxconn=10, dsn=dsn)
            _pool_dsn = dsn
        return _pool


def close_db_pool() -> None:
    """Cierra ordenadamente el pool de conexiones al apagar el servicio."""
    global _pool, _pool_dsn

    with _pool_lock:
        if _pool is not None:
            try:
                _pool.closeall()
            except Exception:
                pass
            _pool = None
            _pool_dsn = None


def _configure_readonly_session(conn: psycopg2.extensions.connection) -> None:
    """Garantiza sesión en modo estrictamente solo lectura y zona horaria configurada."""
    if not conn.autocommit or not conn.readonly:
        conn.set_session(readonly=True, autocommit=True)
    if settings.app_timezone.strip():
        with conn.cursor() as cursor:
            cursor.execute("SET TIME ZONE %s", (settings.app_timezone.strip(),))


@contextmanager
def get_readonly_connection() -> Iterator[psycopg2.extensions.connection]:
    """Obtiene una conexión PostgreSQL del pool en modo estricto de solo lectura."""
    pool = _get_pool()
    conn = pool.getconn()
    discard = False
    try:
        if conn.closed:
            pool.putconn(conn, close=True)
            conn = pool.getconn()
        _configure_readonly_session(conn)
        yield conn
    except (psycopg2.OperationalError, psycopg2.InterfaceError):
        discard = True
        raise
    finally:
        try:
            pool.putconn(conn, close=discard or bool(conn.closed))
        except Exception as exc:
            logger.warning("No se pudo devolver conexión al pool PostgreSQL: %s", exc)


def fetch_all_dicts(sql: str, params: tuple[Any, ...] | list[Any] | None = None) -> list[dict[str, Any]]:
    """Ejecuta únicamente sentencias SELECT parametrizadas y devuelve filas como diccionarios."""
    normalized = sql.lstrip().upper()
    if not normalized.startswith("SELECT"):
        raise ValueError("Solo se permiten consultas SELECT en el servicio de IA.")

    for attempt in range(2):
        try:
            with get_readonly_connection() as conn:
                with conn.cursor(cursor_factory=RealDictCursor) as cursor:
                    cursor.execute(sql, params or ())
                    rows = cursor.fetchall()
                    return [dict(row) for row in rows]
        except (psycopg2.OperationalError, psycopg2.InterfaceError):
            if attempt == 1:
                raise
            logger.warning("Conexión PostgreSQL caducada en el pool; reintentando consulta SELECT.")

    return []
