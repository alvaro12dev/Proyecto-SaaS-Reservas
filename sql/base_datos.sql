-- ============================================================
--  BASE DE DATOS - SISTEMA DE CITAS (MySQL + PHPMailer)
--  Creado: 2026-03-20
-- ============================================================

DROP DATABASE IF EXISTS citas_db;

CREATE DATABASE citas_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE citas_db;

-- ------------------------------------------------------------
--  TABLA: usuarios
--  + email_verificado     → para verificación al registrarse
--  + email_verificado_en  → fecha en que verificó
-- ------------------------------------------------------------
CREATE TABLE usuarios (
    id                  INT             AUTO_INCREMENT PRIMARY KEY,
    nombre              VARCHAR(100)    NOT NULL,
    username            VARCHAR(50)     NOT NULL UNIQUE,
    avatar_url          VARCHAR(255)    NULL,
    rol                 ENUM('propietario', 'cliente', 'admin') NOT NULL DEFAULT 'cliente',
    estado              ENUM('activo', 'bloqueado') NOT NULL DEFAULT 'activo',
    permisos            JSON            NULL,
    email               VARCHAR(255)    NOT NULL UNIQUE,
    telefono            VARCHAR(25)     NULL,
    contrasena          VARCHAR(255)    NOT NULL,
    email_verificado    TINYINT(1)      NOT NULL DEFAULT 0,
    email_verificado_en DATETIME        NULL,
    -- Soft delete: no borramos el usuario de verdad, solo guardamos fecha.
    eliminado_en        DATETIME        NULL,
    creado_en           DATETIME        NOT NULL DEFAULT NOW()
);

-- ------------------------------------------------------------
--  TABLA: negocios
-- ------------------------------------------------------------
CREATE TABLE negocios (
    id          INT             AUTO_INCREMENT PRIMARY KEY,
    usuario_id  INT             NOT NULL,
    nombre      VARCHAR(150)    NOT NULL,
    direccion   VARCHAR(200)    NULL,
    horario_general VARCHAR(120) NULL,
    imagen_url  VARCHAR(255)    NULL,
    creado_en   DATETIME        NOT NULL DEFAULT NOW(),
    CONSTRAINT fk_neg_usuario FOREIGN KEY (usuario_id)
        REFERENCES usuarios(id) ON DELETE CASCADE
);

-- ------------------------------------------------------------
--  TABLA: servicios
--  Incluye precio_base (migracion integrada en este archivo)
-- ------------------------------------------------------------
CREATE TABLE servicios (
    id          INT             AUTO_INCREMENT PRIMARY KEY,
    negocio_id  INT             NOT NULL,
    nombre      VARCHAR(150)    NOT NULL,
    duracion    INT             NOT NULL CHECK (duracion > 0),
    precio_base DECIMAL(10,2)   NULL,
    creado_en   DATETIME        NOT NULL DEFAULT NOW(),
    CONSTRAINT fk_ser_negocio FOREIGN KEY (negocio_id)
        REFERENCES negocios(id) ON DELETE CASCADE
);

-- ------------------------------------------------------------
--  TABLA: disponibilidad
--  dia_semana: 0=lunes ... 6=domingo
-- ------------------------------------------------------------
CREATE TABLE disponibilidad (
    id          INT             AUTO_INCREMENT PRIMARY KEY,
    negocio_id  INT             NOT NULL,
    dia_semana  TINYINT         NOT NULL CHECK (dia_semana BETWEEN 0 AND 6),
    hora_inicio TIME            NOT NULL,
    hora_fin    TIME            NOT NULL,
    CONSTRAINT chk_horario CHECK (hora_fin > hora_inicio),
    CONSTRAINT fk_disp_negocio FOREIGN KEY (negocio_id)
        REFERENCES negocios(id) ON DELETE CASCADE
);

-- ------------------------------------------------------------
--  TABLA: citas
--  + cliente_nombre    → para el email de confirmación/recordatorio
--  + cliente_email     → a quién se envía el correo
--  + estado            → pendiente | confirmada | cancelada
--  + confirmada_en     → fecha en que se confirmó
--  + recordatorio_en   → fecha en que se envió el recordatorio
-- ------------------------------------------------------------
CREATE TABLE citas (
    id              INT             AUTO_INCREMENT PRIMARY KEY,
    servicio_id     INT             NOT NULL,
    negocio_id      INT             NOT NULL,
    cliente_nombre  VARCHAR(100)    NOT NULL,
    cliente_email   VARCHAR(255)    NOT NULL,
    fecha           DATE            NOT NULL,
    hora_inicio     TIME            NOT NULL,
    hora_fin        TIME            NOT NULL,
    estado          ENUM(
                        'pendiente',
                        'confirmada',
                        'cancelada'
                    )               NOT NULL DEFAULT 'pendiente',
    confirmada_en   DATETIME        NULL,
    recordatorio_en DATETIME        NULL,
    creado_en       DATETIME        NOT NULL DEFAULT NOW(),
    CONSTRAINT chk_hora_cita CHECK (hora_fin > hora_inicio),
    CONSTRAINT fk_cita_negocio FOREIGN KEY (negocio_id)
        REFERENCES negocios(id) ON DELETE CASCADE,
    CONSTRAINT fk_cita_servicio FOREIGN KEY (servicio_id)
        REFERENCES servicios(id) ON DELETE RESTRICT
);

-- ============================================================
--  ÍNDICES
-- ============================================================
CREATE INDEX idx_negocios_usuario    ON negocios(usuario_id);
CREATE INDEX idx_servicios_negocio   ON servicios(negocio_id);
CREATE INDEX idx_disponibilidad_neg  ON disponibilidad(negocio_id);
CREATE INDEX idx_citas_servicio      ON citas(servicio_id);
CREATE INDEX idx_citas_negocio       ON citas(negocio_id);
CREATE INDEX idx_citas_fecha         ON citas(fecha);
CREATE INDEX idx_citas_estado        ON citas(estado);

-- ------------------------------------------------------------
--  TABLA: planes
--  Catalogo de planes disponibles en la plataforma
-- ------------------------------------------------------------
CREATE TABLE planes (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    codigo              VARCHAR(50) NOT NULL UNIQUE,
    nombre              VARCHAR(100) NOT NULL,
    descripcion         VARCHAR(255) NULL,
    precio              DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    moneda              CHAR(3) NOT NULL DEFAULT 'EUR',
    intervalo           ENUM('none', 'mensual', 'anual') NOT NULL DEFAULT 'none',
    stripe_price_id     VARCHAR(120) NULL,
    orden               INT NOT NULL DEFAULT 0,
    activo              TINYINT(1) NOT NULL DEFAULT 1,
    creado_en           DATETIME NOT NULL DEFAULT NOW(),
    actualizado_en      DATETIME NOT NULL DEFAULT NOW() ON UPDATE NOW()
);

-- ------------------------------------------------------------
--  TABLA: suscripciones
--  Una suscripcion por propietario (usuario_id unico)
-- ------------------------------------------------------------
CREATE TABLE suscripciones (
    id                      INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id              INT NOT NULL UNIQUE,
    plan_id                 INT NOT NULL,
    proveedor               ENUM('stripe', 'manual') NOT NULL DEFAULT 'stripe',
    estado                  ENUM(
                                'activa',
                                'cancelada',
                                'incompleta',
                                'pago_fallido',
                                'prueba',
                                'vencida'
                            ) NOT NULL DEFAULT 'activa',
    stripe_customer_id      VARCHAR(120) NULL,
    stripe_subscription_id  VARCHAR(120) NULL UNIQUE,
    inicio_en               DATETIME NULL,
    periodo_inicio          DATETIME NULL,
    periodo_fin             DATETIME NULL,
    cancelada_en            DATETIME NULL,
    creado_en               DATETIME NOT NULL DEFAULT NOW(),
    actualizado_en          DATETIME NOT NULL DEFAULT NOW() ON UPDATE NOW(),
    CONSTRAINT fk_suscripcion_usuario FOREIGN KEY (usuario_id)
        REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_suscripcion_plan FOREIGN KEY (plan_id)
        REFERENCES planes(id) ON DELETE RESTRICT
);

-- ------------------------------------------------------------
--  TABLA: pagos
--  Historial de cobros por suscripcion
-- ------------------------------------------------------------
CREATE TABLE pagos (
    id                          INT AUTO_INCREMENT PRIMARY KEY,
    suscripcion_id              INT NOT NULL,
    usuario_id                  INT NOT NULL,
    plan_id                     INT NOT NULL,
    estado                      ENUM('pendiente', 'pagado', 'fallido', 'reembolsado', 'cancelado') NOT NULL DEFAULT 'pendiente',
    monto                       DECIMAL(10,2) NOT NULL,
    moneda                      CHAR(3) NOT NULL DEFAULT 'EUR',
    stripe_event_id             VARCHAR(120) NULL,
    stripe_invoice_id           VARCHAR(120) NULL,
    stripe_payment_intent_id    VARCHAR(120) NULL,
    stripe_charge_id            VARCHAR(120) NULL,
    pagado_en                   DATETIME NULL,
    metadata                    JSON NULL,
    creado_en                   DATETIME NOT NULL DEFAULT NOW(),
    CONSTRAINT fk_pago_suscripcion FOREIGN KEY (suscripcion_id)
        REFERENCES suscripciones(id) ON DELETE CASCADE,
    CONSTRAINT fk_pago_usuario FOREIGN KEY (usuario_id)
        REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_pago_plan FOREIGN KEY (plan_id)
        REFERENCES planes(id) ON DELETE RESTRICT
);

CREATE INDEX idx_planes_codigo       ON planes(codigo);
CREATE INDEX idx_planes_activo       ON planes(activo);
CREATE INDEX idx_sus_usuario         ON suscripciones(usuario_id);
CREATE INDEX idx_sus_plan            ON suscripciones(plan_id);
CREATE INDEX idx_sus_estado          ON suscripciones(estado);
CREATE INDEX idx_sus_stripe_sub      ON suscripciones(stripe_subscription_id);
CREATE INDEX idx_pagos_suscripcion   ON pagos(suscripcion_id);
CREATE INDEX idx_pagos_usuario       ON pagos(usuario_id);
CREATE INDEX idx_pagos_plan          ON pagos(plan_id);
CREATE INDEX idx_pagos_estado        ON pagos(estado);
CREATE INDEX idx_pagos_evento        ON pagos(stripe_event_id);
CREATE INDEX idx_pagos_invoice       ON pagos(stripe_invoice_id);

-- ============================================================
--  DATOS INICIALES DE PLANES
-- ============================================================
INSERT INTO planes (codigo, nombre, descripcion, precio, moneda, intervalo, stripe_price_id, orden, activo)
VALUES
    ('free', 'Free', 'Plan gratuito con funciones basicas.', 0.00, 'EUR', 'none', NULL, 1, 1),
    ('premium_mensual', 'Premium mensual', 'Plan premium con facturacion mensual.', 19.90, 'EUR', 'mensual', NULL, 2, 1),
    ('premium_anual', 'Premium anual', 'Plan premium con facturacion anual.', 199.00, 'EUR', 'anual', NULL, 3, 1);

-- ============================================================
--  ADMIN INICIAL
--  Este usuario sirve para entrar al panel global.
--  La contrasena es la misma que ya estaba creada antes
--  porque mantenemos el hash antiguo.
-- ============================================================
INSERT INTO usuarios (
    nombre,
    username,
    avatar_url,
    rol,
    estado,
    permisos,
    email,
    telefono,
    contrasena,
    email_verificado,
    email_verificado_en,
    eliminado_en
) VALUES (
    'Administrador',
    'admin_root',
    NULL,
    'admin',
    'activo',
    '{"acceso_panel":true,"gestionar_negocios":true,"gestionar_usuarios":true,"bloquear_usuarios":true,"eliminar_usuarios":true,"editar_roles":true}',
    'admin@reservafacil.local',
    NULL,
    '$2y$10$qiFJLTv.DmVMQRvyMFvsVudbcvMoYY/1BODZqZ.kCYArCYzxQr4pe',
    1,
    NOW(),
    NULL
);
-- ============================================================
--  CONSULTAS DE ESTADISTICAS (DASHBOARD)
--  Nota: Cambia los valores de ejemplo antes de ejecutar.
-- ============================================================

-- Variables de ejemplo para pruebas manuales
SET @usuario_id = 1;
SET @negocio_id = 1;

-- 1) Citas de hoy
SELECT COUNT(*) AS citas_hoy
FROM citas c
INNER JOIN negocios n ON n.id = c.negocio_id
WHERE n.usuario_id = @usuario_id
  AND c.negocio_id = @negocio_id
  AND c.fecha = CURDATE();

-- 2) Citas de la semana actual (lunes a domingo)
SELECT COUNT(*) AS citas_semana
FROM citas c
INNER JOIN negocios n ON n.id = c.negocio_id
WHERE n.usuario_id = @usuario_id
  AND c.negocio_id = @negocio_id
  AND c.fecha BETWEEN DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY)
                  AND DATE_ADD(DATE_SUB(CURDATE(), INTERVAL WEEKDAY(CURDATE()) DAY), INTERVAL 6 DAY);

-- 3) Citas del mes actual
SELECT COUNT(*) AS citas_mes
FROM citas c
INNER JOIN negocios n ON n.id = c.negocio_id
WHERE n.usuario_id = @usuario_id
  AND c.negocio_id = @negocio_id
  AND YEAR(c.fecha) = YEAR(CURDATE())
  AND MONTH(c.fecha) = MONTH(CURDATE());

