@echo off
setlocal
set "ROOT=%~dp0"

echo Iniciando Sistema Integral de Libreria y Sala de Lectura...
echo Asegurate de que PostgreSQL este activo en 127.0.0.1:5432 (Base de datos: biblioteca).
echo.

start "Backend Laravel (8000)" cmd /k "cd /d "%ROOT%backend" && php artisan serve --host=127.0.0.1 --port=8000"
start "AI Service FastAPI (8001)" cmd /k "cd /d "%ROOT%ai-service" && .\.venv\Scripts\uvicorn.exe app.main:app --host 127.0.0.1 --port 8001"
start "Frontend Vue 3 (5173)" cmd /k "cd /d "%ROOT%frontend" && npm run dev"

echo Los 3 servicios se han lanzado en ventanas separadas:
echo   - Frontend Vue 3 : http://localhost:5173
echo   - Backend API    : http://127.0.0.1:8000
echo   - AI Service     : http://127.0.0.1:8001
echo.
