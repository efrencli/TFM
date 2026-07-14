# Trasiego — Plataforma de Control de Horas y Presencia Laboral

Este proyecto corresponde al **Trabajo Fin de Máster (TFM)** del **Máster en Desarrollo con IA de BIGschool**, desarrollado por el alumno **Efrén Rodríguez Climent**. Es una solución corporativa de alto rendimiento, moderna y ligera diseñada para la gestión, registro y control horario de los trabajadores de una empresa, adaptada a la normativa de registro obligatorio de jornada laboral en España (Real Decreto-ley 8/2019).

> [!IMPORTANT]
> **ENTORNO DE DEMOSTRACIÓN EN VIVO (PRODUCCIÓN):**
> Puedes acceder y probar el proyecto en tiempo real en la siguiente dirección:
> 🔗 **[https://ftwj28ddbc.28.sub-site.eu/trasiego/](https://ftwj28ddbc.28.sub-site.eu/trasiego/)**
>
> **Credenciales rápidas de acceso (Contraseña para todos: `Password123`):**
> * 👑 **Administrador General (Super Manager):** `superadmin`
> * 🧑‍💼 **Responsable de Centro (Manager):** `manager.montana`
> * 👷 **Trabajador (Worker):** `worker.cocina1`

---

## Índice de Contenidos
1. [a. Descripción General del Proyecto](#a-descripción-general-del-proyecto)
   - [Características Destacadas](#características-destacadas)
   - [Diagrama de la Arquitectura del Sistema](#diagrama-de-la-arquitectura-del-sistema)
2. [b. Stack Tecnológico Utilizado](#b-stack-tecnológico-utilizado)
   - [Frontend (Cliente)](#-frontend-cliente)
   - [Backend (Servidor)](#-backend-servidor)
   - [Base de Datos y Persistencia](#-base-de-datos-y-persistencia)
   - [Medidas de Seguridad e Integridad de Datos](#-medidas-de-seguridad-e-integridad-de-datos)
3. [c. Información sobre su Instalación y Ejecución](#c-información-sobre-su-instalación-y-ejecución)
   - [1. Requisitos Previos](#1-requisitos-previos)
   - [2. Despliegue de Archivos y Permisos](#2-despliegue-de-archivos-y-permisos)
   - [3. Inicialización de la Base de Datos](#3-inicialización-de-la-base-de-datos)
   - [4. Configuración del Entorno](#4-configuración-del-entorno)
   - [5. Carga de Datos de Prueba (Seeding)](#5-carga-de-datos-de-prueba-seeding)
   - [6. Tareas Programadas (Cron Job)](#6-tareas-programadas-cron-job)
   - [7. Diagnóstico e Integración de IA](#7-diagnóstico-e-integración-de-ia)
   - [8. Guía para Pruebas Locales de Biometría (WebAuthn)](#8-guía-para-pruebas-locales-de-biometría-webauthn)
4. [d. Estructura del Proyecto](#d-estructura-del-proyecto)
5. [e. Funcionalidades Principales](#e-funcionalidades-principales)
   - [Funcionalidades del Trabajador](#1-funcionalidades-para-el-trabajador-empleado)
   - [Funcionalidades del Responsable (Manager)](#2-funcionalidades-para-el-responsable-manager)
   - [Funcionalidades del Administrador General (Super Manager)](#3-funcionalidades-exclusivas-del-administrador-general-super-manager)
6. [f. Usuarios y Contraseñas de Prueba](#f-usuarios-y-contraseñas-de-prueba)
7. [Guía de Verificación Rápida](#guía-de-verificación-rápida-de-flujo)

---

## a. Descripción General del Proyecto

**Trasiego** es una plataforma web corporativa concebida como una **Progressive Web App (PWA)** de arquitectura modular y descentralizada. Ha sido diseñada con el objetivo de simplificar y dotar de máxima fiabilidad a los registros de presencia y control horario del personal en sectores de alta movilidad o dinamismo.

### Características Destacadas

1. **Funcionamiento e Integridad Offline (PWA):** Los empleados pueden fichar su entrada o salida en zonas sin cobertura. La aplicación encola los fichajes localmente en el dispositivo y los sincroniza automáticamente con el servidor una vez restablecida la red, preservando la hora real del cliente.
2. **Cortesía Horaria Inteligente:** Cada turno tiene un margen de tolerancia configurable en minutos (`grace_minutes`). Si el trabajador ficha dentro del margen de cortesía, la hora se autoajusta automáticamente a la obligatoria sin generar incidencias.
3. **Geolocalización y Geocercas (Geofencing):** Captura coordenadas geográficas GPS en el fichaje y calcula la distancia respecto a su centro de trabajo. Si el registro se produce fuera del radio permitido, el sistema lo etiqueta como "Fuera de Rango" para auditoría.
4. **Módulo de Firma Digital en Caliente (Canvas Pad):** Módulo que permite a los trabajadores firmar mensualmente su hoja de jornada de forma interactiva en la pantalla táctil de su móvil o con el ratón. La firma se almacena en base de datos en formato Base64 PNG e **incrusta en los informes mensuales en PDF** oficiales junto a marcas de tiempo de validación legal.
5. **Mapa GPS y Geofencing Interactivo (Leaflet.js):** Panel visual para el supervisor que dibuja un mapa interactivo con la distribución geográfica de los centros (con círculos que representan la geocerca permitida) y de los fichajes diarios, resaltando con pins parpadeantes de sirena (🚨) los fichajes ilegítimos realizados fuera de rango.
6. **Módulo de Calendario y Ausencias (Grid Calendar):** Calendario laboral interactivo para el empleado que renderiza visualmente sus vacaciones (`VACATION`), bajas médicas (`SICK_LEAVE`) y asuntos propios (`PERSONAL_DAYS`) con códigos de colores intuitivos.
7. **Notificaciones Push Nativas (PWA Notification API):** Sistema de notificaciones en tiempo real del sistema operativo. Mediante el Service Worker, la aplicación alerta al empleado de cambios en su estado (vacaciones aprobadas, etc.) y le redirige automáticamente a la sección correspondiente al pulsar sobre la notificación.
8. **Dashboard Analítico Premium (Chart.js):** Panel de mando para gestores enriquecido con gráficos interactivos que analizan dinámicamente la puntualidad de hoy, horas de trabajo diarias acumuladas y el resumen semanal con efectos de degradado claro/oscuro.
9. **Autenticación Biométrica (WebAuthn / FIDO2):** Soporte nativo para el estándar WebAuthn. Permite a los empleados iniciar sesión de forma instantánea usando sensores físicos (huella dactilar, Windows Hello, FaceID/TouchID).
10. **Análisis por IA de Asistencia:** Módulo desacoplado y multi-proveedor (OpenAI, Claude, Gemini, Ollama). Permite a la directiva analizar retrasos acumulados y predecir tendencias de personal en lenguaje natural.

### Diagrama de la Arquitectura del Sistema

```mermaid
graph TD
    U[Usuarios: Trabajador / Manager / Super Manager] -->|Interacción SPA / PWA| F[Frontend: HTML5, CSS3, Vanilla JS]
    F -->|Service Worker: caché GET, bypass POST, Notificaciones Push| SW[Funcionamiento PWA]
    F -->|Fetch API / JSON + X-CSRF-Token| API[Front Controller API: PHP Puro]
    API -->|validateCsrf · generateSecureToken · initSecureSession| SEC[Capa de Seguridad]
    API -->|Capa de Helpers e Integraciones| INCL[webauthn_helper · Leaflet · Chart.js · Canvas]
    API -->|Módulo Analítico de IA| AI[Módulo IA: OpenAI / Claude / Gemini / Ollama]
    API -->|PDO / Sentencias Preparadas| DB[(Base de Datos: MySQL InnoDB)]
    DB --> T1[users: avatar · roles]
    DB --> T2[clocks & centers: GPS geocerca]
    DB --> T3[monthly_signatures: firmas base64]
    DB --> T4[absences: vacaciones & bajas]
```

---

## b. Stack Tecnológico Utilizado

El stack de desarrollo ha sido seleccionado priorizando la rapidez de carga, la independencia de dependencias masivas del lado del servidor y la máxima compatibilidad nativa:

### 🖥️ Frontend (Cliente)
*   **HTML5 Semántico:** Estructura limpia de la SPA y landing page orientada al posicionamiento SEO.
*   **CSS3 (Vanilla CSS — Premium Aesthetic):**
    *   **Diseño Fluido y Adaptativo:** Implementado con CSS Grid y Flexbox.
    *   **Arquitectura de Variables CSS:** Permite alternar instantáneamente entre los temas Claro y Oscuro de alta fidelidad.
    *   **Micro-animaciones:** Efectos dinámicos en botones, alertas, tarjetas de geolocalización parpadeantes (`pulse-gps`) y transiciones de carga.
*   **JavaScript (ES6+ Reactivo):** Programación pura orientada al rendimiento. El módulo `api.js` actúa como wrapper sobre `Fetch API` inyectando automáticamente la cabecera `X-CSRF-Token` y persistiendo datos temporales de firma y coordenadas.
*   **Librerías CDN Externas:**
    *   `Leaflet.js (v1.9.4)`: Sistema de mapeo y representación de geocercas GPS interactivo.
    *   `Chart.js (v4.x)`: Panel de gráficos de horas y puntualidad del personal en tiempo real.
    *   `jsPDF` y `jsPDF AutoTable` para la generación de PDF estructurados del control de horas mensual firmado digitalmente.
    *   `SheetJS / xlsx` para la exportación directa de planillas horarias detalladas a Excel.

### ⚙️ Backend (Servidor)
*   **PHP 8.2 Puro (Procedural):** Lógica del servidor estructurada sin dependencias externas de frameworks pesados, garantizando tiempos de respuesta mínimos.
*   **Rutas Amigables (Front Controller):** Endpoint unificado que gestiona las peticiones REST (`app/index.php`) a través de un archivo `.htaccess` configurado en Apache.
*   **Motor Criptográfico WebAuthn (FIDO2):** Lógica nativa de verificación de firmas criptográficas biométricas.
*   **Autogestión Automática de Tablas (Failsafe):** En [db.php](file:///d:/trabajoMIO/TFM/app/config/db.php) se implementó una rutina de control que crea automáticamente las nuevas tablas de firmas (`monthly_signatures`) y ausencias (`absences`) en caliente para facilitar la ejecución.

---

## c. Información sobre su Instalación y Ejecución

### 1. Requisitos Previos
*   **Servidor Web:** Apache con el módulo `mod_rewrite` habilitado (o Nginx configurado para Front Controller).
*   **PHP:** Versión 7.3 o superior (recomendado 8.0+), con extensiones `pdo_mysql`, `openssl`, `json` y `fileinfo` activadas.
*   **Base de Datos:** MySQL 5.7+ o MariaDB equivalente.
*   **Requisito de Seguridad HTTPS / Localhost:** Para que el navegador habilite las APIs nativas de **WebAuthn** (biometría), **Geolocation** (GPS) y **Notification API** (alertas push), la aplicación debe servirse bajo `HTTPS` o ejecutarse en `localhost` (127.0.0.1).

### 2. Despliegue de Archivos y Permisos
1. Copia o clona la raíz del proyecto dentro de la carpeta pública de tu servidor web (por ejemplo, `C:/xampp/htdocs/trasiego/` o `/var/www/html/trasiego/`).
2. Otorga permisos de lectura y escritura al usuario del servidor web en las siguientes carpetas:
    *   `app/backups/` — Necesario para la creación y restauración de copias de seguridad SQL.
    *   `app/uploads/avatars/` — Necesario para el almacenamiento de fotos de perfil de usuarios.

### 3. Inicialización de la Base de Datos
1. Accede a tu gestor de base de datos (por ejemplo, phpMyAdmin o consola MySQL).
2. Crea una nueva base de datos con cotejamiento `utf8mb4_unicode_ci`.
3. Importa el script unificado de la base de datos:
   *   **Archivo Único de Base de Datos:** Ejecuta [schema.sql](file:///d:/trabajoMIO/TFM/app/database/schema.sql) ubicado en `app/database/schema.sql`. Este archivo contiene la definición completa de las tablas iniciales de la aplicación y las de las nuevas fases del TFM (firmas y ausencias).

### 4. Configuración del Entorno
*   **Base de Datos:** Edita el archivo [db.php](file:///d:/trabajoMIO/TFM/app/config/db.php) en `app/config/`:
    ```php
    define('DB_HOST', 'localhost');
    define('DB_NAME', 'tu_nombre_de_bd');
    define('DB_USER', 'tu_usuario_de_mysql');
    define('DB_PASS', 'tu_contrasena_de_mysql');
    define('DB_CHARSET', 'utf8mb4');
    ```

### 5. Carga de Datos de Prueba (Seeding)
El proyecto incluye un completo script semillero que genera automáticamente datos coherentes correspondientes al mes de **Junio de 2026**.
*   **Ejecución por Consola CLI (Recomendado):**
    ```bash
    php app/database/populate_db.php
    ```
*   **Ejecución desde el Navegador:**
    `http://localhost/trasiego/app/database/populate_db.php`

---

## d. Estructura del Proyecto

```text
/ Trasiego (Raíz del TFM)
├── index.html                    # Landing Page promocional con simulador interactivo
├── README.md                     # Este archivo con la documentación detallada
├── TECH_STACK.md                 # Memoria de arquitectura técnica y seguridad ampliada
├── landing_assets/               # Hojas de estilo, JS e imágenes de la Landing Page
├── app/                          # Directorio central de la lógica del sistema SPA / PWA
    ├── index.php                 # Front Controller y contenedor HTML único de la SPA
    ├── service-worker.js         # Service Worker PWA (caches GET, bypass POST, clicks notif)
    ├── manifest.json             # Manifiesto PWA para instalación en móviles y escritorio
    ├── backups/                  # Copias de seguridad SQL (.htaccess protegido)
    ├── uploads/avatars/          # Almacenamiento de fotos de perfil de usuarios
    ├── config/                   # Archivos de configuración de base de datos e IA
    ├── database/                 # Estructura e inicialización de la Base de Datos
    │   ├── schema.sql            # DDL unificado completo (incluye firmas, ausencias, GPS)
    │   └── populate_db.php       # Script PHP para inserción masiva de datos de prueba
    ├── includes/                 # Funciones del sistema e integraciones del servidor
    ├── api/                      # Endpoints de la API RESTful (respuestas JSON)
    │   ├── auth.php              # Autenticación, tokens, WebAuthn y notificaciones
    │   ├── clock.php             # Fichajes con geofencing e incidencias de puntualidad
    │   ├── worker.php            # Firmas canvas, ausencias y perfil de trabajador
    │   └── admin.php             # Dashboard stats, reportes, gestores y procesar ausencias
    └── assets/                   # Archivos estáticos de la aplicación en el cliente
        ├── css/style.css         # Hoja de estilos SPA (temas, animaciones gps)
        └── js/
            ├── app.js            # Controlador principal SPA, vistas, firmas, mapa e intervalos
            ├── api.js            # Wrapper Fetch API con inyección automática CSRF
            └── sw-register.js    # Registro del Service Worker
```

---

## e. Funcionalidades Principales

El sistema está configurado bajo una estricta jerarquía de roles de seguridad (`WORKER`, `MANAGER`, `SUPER_MANAGER`):

### 1. Funcionalidades para el Trabajador (Empleado)
*   **Fichaje Inteligente "One-Click":** Botón de fichaje con geoposicionamiento en tiempo real y tolerancia de cortesía.
*   **Firma Mensual de Jornada (Canvas Pad):** Lienzo interactivo en su sección de historial para estampar su firma del mes directamente en pantalla, quedando vinculada de forma digital y permanente a su informe.
*   **Calendario Laboral de Ausencias:** Calendario visual mensual interactivo (CSS Grid) que colorea y desglosa las vacaciones y bajas autorizadas (verde), pendientes (línea discontinua naranja) o de asuntos propios (azul).
*   **Notificaciones Push PWA:** Recepción nativa en segundo plano de avisos sobre el estado de sus solicitudes con redirección de click a la pestaña del historial.

### 2. Funcionalidades para el Responsable (Manager)
*   **Dashboard de Control Avanzado:** Estadísticas con gráficos dinámicos de Chart.js y lista de personal en vivo.
*   **Mapa Interactivo de Geofencing (Leaflet.js):** Panel visual con marcadores de centros, radio de geocercas permitidas y marcas de fichajes diarios para auditar visualmente infracciones de localización.
*   **Gestión de Ausencias:** Módulo para aprobar o rechazar solicitudes de vacaciones o bajas del personal. Los trabajadores con vacaciones aprobadas **se excluyen automáticamente de las alertas de ausencias críticas**.
*   **Descarga de Informes Oficiales firmados:** Exportación en PDF mensual oficial del registro de jornada, el cual incrusta automáticamente la imagen de la firma estampada por el trabajador y su marca de tiempo legal.

### 3. Funcionalidades Exclusivas del Administrador General (Super Manager)
*   **Bitácora del Sistema (Logs):** Auditoría inalterable de cada evento administrativo o técnico.
*   **Gestor de Backups:** Copias de seguridad atómicas SQL en streaming con rotación automática (máximo 3 respaldos).

---

## f. Usuarios y Contraseñas de Prueba

**Contraseña común para todos los usuarios:** `Password123`

| Rol | Nombre | Usuario | Contexto / Permisos |
| :--- | :--- | :--- | :--- |
| **Super Manager** | Administrador General | `superadmin` | Control total del sistema, auditoría de logs global, copias de seguridad / restauraciones y gestión completa de personal. |
| **Manager** | Carlos Mendoza | `manager.montana` | Supervisor del centro *Restaurante Montaña*. Gestión de turnos, incidencias, mapa GPS de geofencing, justificación de vacaciones y Asistente IA. |
| **Worker** | Javier López | `worker.cocina1` | Empleado de *Restaurante Montaña*. Puede fichar, registrar WebAuthn, firmar mensualmente su hoja de firmas por canvas y solicitar vacaciones en el calendario. |
| **Worker** | Sofía Ruiz | `worker.barra1` | Empleada de *Restaurante Mar*. |

---

## Guía de Verificación Rápida de Flujo

Te sugerimos esta ruta para evaluar de forma rápida todas las mejoras incorporadas al TFM:

```text
[Paso 1] Iniciar sesión como WORKER (Javier López: worker.cocina1 / Password123)
  └── Fichar entrada (captura coordenadas GPS automáticamente)
  └── Ir a Vacaciones → Solicitar periodo de vacaciones (ej: del 15 al 20 de Julio)
  └── Visualizar cómo se dibuja en el Calendario Laboral interactivo
  └── Ir a Historial → Desplazar hasta "Firma Mensual de Jornada" → Firmar en el Canvas Pad
  └── Generar el reporte PDF mensual y comprobar que la firma se incrusta en el documento

[Paso 2] Iniciar sesión como MANAGER (Carlos Mendoza: manager.montana / Password123)
  └── Ver en el Dashboard la tarjeta de alerta en cian: "Solicitudes de Ausencia pendientes"
  └── Entrar a la alerta y Aprobar la solicitud de vacaciones de Javier López
  └── Comprobar que Javier ya no se muestra en el bloque de "Ausencias Críticas" del Dashboard
  └── Ir al Mapa GPS → Auditar geocercas en tiempo real y visualizar los fichajes en vivo
  └── Comprobar el Dashboard interactivo con los gráficos de barras, líneas y doughnut

[Paso 3] Iniciar sesión como SUPER MANAGER (Administrador General: superadmin / Password123)
  └── Ir a Copias de Seguridad → crear un backup manual de la base de datos
  └── Consultar la Bitácora de Auditoría para verificar que los fichajes, firmas y
      aprobaciones de vacaciones de los pasos anteriores quedaron registrados
```

---

> *Proyecto desarrollado como Trabajo Fin de Máster (TFM) del Máster en Desarrollo con IA de BIGschool, realizado por el alumno Efrén Rodríguez Climent para la demostración del potencial de Progressive Web Apps, seguridad web avanzada (CSRF, WebAuthn/FIDO2) e integración de servicios de Inteligencia Artificial en entornos empresariales.*
