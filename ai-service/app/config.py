from decimal import Decimal

from pydantic import Field
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    app_name: str = "Biblioteca Patolandia AI Service"
    app_timezone: str = "America/La_Paz"
    database_url: str = ""
    internal_api_token: str = ""
    llm_provider: str = "gemini"
    llm_api_key: str = ""
    llm_model: str = "gemini-2.0-flash"
    llm_timeout_seconds: float = Field(default=8.0, gt=0.0, le=8.0)
    tarifa_por_hora: Decimal = Decimal("5.00")
    tarifa_por_dia: Decimal = Decimal("15.00")
    tarifa_mensual: Decimal = Decimal("100.00")
    hora_cierre_semana: str = "20:30:00"
    hora_cierre_sabado: str = "19:00:00"

    model_config = SettingsConfigDict(env_file=".env", extra="ignore")


settings = Settings()
