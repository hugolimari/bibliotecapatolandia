-- =============================================================================
-- Biblioteca Patolandia — Esquema completo de Base de Datos (PostgreSQL 16+)
-- Script listo para copiar y ejecutar en pgAdmin Query Tool, DBeaver o psql.
-- Nota: Si el equipo usa Laravel directamente, también puede usar:
--       php artisan migrate --seed
-- =============================================================================

BEGIN;

-- -----------------------------------------------------------------------------
-- 1. Usuarios y Personal
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id BIGSERIAL PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    rol VARCHAR(20) NOT NULL DEFAULT 'invitado',
    cargo VARCHAR(80),
    activo BOOLEAN NOT NULL DEFAULT true,
    created_at TIMESTAMPTZ(0),
    updated_at TIMESTAMPTZ(0),
    CONSTRAINT chk_users_rol CHECK (rol IN ('gerente', 'cajero', 'invitado'))
);

-- -----------------------------------------------------------------------------
-- 2. Turnos del Personal
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS turnos (
    id BIGSERIAL PRIMARY KEY,
    empleado_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    fecha DATE NOT NULL,
    hora_inicio TIME(0) NOT NULL,
    hora_fin TIME(0) NOT NULL,
    observaciones TEXT,
    CONSTRAINT chk_turnos_horario CHECK (hora_fin > hora_inicio)
);

CREATE INDEX IF NOT EXISTS idx_turnos_empleado_fecha
    ON turnos (empleado_id, fecha);

-- -----------------------------------------------------------------------------
-- 3. Catálogo e Inventario de Libros
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS libros (
    id BIGSERIAL PRIMARY KEY,
    isbn VARCHAR(30) NOT NULL UNIQUE,
    titulo VARCHAR(200) NOT NULL,
    autor VARCHAR(150) NOT NULL,
    categoria VARCHAR(100) NOT NULL,
    descripcion TEXT,
    portada_url VARCHAR(500),
    precio_venta NUMERIC(10, 2) NOT NULL,
    stock_venta INTEGER NOT NULL DEFAULT 0,
    stock_sala INTEGER NOT NULL DEFAULT 0,
    CONSTRAINT chk_libros_precio_venta CHECK (precio_venta >= 0),
    CONSTRAINT chk_libros_stock_venta CHECK (stock_venta >= 0),
    CONSTRAINT chk_libros_stock_sala CHECK (stock_sala >= 0)
);

CREATE INDEX IF NOT EXISTS libros_categoria_index
    ON libros (categoria);

CREATE INDEX IF NOT EXISTS idx_libros_titulo_lower
    ON libros (LOWER(titulo));

-- -----------------------------------------------------------------------------
-- 4. Cajas y Arqueo
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS cajas (
    id BIGSERIAL PRIMARY KEY,
    empleado_id BIGINT NOT NULL REFERENCES users(id),
    fecha_apertura TIMESTAMPTZ(0) NOT NULL,
    fecha_cierre TIMESTAMPTZ(0),
    monto_inicial NUMERIC(10, 2) NOT NULL,
    monto_esperado NUMERIC(10, 2),
    monto_final_declarado NUMERIC(10, 2),
    abierta BOOLEAN NOT NULL DEFAULT true,
    fuera_de_turno BOOLEAN NOT NULL DEFAULT false,
    observacion_apertura VARCHAR(255)
);

-- Un empleado solo puede mantener una caja abierta a la vez
CREATE UNIQUE INDEX IF NOT EXISTS uq_cajas_empleado_abierta
    ON cajas (empleado_id)
    WHERE abierta = true;

CREATE INDEX IF NOT EXISTS idx_cajas_fecha_apertura
    ON cajas (fecha_apertura);

-- -----------------------------------------------------------------------------
-- 5. Ventas POS y Detalle de Ventas
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ventas (
    id BIGSERIAL PRIMARY KEY,
    caja_id BIGINT NOT NULL REFERENCES cajas(id),
    cajero_id BIGINT NOT NULL REFERENCES users(id),
    cliente_id BIGINT REFERENCES users(id),
    fecha TIMESTAMPTZ(0) NOT NULL,
    total NUMERIC(10, 2) NOT NULL,
    metodo_pago VARCHAR(30) NOT NULL DEFAULT 'efectivo'
);

CREATE INDEX IF NOT EXISTS ventas_fecha_index
    ON ventas (fecha);

CREATE INDEX IF NOT EXISTS idx_ventas_cajero_id
    ON ventas (cajero_id);

CREATE INDEX IF NOT EXISTS idx_ventas_caja_id
    ON ventas (caja_id);

CREATE TABLE IF NOT EXISTS detalle_ventas (
    id BIGSERIAL PRIMARY KEY,
    venta_id BIGINT NOT NULL REFERENCES ventas(id) ON DELETE CASCADE,
    libro_id BIGINT NOT NULL REFERENCES libros(id),
    cantidad INTEGER NOT NULL,
    precio_unitario NUMERIC(10, 2) NOT NULL,
    subtotal NUMERIC(10, 2) NOT NULL,
    CONSTRAINT chk_detalle_ventas_cantidad CHECK (cantidad > 0)
);

CREATE INDEX IF NOT EXISTS idx_detalle_ventas_venta_id
    ON detalle_ventas (venta_id);

CREATE INDEX IF NOT EXISTS idx_detalle_ventas_libro_id
    ON detalle_ventas (libro_id);

-- -----------------------------------------------------------------------------
-- 6. Pases de Sala de Lectura
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS pases_lectura (
    id BIGSERIAL PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL UNIQUE,
    usuario_id BIGINT REFERENCES users(id),
    nombre_visitante VARCHAR(120),
    tipo VARCHAR(20) NOT NULL,
    tarifa NUMERIC(10, 2) NOT NULL,
    estado VARCHAR(20) NOT NULL,
    minutos_totales INTEGER,
    minutos_consumidos INTEGER NOT NULL DEFAULT 0,
    fecha_inicio_vigencia TIMESTAMPTZ(0),
    fecha_fin_vigencia TIMESTAMPTZ(0),
    ultima_entrada_at TIMESTAMPTZ(0),
    CONSTRAINT chk_pases_lectura_tipo CHECK (tipo IN ('por_hora', 'por_dia', 'mensual')),
    CONSTRAINT chk_pases_lectura_estado CHECK (estado IN ('emitido', 'activo', 'pausado', 'cancelado', 'expirado'))
);

CREATE INDEX IF NOT EXISTS idx_pases_lectura_estado_fin
    ON pases_lectura (estado, fecha_fin_vigencia);

-- -----------------------------------------------------------------------------
-- 7. Movimientos de Caja (Ingresos por venta/pase y egresos/ajustes)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS movimientos_caja (
    id BIGSERIAL PRIMARY KEY,
    caja_id BIGINT NOT NULL REFERENCES cajas(id),
    tipo_movimiento VARCHAR(20) NOT NULL,
    origen_tipo VARCHAR(30) NOT NULL,
    origen_id BIGINT,
    monto NUMERIC(10, 2) NOT NULL,
    metodo_pago VARCHAR(30) NOT NULL DEFAULT 'efectivo',
    descripcion VARCHAR(255),
    created_at TIMESTAMPTZ(0) NOT NULL,
    CONSTRAINT chk_movimientos_caja_tipo CHECK (tipo_movimiento IN ('ingreso', 'egreso')),
    CONSTRAINT chk_movimientos_caja_origen CHECK (origen_tipo IN ('venta', 'pase_lectura', 'ajuste'))
);

CREATE INDEX IF NOT EXISTS idx_movimientos_caja_caja_id
    ON movimientos_caja (caja_id);

-- -----------------------------------------------------------------------------
-- 8. Predicciones de Demanda (IA)
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS predicciones_demanda (
    id BIGSERIAL PRIMARY KEY,
    libro_id BIGINT NOT NULL REFERENCES libros(id),
    periodo VARCHAR(20) NOT NULL,
    demanda_estimada INTEGER NOT NULL,
    confianza NUMERIC(5, 2) NOT NULL,
    generado_en TIMESTAMPTZ(0) NOT NULL,
    CONSTRAINT uq_predicciones_libro_periodo UNIQUE (libro_id, periodo)
);

-- -----------------------------------------------------------------------------
-- 8b. Horarios de Atención Configurables
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS horarios_atencion (
    id BIGSERIAL PRIMARY KEY,
    dia_semana SMALLINT NOT NULL UNIQUE,
    abierto BOOLEAN NOT NULL DEFAULT true,
    abierto_todo_el_dia BOOLEAN NOT NULL DEFAULT true,
    hora_apertura TIME(0) NOT NULL DEFAULT '00:00:00',
    hora_cierre TIME(0) NOT NULL DEFAULT '23:59:59',
    created_at TIMESTAMPTZ(0),
    updated_at TIMESTAMPTZ(0),
    CONSTRAINT chk_horarios_dia_semana CHECK (dia_semana BETWEEN 1 AND 7),
    CONSTRAINT chk_horarios_rango CHECK (abierto = false OR abierto_todo_el_dia = true OR hora_cierre > hora_apertura)
);

-- -----------------------------------------------------------------------------
-- 8c. Préstamos de Lectura en Sala
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS prestamos_sala (
    id BIGSERIAL PRIMARY KEY,
    codigo VARCHAR(40) NOT NULL UNIQUE,
    pase_lectura_id BIGINT NOT NULL REFERENCES pases_lectura(id) ON DELETE RESTRICT,
    libro_id BIGINT NOT NULL REFERENCES libros(id) ON DELETE RESTRICT,
    entregado_por BIGINT NOT NULL REFERENCES users(id) ON DELETE RESTRICT,
    recibido_por BIGINT REFERENCES users(id) ON DELETE SET NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'prestado',
    fecha_prestamo TIMESTAMPTZ(0) NOT NULL,
    fecha_limite_devolucion TIMESTAMPTZ(0) NOT NULL,
    fecha_devolucion TIMESTAMPTZ(0),
    observaciones VARCHAR(255),
    created_at TIMESTAMPTZ(0),
    updated_at TIMESTAMPTZ(0),
    CONSTRAINT chk_prestamos_sala_estado CHECK (estado IN ('prestado', 'devuelto'))
);

CREATE INDEX IF NOT EXISTS idx_prestamos_estado_limite
    ON prestamos_sala (estado, fecha_limite_devolucion);

CREATE INDEX IF NOT EXISTS idx_prestamos_pase_estado
    ON prestamos_sala (pase_lectura_id, estado);

CREATE INDEX IF NOT EXISTS idx_prestamos_libro_estado
    ON prestamos_sala (libro_id, estado);

-- -----------------------------------------------------------------------------
-- 9. Tablas de Soporte de Laravel / Sanctum
-- -----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS personal_access_tokens (
    id BIGSERIAL PRIMARY KEY,
    tokenable_type VARCHAR(255) NOT NULL,
    tokenable_id BIGINT NOT NULL,
    name TEXT NOT NULL,
    token VARCHAR(64) NOT NULL UNIQUE,
    abilities TEXT,
    last_used_at TIMESTAMP(0),
    expires_at TIMESTAMP(0),
    created_at TIMESTAMP(0),
    updated_at TIMESTAMP(0)
);

CREATE INDEX IF NOT EXISTS personal_access_tokens_tokenable_type_tokenable_id_index
    ON personal_access_tokens (tokenable_type, tokenable_id);

CREATE INDEX IF NOT EXISTS personal_access_tokens_expires_at_index
    ON personal_access_tokens (expires_at);

CREATE TABLE IF NOT EXISTS password_reset_tokens (
    email VARCHAR(255) PRIMARY KEY,
    token VARCHAR(255) NOT NULL,
    created_at TIMESTAMPTZ(0)
);

CREATE TABLE IF NOT EXISTS sessions (
    id VARCHAR(255) PRIMARY KEY,
    user_id BIGINT,
    ip_address VARCHAR(45),
    user_agent TEXT,
    payload TEXT NOT NULL,
    last_activity INTEGER NOT NULL
);

CREATE INDEX IF NOT EXISTS sessions_user_id_index ON sessions (user_id);
CREATE INDEX IF NOT EXISTS sessions_last_activity_index ON sessions (last_activity);

CREATE TABLE IF NOT EXISTS cache (
    key VARCHAR(255) PRIMARY KEY,
    value TEXT NOT NULL,
    expiration INTEGER NOT NULL
);

CREATE INDEX IF NOT EXISTS cache_expiration_index ON cache (expiration);

CREATE TABLE IF NOT EXISTS cache_locks (
    key VARCHAR(255) PRIMARY KEY,
    owner VARCHAR(255) NOT NULL,
    expiration INTEGER NOT NULL
);

CREATE INDEX IF NOT EXISTS cache_locks_expiration_index ON cache_locks (expiration);

CREATE TABLE IF NOT EXISTS jobs (
    id BIGSERIAL PRIMARY KEY,
    queue VARCHAR(255) NOT NULL,
    payload TEXT NOT NULL,
    attempts SMALLINT NOT NULL,
    reserved_at INTEGER,
    available_at INTEGER NOT NULL,
    created_at INTEGER NOT NULL
);

CREATE INDEX IF NOT EXISTS jobs_queue_index ON jobs (queue);

CREATE TABLE IF NOT EXISTS job_batches (
    id VARCHAR(255) PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    total_jobs INTEGER NOT NULL,
    pending_jobs INTEGER NOT NULL,
    failed_jobs INTEGER NOT NULL,
    failed_job_ids TEXT NOT NULL,
    options TEXT,
    cancelled_at INTEGER,
    created_at INTEGER NOT NULL,
    finished_at INTEGER
);

CREATE TABLE IF NOT EXISTS failed_jobs (
    id BIGSERIAL PRIMARY KEY,
    uuid VARCHAR(255) NOT NULL UNIQUE,
    connection TEXT NOT NULL,
    queue TEXT NOT NULL,
    payload TEXT NOT NULL,
    exception TEXT NOT NULL,
    failed_at TIMESTAMP(0) NOT NULL DEFAULT CURRENT_TIMESTAMP
);

COMMIT;
