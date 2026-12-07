-- =====================================================================
-- SIGAU - Sistema de Gestión Académica-Administrativa (Universidad en Línea)
-- Entregable III - Script DDL (creación de la base de datos)
-- Motor: MariaDB 10.4+ (XAMPP) o MySQL 8   |   InnoDB, utf8mb4   |   21 tablas + 1 vista
-- Uso (XAMPP): phpMyAdmin > Importar este archivo, o abrir http://localhost/sigau/instalar.php
-- AVISO: este script BORRA la base de datos 'sigau' si ya existe y la crea de nuevo.
-- =====================================================================
DROP DATABASE IF EXISTS sigau;
CREATE DATABASE sigau CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sigau;

-- Roles del sistema (estudiante, docente, administrador académico y administrador financiero).
CREATE TABLE rol (
  id_rol INT AUTO_INCREMENT NOT NULL,
  nombre VARCHAR(40) NOT NULL UNIQUE,
  descripcion VARCHAR(150),
  PRIMARY KEY (id_rol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cuentas de acceso de todos los actores; guarda credenciales cifradas, estado e intentos fallidos.
CREATE TABLE usuario (
  id_usuario INT AUTO_INCREMENT NOT NULL,
  id_rol INT NOT NULL,
  correo VARCHAR(120) NOT NULL UNIQUE,
  contrasena_hash VARCHAR(255) NOT NULL,
  nombres VARCHAR(80) NOT NULL,
  apellidos VARCHAR(80) NOT NULL,
  cedula VARCHAR(20) NOT NULL UNIQUE,
  telefono VARCHAR(20),
  estado VARCHAR(15) DEFAULT 'Activo' CHECK (estado IN ('Activo','Bloqueado','Inactivo')),
  intentos_fallidos INT DEFAULT 0,
  ultimo_acceso DATETIME,
  PRIMARY KEY (id_usuario),
  CONSTRAINT fk_usuario_id_rol FOREIGN KEY (id_rol) REFERENCES rol(id_rol)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Mensajes enviados al usuario por correo y por el portal.
CREATE TABLE notificacion (
  id_notificacion INT AUTO_INCREMENT NOT NULL,
  id_usuario INT NOT NULL,
  asunto VARCHAR(150),
  mensaje TEXT,
  canal VARCHAR(15) CHECK (canal IN ('Correo','Portal')),
  fecha_envio DATETIME DEFAULT CURRENT_TIMESTAMP,
  leida BOOLEAN DEFAULT FALSE,
  PRIMARY KEY (id_notificacion),
  CONSTRAINT fk_notificacion_id_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Registro de operaciones críticas (matrícula, pagos, cambios de nota) con usuario, fecha e IP.
CREATE TABLE auditoria (
  id_auditoria BIGINT AUTO_INCREMENT NOT NULL,
  id_usuario INT NOT NULL,
  accion VARCHAR(60),
  entidad VARCHAR(60),
  id_registro BIGINT,
  fecha_hora DATETIME DEFAULT CURRENT_TIMESTAMP,
  ip_origen VARCHAR(45),
  PRIMARY KEY (id_auditoria),
  CONSTRAINT fk_auditoria_id_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Programas de pregrado ofrecidos en línea.
CREATE TABLE carrera (
  id_carrera INT AUTO_INCREMENT NOT NULL,
  nombre VARCHAR(120) NOT NULL,
  creditos_totales INT,
  estado VARCHAR(15) DEFAULT 'Activa' CHECK (estado IN ('Activa','Inactiva')),
  PRIMARY KEY (id_carrera)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Datos académicos del estudiante, vinculado a su cuenta y a su carrera.
CREATE TABLE estudiante (
  id_estudiante INT AUTO_INCREMENT NOT NULL,
  id_usuario INT NOT NULL,
  id_carrera INT,
  codigo_estudiante VARCHAR(20) NOT NULL UNIQUE,
  fecha_ingreso DATE,
  estado_academico VARCHAR(20),
  PRIMARY KEY (id_estudiante),
  CONSTRAINT fk_estudiante_id_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario),
  CONSTRAINT fk_estudiante_id_carrera FOREIGN KEY (id_carrera) REFERENCES carrera(id_carrera)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Datos del personal docente, vinculado a su cuenta.
CREATE TABLE docente (
  id_docente INT AUTO_INCREMENT NOT NULL,
  id_usuario INT NOT NULL,
  codigo_docente VARCHAR(20) NOT NULL UNIQUE,
  especialidad VARCHAR(100),
  PRIMARY KEY (id_docente),
  CONSTRAINT fk_docente_id_usuario FOREIGN KEY (id_usuario) REFERENCES usuario(id_usuario)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Períodos lectivos con sus fechas de clases y ventana de matrícula.
CREATE TABLE periodo_academico (
  id_periodo INT AUTO_INCREMENT NOT NULL,
  nombre VARCHAR(40) NOT NULL,
  fecha_inicio DATE NOT NULL,
  fecha_fin DATE NOT NULL,
  inicio_matricula DATE,
  fin_matricula DATE,
  estado VARCHAR(15) DEFAULT 'Planificado' CHECK (estado IN ('Planificado','Abierto','Cerrado')),
  PRIMARY KEY (id_periodo),
  CONSTRAINT ck_periodo_fechas CHECK (fecha_fin > fecha_inicio AND fin_matricula >= inicio_matricula)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Asignaturas del plan de estudios de cada carrera.
CREATE TABLE curso (
  id_curso INT AUTO_INCREMENT NOT NULL,
  id_carrera INT NOT NULL,
  codigo VARCHAR(15) NOT NULL UNIQUE,
  nombre VARCHAR(120) NOT NULL,
  creditos INT,
  ciclo INT,
  PRIMARY KEY (id_curso),
  CONSTRAINT fk_curso_id_carrera FOREIGN KEY (id_carrera) REFERENCES carrera(id_carrera)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Entidad asociativa que relaciona un curso con los cursos que debe haber aprobado antes.
CREATE TABLE prerrequisito (
  id_curso INT NOT NULL,
  id_curso_requisito INT NOT NULL,
  PRIMARY KEY (id_curso, id_curso_requisito),
  CONSTRAINT fk_prerrequisito_id_curso FOREIGN KEY (id_curso) REFERENCES curso(id_curso),
  CONSTRAINT fk_prerrequisito_id_curso_requisito FOREIGN KEY (id_curso_requisito) REFERENCES curso(id_curso)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Oferta de un curso en un período, con docente asignado y cupos.
CREATE TABLE grupo_curso (
  id_grupo INT AUTO_INCREMENT NOT NULL,
  id_curso INT NOT NULL,
  id_periodo INT NOT NULL,
  id_docente INT,
  codigo_grupo VARCHAR(10),
  cupo_maximo INT,
  cupo_disponible INT CHECK (cupo_disponible >= 0),
  PRIMARY KEY (id_grupo),
  CONSTRAINT fk_grupo_curso_id_curso FOREIGN KEY (id_curso) REFERENCES curso(id_curso),
  CONSTRAINT fk_grupo_curso_id_periodo FOREIGN KEY (id_periodo) REFERENCES periodo_academico(id_periodo),
  CONSTRAINT fk_grupo_curso_id_docente FOREIGN KEY (id_docente) REFERENCES docente(id_docente),
  CONSTRAINT ck_grupo_cupo CHECK (cupo_disponible <= cupo_maximo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Sesiones programadas de cada grupo (día, hora, modalidad y enlace de la sesión virtual).
CREATE TABLE horario (
  id_horario INT AUTO_INCREMENT NOT NULL,
  id_grupo INT NOT NULL,
  dia_semana VARCHAR(10),
  hora_inicio TIME,
  hora_fin TIME,
  modalidad VARCHAR(20) CHECK (modalidad IN ('Videoconferencia','Asincrónica')),
  enlace_sesion VARCHAR(255),
  PRIMARY KEY (id_horario),
  CONSTRAINT fk_horario_id_grupo FOREIGN KEY (id_grupo) REFERENCES grupo_curso(id_grupo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Anuncios y materiales que el docente publica para su grupo.
CREATE TABLE anuncio (
  id_anuncio INT AUTO_INCREMENT NOT NULL,
  id_grupo INT NOT NULL,
  titulo VARCHAR(150),
  contenido TEXT,
  archivo_adjunto VARCHAR(255),
  fecha_publicacion DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_anuncio),
  CONSTRAINT fk_anuncio_id_grupo FOREIGN KEY (id_grupo) REFERENCES grupo_curso(id_grupo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Inscripción de un estudiante en un período académico.
CREATE TABLE matricula (
  id_matricula INT AUTO_INCREMENT NOT NULL,
  id_estudiante INT NOT NULL,
  id_periodo INT NOT NULL,
  fecha_matricula DATETIME DEFAULT CURRENT_TIMESTAMP,
  estado VARCHAR(15) DEFAULT 'Confirmada' CHECK (estado IN ('Confirmada','Cancelada')),
  total_creditos INT,
  PRIMARY KEY (id_matricula),
  CONSTRAINT fk_matricula_id_estudiante FOREIGN KEY (id_estudiante) REFERENCES estudiante(id_estudiante),
  CONSTRAINT fk_matricula_id_periodo FOREIGN KEY (id_periodo) REFERENCES periodo_academico(id_periodo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Grupos en los que queda inscrito el estudiante dentro de una matrícula.
CREATE TABLE detalle_matricula (
  id_detalle INT AUTO_INCREMENT NOT NULL,
  id_matricula INT NOT NULL,
  id_grupo INT NOT NULL,
  estado VARCHAR(15) DEFAULT 'Inscrito' CHECK (estado IN ('Inscrito','Retirado')),
  PRIMARY KEY (id_detalle),
  CONSTRAINT fk_detalle_matricula_id_matricula FOREIGN KEY (id_matricula) REFERENCES matricula(id_matricula),
  CONSTRAINT fk_detalle_matricula_id_grupo FOREIGN KEY (id_grupo) REFERENCES grupo_curso(id_grupo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Notas registradas por evaluación para cada inscripción.
CREATE TABLE calificacion (
  id_calificacion INT AUTO_INCREMENT NOT NULL,
  id_detalle INT NOT NULL,
  tipo_evaluacion VARCHAR(40),
  nota DECIMAL(5,2) NOT NULL CHECK (nota BETWEEN 0 AND 100),
  fecha_registro DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_calificacion),
  UNIQUE KEY uq_calif_detalle_tipo (id_detalle, tipo_evaluacion),
  CONSTRAINT fk_calificacion_id_detalle FOREIGN KEY (id_detalle) REFERENCES detalle_matricula(id_detalle)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Asistencia (presente, tardanza o ausente) a las sesiones virtuales.
CREATE TABLE asistencia (
  id_asistencia INT AUTO_INCREMENT NOT NULL,
  id_detalle INT NOT NULL,
  fecha_sesion DATE,
  estado_asistencia VARCHAR(10) CHECK (estado_asistencia IN ('Presente','Tardanza','Ausente')),
  PRIMARY KEY (id_asistencia),
  UNIQUE KEY uq_asist_detalle_fecha (id_detalle, fecha_sesion),
  CONSTRAINT fk_asistencia_id_detalle FOREIGN KEY (id_detalle) REFERENCES detalle_matricula(id_detalle)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Órdenes de cobro generadas por la matrícula u otros conceptos.
CREATE TABLE orden_pago (
  id_orden INT AUTO_INCREMENT NOT NULL,
  id_estudiante INT NOT NULL,
  id_matricula INT,
  concepto VARCHAR(100) NOT NULL,
  monto DECIMAL(10,2) NOT NULL CHECK (monto >= 0),
  fecha_emision DATE NOT NULL,
  fecha_vencimiento DATE,
  estado VARCHAR(15) DEFAULT 'Pendiente' CHECK (estado IN ('Pendiente','Parcial','Pagada','Vencida','Cancelada')),
  PRIMARY KEY (id_orden),
  CONSTRAINT fk_orden_pago_id_estudiante FOREIGN KEY (id_estudiante) REFERENCES estudiante(id_estudiante),
  CONSTRAINT fk_orden_pago_id_matricula FOREIGN KEY (id_matricula) REFERENCES matricula(id_matricula),
  CONSTRAINT ck_orden_fechas CHECK (fecha_vencimiento >= fecha_emision)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Transacciones recibidas desde la pasarela de pago y su estado de conciliación.
CREATE TABLE pago (
  id_pago INT AUTO_INCREMENT NOT NULL,
  id_orden INT NOT NULL,
  referencia_pasarela VARCHAR(60) NOT NULL UNIQUE,
  metodo_pago VARCHAR(30),
  monto DECIMAL(10,2) NOT NULL CHECK (monto > 0),
  fecha_pago DATETIME DEFAULT CURRENT_TIMESTAMP,
  estado_conciliacion VARCHAR(15) DEFAULT 'En proceso' CHECK (estado_conciliacion IN ('En proceso','Conciliado','Inconsistente')),
  PRIMARY KEY (id_pago),
  CONSTRAINT fk_pago_id_orden FOREIGN KEY (id_orden) REFERENCES orden_pago(id_orden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Recibo emitido por cada pago conciliado.
CREATE TABLE recibo (
  id_recibo INT AUTO_INCREMENT NOT NULL,
  id_pago INT NOT NULL UNIQUE,
  numero_recibo VARCHAR(20) NOT NULL UNIQUE,
  fecha_emision DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_recibo),
  CONSTRAINT fk_recibo_id_pago FOREIGN KEY (id_pago) REFERENCES pago(id_pago)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Certificados y constancias digitales solicitados por el estudiante, con código de validación.
CREATE TABLE certificado (
  id_certificado INT AUTO_INCREMENT NOT NULL,
  id_estudiante INT NOT NULL,
  tipo VARCHAR(40),
  motivo VARCHAR(150),
  codigo_verificacion VARCHAR(40) NOT NULL UNIQUE,
  fecha_solicitud DATETIME DEFAULT CURRENT_TIMESTAMP,
  fecha_emision DATETIME,
  estado VARCHAR(15) DEFAULT 'Solicitado' CHECK (estado IN ('Solicitado','Emitido','Rechazado')),
  archivo_pdf VARCHAR(255),
  PRIMARY KEY (id_certificado),
  CONSTRAINT fk_certificado_id_estudiante FOREIGN KEY (id_estudiante) REFERENCES estudiante(id_estudiante)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Índices de apoyo a las consultas y reportes más frecuentes
CREATE INDEX ix_usuario_rol       ON usuario(id_rol);
CREATE INDEX ix_grupo_periodo     ON grupo_curso(id_periodo, id_curso);
CREATE INDEX ix_detalle_grupo     ON detalle_matricula(id_grupo);
CREATE INDEX ix_matricula_est     ON matricula(id_estudiante, id_periodo);
CREATE INDEX ix_calif_detalle     ON calificacion(id_detalle);
CREATE INDEX ix_orden_estudiante  ON orden_pago(id_estudiante, estado);
CREATE INDEX ix_pago_orden        ON pago(id_orden);
CREATE INDEX ix_audit_fecha       ON auditoria(fecha_hora);

-- Nota final de cada inscripción: usa la 'Nota final' si existe (períodos antiguos) o pondera
-- Parcial 1 (30 %) + Parcial 2 (30 %) + Final (40 %) cuando las tres evaluaciones están registradas.
CREATE OR REPLACE VIEW v_nota_final AS
SELECT d.id_detalle,
       COALESCE(
         MAX(CASE WHEN c.tipo_evaluacion = 'Nota final' THEN c.nota END),
         CASE WHEN COUNT(DISTINCT CASE WHEN c.tipo_evaluacion IN ('Parcial 1','Parcial 2','Final') THEN c.tipo_evaluacion END) = 3
              THEN ROUND(0.3 * MAX(CASE WHEN c.tipo_evaluacion = 'Parcial 1' THEN c.nota END)
                       + 0.3 * MAX(CASE WHEN c.tipo_evaluacion = 'Parcial 2' THEN c.nota END)
                       + 0.4 * MAX(CASE WHEN c.tipo_evaluacion = 'Final'     THEN c.nota END), 1)
         END) AS nota_final
  FROM detalle_matricula d
  LEFT JOIN calificacion c ON c.id_detalle = d.id_detalle
 GROUP BY d.id_detalle;
