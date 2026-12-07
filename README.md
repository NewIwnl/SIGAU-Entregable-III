# SIGAU – Entregable III

Sistema de Gestión Académica-Administrativa para una Universidad en Línea.
Universidad de Panamá · Facultad de Informática, Electrónica y Comunicación · Análisis y Diseño de Sistemas (INF 323-2046) · Prof. Saulo Aizprúa.

**Autores:** Carlos Mendoza, Anthony Chanis y Martin Hernández.

## Contenido del repositorio

| Carpeta / archivo | Qué contiene |
|---|---|
| `SIGAU-APP/` | **La aplicación web** (PHP + MySQL) |
| `Base_de_Datos/` | Scripts SQL: estructura (21 tablas y 1 vista) y datos de prueba |
| `Diagramas_Ejecutables/` | Diagramas editables (.drawio) |
| `imagenes/` | Diagramas, interfaces y logo en imagen |
| `Entregable_III_SIGAU_APA.pdf` / `.docx` | Documento unificado de los Entregables I, II y III |
| `LEEME_Base_de_Datos.txt` | Pasos para correr la base de datos en XAMPP |

## Cómo correr la aplicación (XAMPP)

1. Instalar XAMPP (Apache + MySQL, PHP 7.4 o superior).
2. Copiar la carpeta `SIGAU-APP` completa dentro de `C:\xampp\htdocs\` y **renombrarla a `sigau`** (la aplicación se abre en `http://localhost/sigau/`).
3. En el Panel de XAMPP, pulsar **Start** en **Apache** y **MySQL**.
4. Abrir `http://localhost/phpmyadmin`, ir a **Importar** y cargar, en este orden:
   1. `SIGAU-APP/sql/01_estructura.sql`
   2. `SIGAU-APP/sql/02_datos_iniciales.sql`
5. Abrir `http://localhost/sigau/` e iniciar sesión con una cuenta de prueba.

La conexión a la base de datos se cambia en `includes/config.php` (por defecto: usuario `root`, sin contraseña, base `sigau`).

## Cuentas de prueba

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador académico | l.perez@sigau.edu.pa | Academico#2026 |
| Administrador financiero | d.vega@sigau.edu.pa | Financiero#2026 |
| Docente | c.rivas@sigau.edu.pa | Docente#2026 |
| Estudiante | c.mendoza@sigau.edu.pa | Estudiante#2026 |

La lista completa de usuarios está en `LEEME.txt` de la aplicación. Un estudiante nuevo también puede crear su cuenta con **Crear cuenta** en el login.

Los datos y pagos son de prueba; el pago es una simulación.
