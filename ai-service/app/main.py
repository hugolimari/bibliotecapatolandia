from contextlib import asynccontextmanager
import hmac
from typing import Any, AsyncIterator

from fastapi import Depends, FastAPI, Header, HTTPException, status
from pydantic import BaseModel, ConfigDict, Field

from app.config import settings
from app.db import close_db_pool
from app.services.chatbot import answer_chat
from app.services.insights import analyze_anomalies, answer_copilot, suggest_book_metadata
from app.services.predictor import predict_demand
from app.services.recommendations import recommend_bought_together


def verify_internal_token(
    x_internal_token: str | None = Header(default=None, alias="X-Internal-Token"),
) -> None:
    """Valida el secreto compartido X-Internal-Token cuando está configurado en entorno."""
    expected = settings.internal_api_token.strip()
    if not expected:
        return

    if not x_internal_token or not hmac.compare_digest(x_internal_token.strip(), expected):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Token interno inválido o ausente.",
        )


class PredictRequest(BaseModel):
    periodo_objetivo: str | None = Field(
        default=None,
        pattern=r"^\d{4}-(0[1-9]|1[0-2])$",
    )


class PrediccionItem(BaseModel):
    libro_id: int
    periodo: str
    demanda_estimada: int = Field(ge=0)
    confianza: float = Field(ge=50.0, le=98.0)
    rango_bajo: int | None = Field(default=None, ge=0)
    rango_alto: int | None = Field(default=None, ge=0)


class HistorialTurnoPayload(BaseModel):
    emisor: str = Field(pattern=r"^(usuario|bot)$")
    texto: str = Field(min_length=1, max_length=600)

    model_config = ConfigDict(extra="ignore")


class TarifasPayload(BaseModel):
    por_hora: float | str | None = None
    por_dia: float | str | None = None
    mensual: float | str | None = None
    hora_cierre_semana: str | None = None
    hora_cierre_sabado: str | None = None

    model_config = ConfigDict(extra="ignore")


class ChatContextPayload(BaseModel):
    ultimos_libro_ids: list[int] = Field(default_factory=list, max_length=12)
    ultima_categoria: str | None = Field(default=None, max_length=120)
    ultima_intencion: str | None = Field(default=None, max_length=60)
    ultima_modalidad: str | None = Field(default=None, max_length=20)

    model_config = ConfigDict(extra="ignore")


class HorarioDiaPayload(BaseModel):
    dia_semana: int = Field(ge=1, le=7)
    nombre_dia: str | None = None
    abierto: bool = True
    abierto_todo_el_dia: bool = False
    hora_apertura: str = "08:30"
    hora_cierre: str = "20:30"

    model_config = ConfigDict(extra="ignore")


class ChatRequest(BaseModel):
    mensaje: str = Field(min_length=1, max_length=1000)
    tarifas: TarifasPayload | None = None
    contexto: ChatContextPayload | None = None
    historial: list[HistorialTurnoPayload] = Field(default_factory=list, max_length=8)
    horarios: list[HorarioDiaPayload] = Field(default_factory=list, max_length=7)


class RecomendacionesRequest(BaseModel):
    libro_ids: list[int] = Field(min_length=1, max_length=15)
    limit: int = Field(default=3, ge=1, le=8)


class CopilotoRequest(BaseModel):
    pregunta: str = Field(min_length=2, max_length=400)


class SugerirLibroRequest(BaseModel):
    titulo: str = Field(min_length=2, max_length=200)
    autor: str | None = Field(default="", max_length=150)
    descripcion: str | None = Field(default="", max_length=2000)


class LibroRecomendado(BaseModel):
    id: int
    titulo: str
    autor: str
    precio_venta: str
    stock_venta: int
    stock_sala: int


class ChatResponse(BaseModel):
    respuesta: str
    libros_recomendados: list[LibroRecomendado]
    sugerencias: list[str] = Field(default_factory=list)
    contexto: ChatContextPayload | None = None


@asynccontextmanager
async def lifespan(_app: FastAPI) -> AsyncIterator[None]:
    yield
    close_db_pool()


app = FastAPI(
    title=settings.app_name,
    version="0.1.0",
    lifespan=lifespan,
)


@app.get("/health")
def health() -> dict[str, str]:
    """Healthcheck básico para verificar disponibilidad del microservicio FastAPI."""
    return {
        "status": "ok",
        "service": "ai-service",
    }


@app.post(
    "/predict",
    response_model=list[PrediccionItem],
    dependencies=[Depends(verify_internal_token)],
)
def predict(payload: PredictRequest | None = None) -> list[dict[str, Any]]:
    """Predice demanda mensual por libro usando historial de ventas en PostgreSQL."""
    periodo = payload.periodo_objetivo if payload else None
    return predict_demand(periodo)


@app.post(
    "/chat",
    response_model=ChatResponse,
    dependencies=[Depends(verify_internal_token)],
)
def chat(payload: ChatRequest) -> dict[str, Any]:
    """Responde consultas de catálogo y tarifas con NLP local, SQL real y fallback determinístico."""
    tarifas_dict = payload.tarifas.model_dump() if payload.tarifas else None
    contexto_dict = payload.contexto.model_dump() if payload.contexto else None
    historial_list = [h.model_dump() for h in payload.historial] if payload.historial else None
    horarios_list = [h.model_dump() for h in payload.horarios] if payload.horarios else None
    return answer_chat(payload.mensaje.strip(), tarifas_dict, contexto_dict, historial_list, horarios_list)


@app.post(
    "/recommendations/together",
    dependencies=[Depends(verify_internal_token)],
)
def recommendations_together(payload: RecomendacionesRequest) -> list[dict[str, Any]]:
    """Sugiere títulos frecuentemente vendidos juntos usando reglas de asociación."""
    return recommend_bought_together(payload.libro_ids, payload.limit)


@app.get(
    "/insights/anomalias",
    dependencies=[Depends(verify_internal_token)],
)
def insights_anomalias() -> dict[str, Any]:
    """Detecta anomalías de caja, stock muerto y picos de afluencia de sala."""
    return analyze_anomalies()


@app.post(
    "/insights/copiloto",
    dependencies=[Depends(verify_internal_token)],
)
def insights_copiloto(payload: CopilotoRequest) -> dict[str, Any]:
    """Responde consultas gerenciales usando plantillas SQL estrictamente parametrizadas."""
    return answer_copilot(payload.pregunta.strip())


@app.post(
    "/libros/sugerir",
    dependencies=[Depends(verify_internal_token)],
)
def libros_sugerir(payload: SugerirLibroRequest) -> dict[str, Any]:
    """Sugiere categoría, rango de precio competitivo y sinopsis limpia por similitud TF-IDF."""
    return suggest_book_metadata(
        titulo=payload.titulo.strip(),
        autor=(payload.autor or "").strip(),
        descripcion=(payload.descripcion or "").strip(),
    )
