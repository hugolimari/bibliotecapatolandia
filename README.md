# Sistema Integral de Librería y Sala de Lectura (Biblioteca Patolandia)

Sistema unificado de **librería comercial** (punto de venta POS con control estricto de inventario y arqueo de caja) y **sala de lectura** (gestión de pases por hora, por día y suscripción mensual), complementado con reportes gerenciales, predicción de demanda con `scikit-learn` y un chatbot recomendador conectado al inventario real en PostgreSQL.

---

## Arquitectura y Stack Tecnológico

El proyecto opera de forma **100 % nativa en local** (sin Docker) bajo arquitectura **MVC distribuida**:

| Componente | Tecnología | Puerto / URL | Rol en el sistema |
| :--- | :--- | :--- | :--- |
| **Frontend (`/frontend`)** | Vue 3 (`<script setup>`), Vite, Pinia, Vue Router, Tailwind CSS | `http://localhost:5173` | Interfaz SPA; consume únicamente `/api` vía proxy Vite -> `127.0.0.1:8000` |
| **Backend (`/backend`)** | PHP 8.2+, Laravel 11/12, Laravel Sanctum | `http://127.0.0.1:8000` | API REST, RBAC (`gerente`, `cajero`, `invitado`), transacciones `lockForUpdate()`, reglas de negocio |
| **Base de Datos** | PostgreSQL 16+ | `127.0.0.1:5432` | Base de datos `biblioteca` (catálogo, cajas, ventas, pases, movimientos, predicciones) |
| **AI Service (`/ai-service`)** | Python 3.11+, FastAPI, `scikit-learn`, `psycopg2`, `httpx` | `http://127.0.0.1:8001` | Predicción de demanda (`/predict`) y chatbot (`/chat`) en modo solo lectura; consumido solo por Laravel |

---

## Estructura del Repositorio

```text
/
├── backend/              # API REST en Laravel (modelos, servicios, controladores, migraciones, seeders, tests)
├── frontend/             # SPA en Vue 3 + Vite (stores Pinia, router con guards, vistas por rol)
├── ai-service/           # Microservicio FastAPI (predicción de demanda y chatbot con fallback SQL)
└── iniciar_sistema.bat   # Script de arranque simultáneo en Windows (3 ventanas independientes)
```

---

## Requisitos Previos

- **PostgreSQL 16+** instalado y ejecutándose como servicio local en `127.0.0.1:5432`
- **PHP 8.2+** (con extensiones `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `bcmath`) y **Composer**
- **Node.js 20+** y **npm**
- **Python 3.11+**

---

## Instalación y Configuración Paso a Paso

### 1. Crear la base de datos en PostgreSQL
Asegúrate de que el servicio de PostgreSQL esté activo y crea la base de datos `biblioteca` (si aún no existe):

```sql
CREATE DATABASE biblioteca;
```

### 2. Configurar el Backend Laravel (`/backend`)
```powershell
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Edita `backend/.env` con tus credenciales locales de PostgreSQL:
```env
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=biblioteca
DB_USERNAME=postgres
DB_PASSWORD=TU_PASSWORD
FASTAPI_URL=http://127.0.0.1:8001
```

Ejecuta las migraciones y los seeders iniciales (crea usuarios de prueba, 28 libros en 5 categorías y 6–12 meses de historial sintético de ventas):
```powershell
php artisan migrate:fresh --seed
```

### 3. Configurar el Servicio de IA (`/ai-service`)
```powershell
cd ai-service
python -m venv .venv
.\.venv\Scripts\pip.exe install -r requirements.txt
Copy-Item .env.example .env
```

Edita `ai-service/.env` con la misma conexión a PostgreSQL:
```env
DATABASE_URL=postgresql://postgres:TU_PASSWORD@127.0.0.1:5432/biblioteca
LLM_PROVIDER=gemini
LLM_API_KEY=
LLM_MODEL=gemini-2.0-flash
```

> **Nota sobre `LLM_API_KEY`:** Si dejas `LLM_API_KEY` vacía (o si el proveedor externo falla o supera el timeout), el chatbot activa automáticamente su **modo *fallback* determinístico** respondiendo con libros reales, precios, disponibilidad y tarifas oficiales consultados directamente desde PostgreSQL.

### 4. Configurar el Frontend Vue 3 (`/frontend`)
```powershell
cd frontend
npm install
```

---

## Cómo Correr el Sistema

### Opción A: Arranque automático (Windows)
Desde la raíz del proyecto, haz doble clic o ejecuta en PowerShell/CMD:
```powershell
.\iniciar_sistema.bat
```
Se abrirán 3 ventanas independientes para el Backend (`8000`), AI Service (`8001`) y Frontend (`5173`).

### Opción B: Arranque manual en 3 terminales
Abre 3 terminales en la raíz del proyecto y ejecuta una en cada una:

1. **Terminal 1 — Backend Laravel:**
   ```powershell
   cd backend
   php artisan serve --host=127.0.0.1 --port=8000
   ```
2. **Terminal 2 — AI Service FastAPI:**
   ```powershell
   cd ai-service
   .\.venv\Scripts\uvicorn.exe app.main:app --host 127.0.0.1 --port 8001
   ```
3. **Terminal 3 — Frontend Vue 3:**
   ```powershell
   cd frontend
   npm run dev
   ```

### Verificación rápida de los servicios
Una vez levantados, puedes comprobar que responden correctamente:
- **Aplicación Web (SPA):** `http://localhost:5173`
- **Catálogo API (Laravel):** `http://127.0.0.1:8000/api/catalogo`
- **Healthcheck IA (FastAPI):** `http://127.0.0.1:8001/health`

---

## Credenciales de Prueba (Seeder)

| Rol | Nombre | Email | Contraseña | Acceso principal |
| :--- | :--- | :--- | :--- | :--- |
| `gerente` | Elena Morales (Gerente) | `gerente@patolandia.bo` | `Gerente123!` | Catálogo, POS, Caja, Pases, CRUD Libros/Usuarios/Turnos, Reportes, Predicciones IA |
| `cajero` | Mateo Quispe | `cajero1@patolandia.bo` | `Cajero123!` | Catálogo, POS, Caja (propia), Pases, Mis Turnos |
| `cajero` | Lucía Fernández | `cajero2@patolandia.bo` | `Cajero123!` | Catálogo, POS, Caja (propia), Pases, Mis Turnos |
| `invitado` | Carlos Mendoza | `invitado@patolandia.bo` | `Invitado123!` | Catálogo público y Chatbot |
| `invitado` | Sofía Paredes | `lectora@patolandia.bo` | `Invitado123!` | Catálogo público y Chatbot |

### Tarifas Fijas de Sala de Lectura (Servidor)
- **Por hora:** `10.00 Bs/hora` (activación válida hasta `23:59:59` del día de emisión)
- **Por día:** `35.00 Bs` (válido hasta `23:59:59` del día de emisión)
- **Mensual:** `200.00 Bs` (vigencia inmediata de 30 días)

---

## Pruebas Automatizadas y Calidad de Código

- **Backend Laravel (PHPUnit + Laravel Pint):**
  ```powershell
  cd backend
  php artisan test
  php .\vendor\bin\pint --test
  ```
- **AI Service (pytest):**
  ```powershell
  cd ai-service
  .\.venv\Scripts\pytest.exe -v
  ```
- **Frontend (build de producción):**
  ```powershell
  cd frontend
  npm run build
  ```

---

## Guion de Demostración (5 CUJs)

1. **CUJ 1 — Catálogo Público y Chatbot (`invitado`/público):** En `/catalogo`, filtra libros por término o categoría y usa el widget del chatbot para consultar existencias, precios y tarifas de sala.
2. **CUJ 2 — Apertura de Caja y Venta POS (`cajero`):** Inicia sesión con `cajero1@patolandia.bo`, abre caja en `/caja`, registra una venta en `/pos` y comprueba que solo disminuye `stock_venta` sin modificar `stock_sala`.
3. **CUJ 3 — Máquina de Estados de Pases (`cajero`):** En `/pases`, emite un pase `por_hora`, valida el primer ingreso (`emitido -> activo`), realiza una pausa (`pausado`) y valida el reingreso (`activo`).
4. **CUJ 4 — Cierre y Arqueo de Caja (`cajero`):** En `/caja`, cierra el turno ingresando el efectivo contado en cajón y verifica el `monto_esperado` (calculado únicamente sobre movimientos en `efectivo`) y el `desglose_por_metodo`.
5. **CUJ 5 — Administración, Reportes y Predicción IA (`gerente`):** Inicia sesión con `gerente@patolandia.bo`, consulta `/admin/reportes` (ventas, inventario y cajas) y genera predicciones mensuales en `/admin/predicciones`.

Para reiniciar la base de datos a su estado limpio inicial antes de una nueva demostración:
```powershell
cd backend
php artisan migrate:fresh --seed
```

---

## Solución de Problemas Comunes

- **Error de conexión a PostgreSQL:** Verifica que el servicio de PostgreSQL esté iniciado en `127.0.0.1:5432`, que exista la base `biblioteca` y que `DB_PASSWORD` / `DATABASE_URL` coincidan en `backend/.env` y `ai-service/.env`.
- **Puertos ocupados (`8000`, `8001` o `5173`):** Cierra ventanas previas de `iniciar_sistema.bat` o procesos previos de `php`, `uvicorn` o `node` antes de volver a arrancar.
- **Error `502` en `/api/ia/*`:** Confirma que `ai-service` esté corriendo en `http://127.0.0.1:8001` (`GET /health`) y que `FASTAPI_URL=http://127.0.0.1:8001` figure en `backend/.env`.
