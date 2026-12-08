from fastapi import FastAPI
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    app_name: str = "Biblioteca Patolandia AI Service"
    database_url: str = "postgresql://postgres:postgres@127.0.0.1:5432/biblioteca_patolandia"
    llm_provider: str = "gemini"
    llm_api_key: str = ""
    llm_model: str = "gemini-2.0-flash"

    model_config = SettingsConfigDict(env_file=".env", extra="ignore")


settings = Settings()

app = FastAPI(
    title=settings.app_name,
    version="0.1.0",
)


@app.get("/health")
def health() -> dict[str, str]:
    """Healthcheck básico para verificar disponibilidad del microservicio FastAPI."""
    return {
        "status": "ok",
        "service": "ai-service",
    }
