# Stack Tecnológico — Control de Horas (Trasiego)

Este documento detalla la arquitectura de software, lenguajes, frameworks, librerías, base de datos, enrutamiento y medidas de seguridad utilizadas en el desarrollo del proyecto **Control de Horas (Trasiego)**.

---

## 🖥️ Frontend (Cliente)

La interfaz de usuario está diseñada como una aplicación web de una sola página (**SPA — Single Page Application**), rápida, moderna y adaptativa para dispositivos móviles y de escritorio.

*   **Lenguajes Core:**
    *   **HTML5:** Estructura semántica de la aplicación y maquetación de vistas dinámicas.
    *   **CSS3 (Vanilla CSS):** Diseño visual limpio y responsivo con soporte nativo de variables CSS (`Custom Properties`) para temas claros/oscuros (`[data-theme="dark"]`), efectos de desenfoque (`glassmorphism` mediante `backdrop-filter`), rejillas (`Grid`) y cajas flexibles (`Flexbox`), transiciones fluidas, keyframe animations y micro-interacciones de interfaz premium. Incluye animaciones de avatar durante la carga de foto de perfil (`.avatar-uploading`, pulso y rotación).
    *   **JavaScript (ES6+):** Lógica del lado del cliente sin frameworks pesados, encargada del ciclo de vida de la aplicación, renderizado dinámico de vistas a partir de plantillas literales (template literals), manipulación directa del DOM y comunicación asíncrona mediante `Fetch API`. Gestiona también el token CSRF en `sessionStorage` para recarga de página sin pérdida de sesión.

*   **Diseño Web & Tipografía:**
    *   **Google Fonts (Inter):** Familia tipográfica moderna optimizada para interfaces de usuario y pantallas de alta densidad (pesos de 400 a 800).
    *   **Iconografía:** Iconos vectoriales renderizados directamente mediante elementos `<svg>` inline para mayor rendimiento, personalización de colores/tamaños y nulo consumo de peticiones HTTP externas.

*   **Capacidades de Progressive Web App (PWA):**
    *   **Service Worker (`service-worker.js`):** Intercepta las solicitudes de red utilizando una estrategia de caché con fallback de red para almacenar en caché recursos estáticos clave: `index.php`, `assets/css/style.css`, `assets/js/app.js`, `assets/js/api.js` y la fuente de Google Fonts. **Importante:** sólo intercepta peticiones `GET` para no interferir con las peticiones `POST` de la API (corrección crítica de compatibilidad con Service Workers y `caches.match()`).
    *   **Registro del Service Worker (`assets/js/sw-register.js`):** Gestiona la instalación del service worker en el cliente de manera no bloqueante.
    *   **Manifiesto de Aplicación Web (`manifest.json`):** Configura la instalación como aplicación nativa en dispositivos móviles y de escritorio (pantalla completa/standalone, orientación, color de fondo `#0f172a`, color de tema `#6c5ce7`, e iconos de `192×192` y `512×512`).
    *   **Soporte Offline y Sincronización:** Detección en tiempo real del estado de la red (ONLINE/OFFLINE) con alerta visual inmediata en el nav superior (`#connection-status`). Cacheado local de acciones y envío automático diferido para soporte offline en fichajes de entrada y salida utilizando la hora real local (`client_time` y `client_date`).

*   **Módulo de API Cliente (`assets/js/api.js`):**
    *   Wrapper centralizado sobre `Fetch API` con inyección automática de la cabecera `X-CSRF-Token` en todas las peticiones de estado mutante (POST, PUT, DELETE), garantizando protección CSRF transparente en toda la aplicación.

*   **Librerías de Terceros (vía CDN):**
    *   **jsPDF (v2.5.1):** Generación dinámica de reportes en PDF en el cliente.
    *   **jsPDF AutoTable (v3.5.28):** Plugin para estructurar tablas de control horario y de incidencias dentro del PDF generado.
    *   **SheetJS / xlsx (v0.18.5):** Generación y exportación de informes detallados a formato de hoja de cálculo Excel (XLSX).

---

## ⚙️ Backend (Servidor)

El backend está diseñado como una API RESTful modular y ligera escrita en PHP puro (sin dependencias de frameworks externos como Laravel o Symfony), lo que garantiza portabilidad y un consumo de recursos sumamente bajo.

*   **Lenguaje de Programación:**
    *   **PHP 8.2:** Utilizado para el procesamiento en el servidor, validaciones, seguridad y APIs.

*   **Paradigma de Programación:**
    *   **Procedural (Procedimental):** Lógica de negocio, enrutamiento y acceso a base de datos están implementados mediante scripts lineales y funciones globales centralizadas, facilitando un flujo de ejecución directo y fácil de auditar.

*   **Arquitectura de Directorios:**
    *   `index.php`: Archivo Front Controller y punto de entrada único para la interfaz gráfica.
    *   `/config/`:
        *   `db.php`: Configuración y establecimiento de la conexión PDO con la base de datos (con control silencioso de excepciones en producción).
    *   `/api/`: Controladores de endpoints REST que gestionan solicitudes mediante JSON:
        *   `auth.php`: Gestión de sesiones y autenticación. Acciones: `login` (con generación de token CSRF), `logout`, `check` (valida sesión activa o token de persistencia, regenera token CSRF), `register_webauthn` / `authenticate_webauthn` (autenticación biométrica), `get_notifications`, `mark_notifications_read`, `save_request` (guardado de solicitudes y alertas) y `request_password`.
        *   `clock.php`: Operaciones de fichaje del trabajador con validación CSRF. Acciones: `status` (estado actual y turno activo), `clock_in` (registro de entrada con cálculo de incidencias, autoajuste horario y aplicación del margen de **cortesía horaria** `grace_minutes`), `clock_out`, `stats`, `requests_history`, `incidents_history` e `history`.
        *   `worker.php`: Operaciones específicas para trabajadores con validación CSRF. Incluye creación de solicitudes (`create_request`) y subida de **foto de perfil/avatar** (`update_avatar`) con validación de tipo MIME, extensión y almacenamiento en `/uploads/avatars/`.
        *   `admin.php`: Lógica exclusiva para administradores/gestores con validación CSRF global:
            *   *Trabajadores:* Listar (`get_workers`), crear/editar con soporte de avatar (`save_worker`) y eliminar (`delete_worker` con borrado en cascada).
            *   *Dashboard y Estadísticas:* Resumen de personal activo hoy (`get_dashboard_stats`), faltas de asistencia y alertas globales.
            *   *Fichajes e Incidencias:* Listar fichajes (`get_all_clocks`), listar incidencias (`get_all_incidents`), resolución (`resolve_incident`) y edición manual (`edit_clock`).
            *   *Solicitudes:* Listar solicitudes de fichaje (`get_requests`) y procesarlas (`process_request`).
            *   *Estructura de la empresa:* Gestión de centros con geofence (`get_centers`, `save_center`) y áreas (`get_areas`, `save_area`).
            *   *Turnos:* Configuración de turnos horarios (`get_shifts`, `save_shift`, `delete_shift`) con campo `grace_minutes` (minutos de cortesía).
            *   *Seguridad y Respaldos:* Ver solicitudes de claves (`get_password_requests`), auditoría de logs (`get_logs`) y gestión de backups (`get_backups`, `create_backup`, `restore_backup`, `download_backup`).
        *   `ai_analysis.php`: Módulo de análisis de inteligencia artificial con validación CSRF. Compatible con múltiples proveedores de IA (OpenAI, Google Gemini, Anthropic Claude, proveedor local). Genera resúmenes ejecutivos de asistencia, tendencias de retrasos y recomendaciones en lenguaje natural.
        *   `cron_backup.php`: Script diseñado para ejecución automática mediante Cron Job diario (05:00 AM) para respaldos desatendidos del sistema.
    *   `/includes/`:
        *   `functions.php`: Funciones auxiliares globales reutilizables:
            *   `initSecureSession()`: Inicialización segura de sesión con `session_status()`, `ini_set` para `HttpOnly`, `Secure` y `SameSite=Lax`, compatible con PHP 7.x y PHP 8.x.
            *   `validateCsrf()`: Validación del token CSRF recibido en la cabecera `X-CSRF-Token` mediante comparación segura con `hash_equals()`. Bloquea con `403 Forbidden` ante tokens inválidos o ausentes.
            *   `generateSecureToken($length)`: Generación de tokens criptográficos con fallback multi-nivel: `random_bytes()` → `openssl_random_pseudo_bytes()` → `md5(uniqid(...))`.
            *   `checkAuth()`, `hasRole()`, `logAction()`, `cleanInput()`, `sendResponse()`, `calculateDistance()` (fórmula de Haversine para validación GPS).
        *   `backup_manager.php`: Módulo de copias de seguridad con **exportación SQL en streaming iterativo** (cursor secuencial `PDO::FETCH_ASSOC` fila a fila para gestionar bases de datos de cualquier tamaño sin agotar la memoria PHP). Gestiona rotación de respaldos (máximo 3 archivos) y restauración atómica.
        *   `webauthn_helper.php`: Implementación completa del protocolo **WebAuthn / FIDO2** para autenticación biométrica sin contraseña. Funciones de generación de challenge criptográfico, verificación de respuesta del autenticador, decodificación CBOR del attestationObject, extracción de clave pública en formato PEM y verificación de firma con clave EC P-256.
    *   `/modules/ai/`:
        *   `AIProviderInterface.php`: Interfaz que define el contrato `analyze(array $data): string` para todos los proveedores de IA.
        *   `providers/OpenAIProvider.php`, `GeminiProvider.php`, `ClaudeProvider.php`, `LocalProvider.php`: Implementaciones de cada proveedor con su estructura de petición HTTP, endpoint y cabeceras específicas.
        *   `services/AIAnalysisService.php`: Servicio orquestador que agrega datos de asistencia de la base de datos, compone el prompt desde `prompts/analysis_prompt.txt` y delega al proveedor configurado.

---

## 🗄️ Base de Datos y Persistencia

*   **Motor de Base de Datos:**
    *   **MySQL / MariaDB 11.8.4:** Almacenamiento relacional. Uso del motor **InnoDB** para soportar integridad referencial y transacciones.

*   **Capa de Acceso a Datos (DAL):**
    *   **PDO (PHP Data Objects):** Abstracción robusta configurada en modo de excepciones de errores (`PDO::ERRMODE_EXCEPTION`), desactivación del emulador de sentencias preparadas (`PDO::ATTR_EMULATE_PREPARES => false`) y mapeo por defecto a arrays asociativos.

*   **Codificación de Caracteres:**
    *   `utf8mb4 / utf8mb4_uca1400_ai_ci`: Soporte completo UTF-8 con tildes, caracteres especiales y emojis.

*   **Esquema de Tablas (Entidades del Sistema):**

    | Tabla | Campos clave |
    |---|---|
    | `users` | `id`, `name`, `dni`, `username`, `password`, `role` (`WORKER`/`MANAGER`/`SUPER_MANAGER`), `center_id`, `area_id`, `mandatory_entry_time`, `status` (`ACTIVE`/`INACTIVE`), `remember_token`, **`avatar`** (ruta a imagen de perfil), `created_at` |
    | `clocks` | `id`, `user_id`, `date`, `real_time`, `registered_time`, `type` (`IN`/`OUT`), `shift_id`, `status`, `is_auto_adjusted`, `is_incident`, `incident_type` (`NONE`/`LATE`/`EARLY_OUT`/`MODIFIED`), `incident_status`, `incident_comment`, `latitude`, `longitude`, `is_out_of_range` |
    | `shifts` | `id`, `name`, `start_time`, `end_time`, **`grace_minutes`** (margen de cortesía en minutos), `created_at` |
    | `centers` | `id`, `name`, `latitude`, `longitude`, `geofence_radius` (metros), `created_at` |
    | `areas` | `id`, `name`, `created_at` |
    | `requests` | `id`, `user_id`, `date`, `start_time`, `end_time`, `type` (`IN`/`OUT`/`BOTH`), `reason`, `admin_comment`, `processed_by`, `processed_at`, `status` (`PENDING`/`APPROVED`/`REJECTED`), `created_at` |
    | `notifications` | `id`, `user_id`, `message`, `type` (`INFO`/`WARNING`/`SUCCESS`/`DANGER`), `is_read`, `action_page`, `created_at` |
    | `logs` | `id`, `user_id`, `action`, `created_at` |
    | `password_requests` | `id`, `worker_name`, `status` (`PENDING`/`RESOLVED`), `created_at` |
    | `user_credentials` | `id` (credentialId), `user_id`, `public_key` (PEM), `sign_count`, `created_at` |
    | `monthly_signatures` | `id`, `user_id`, `year`, `month`, `signature_data` (Base64 PNG), `signed_at` |
    | `absences` | `id`, `user_id`, `start_date`, `end_date`, `type` (`VACATION`/`SICK_LEAVE`/`PERSONAL_DAYS`), `status` (`PENDING`/`APPROVED`/`REJECTED`), `reason`, `processed_by`, `processed_at`, `created_at` |

---

## 🔐 Seguridad e Integridad de Datos

*   **Protección CSRF (Cross-Site Request Forgery):**
    *   Token criptográfico único por sesión generado con `generateSecureToken(32)` y almacenado en `$_SESSION['csrf_token']`.
    *   Inyectado automáticamente en todas las respuestas de autenticación (`login`, `check`, WebAuthn).
    *   Validado en el servidor mediante `validateCsrf()` con `hash_equals()` en cada petición POST/PUT/DELETE de `admin.php`, `worker.php`, `clock.php` y `ai_analysis.php`.
    *   Transmitido por el cliente en la cabecera HTTP `X-CSRF-Token` de forma transparente a través del wrapper `api.js`.
    *   Persistido en `sessionStorage` del navegador para sobrevivir recargas de página (F5).

*   **Autenticación Biométrica WebAuthn / FIDO2:**
    *   Registro y autenticación mediante el API del navegador `navigator.credentials.create()` / `navigator.credentials.get()`.
    *   Challenge criptográfico único por sesión generado en el servidor.
    *   Verificación de firma con clave pública EC P-256 almacenada en la tabla `user_credentials`.
    *   Resistente a phishing (enlazado al origen), ataques de replay (validación de `sign_count`) y robo de contraseñas (sin secreto compartido).

*   **Generación de Tokens Robusta:**
    *   `generateSecureToken()` con fallback multi-nivel: `random_bytes()` → `openssl_random_pseudo_bytes()` → `uniqid()+microtime()`. Garantiza funcionamiento en cualquier configuración de servidor independientemente de la disponibilidad de fuentes de entropía del sistema operativo.

*   **Prevención de Inyecciones SQL:**
    *   Uso exclusivo de sentencias preparadas parametrizadas en todas las consultas PDO. Ninguna entrada de usuario llega sin sanitizar a la base de datos.

*   **Cifrado de Contraseñas:**
    *   Encriptación robusta unidireccional con `password_hash()` algoritmo BCRYPT y verificación segura con `password_verify()`.

*   **Gestión Segura de Sesión:**
    *   `ini_set('session.cookie_httponly', 1)`: Las cookies de sesión no son accesibles por JavaScript.
    *   `ini_set('session.cookie_secure', 1)`: Las cookies sólo se transmiten por HTTPS.
    *   `SameSite=Lax` (PHP ≥ 7.3): Protección adicional contra CSRF de terceros.
    *   `session_status() === PHP_SESSION_NONE` como guardia contra doble inicio de sesión.

*   **Seguridad a Nivel de Servidor (`.htaccess`):**
    *   Las carpetas críticas `/config/` y `/backups/` tienen directivas `Deny from all` impidiendo la descarga directa de credenciales o archivos SQL.

*   **Sanitización de Entradas:**
    *   `cleanInput()` aplica `htmlspecialchars` and `strip_tags` sistemáticamente para mitigar ataques XSS.

*   **Validación de Subida de Archivos (Avatar):**
    *   Verificación doble de tipo MIME con `finfo_file()` y extensión de archivo.
    *   Tipos permitidos: `image/jpeg`, `image/png`, `image/gif`, `image/webp`.
    *   Nombre de archivo generado con timestamp + token criptográfico para evitar colisiones y path traversal.

*   **Control de Accesos y Roles:**
    *   Validación de roles en el servidor (`hasRole`) para impedir accesos no autorizados a las APIs de administración y gestión.

*   **Transacciones Atómicas:**
    *   Bloques críticos encapsulados en transacciones SQL (`beginTransaction()`, `commit()`, `rollBack()`) garantizando integridad en procesos complejos.

---

## 🧠 Lógica de Negocio Destacada

*   **Cortesía Horaria (Grace Minutes):**
    *   Cada turno tiene configurado un campo `grace_minutes`. Durante el fichaje de entrada (`clock_in`), si el trabajador llega tardío pero dentro del margen de cortesía, la hora registrada se **autoajusta** a la hora obligatoria del turno (`registered_time = mandatory_entry_time`), se marca `is_auto_adjusted = 1` y **no se genera incidencia** (`is_incident = 0`). Si el retraso supera el margen, sí se genera incidencia de tipo `LATE`.

*   **Geolocalización y Geofence:**
    *   Al fichar, el cliente envía coordenadas GPS. El servidor calcula la distancia al centro asignado mediante la **fórmula de Haversine** (`calculateDistance()`). Si la distancia supera el `geofence_radius` del centro, se marca `is_out_of_range = 1` y se añade un comentario de incidencia automático.

*   **Backup en Streaming:**
    *   La exportación SQL usa cursor iterativo fila a fila (`PDO::FETCH_ASSOC`) en lugar de `fetchAll()`, permitiendo volcar bases de datos de cualquier tamaño sin agotar el límite de memoria de PHP (`memory_limit`).

*   **Soporte Offline:**
    *   Los fichajes sin conexión se encolan en `localStorage` con la hora real del cliente (`client_time`/`client_date`) y se retransmiten automáticamente al recuperar la conexión, preservando la hora original del trabajador.

---

## 🌐 Servidor y Enrutamiento

*   **Servidor Web Compatible:**
    *   **Apache HTTP Server (con soporte HTTPS/HTTP2):** Configurado a través de archivos `.htaccess`.
*   **Enrutamiento y URLs Limpias (`.htaccess`):**
    *   Uso del módulo de Apache `mod_rewrite` con `RewriteBase /trasiego/`.
    *   Patrón **Front Controller**: cualquier solicitud a recursos no existentes físicamente es desviada automáticamente al punto de entrada centralizado `index.php`.
*   **Entorno de Producción:**
    *   PHP 8.2.29 sobre MariaDB 11.8.4 en hosting compartido.
    *   Compatible con configuraciones de servidor que no exponen `HTTP_AUTHORIZATION` o `X-Forwarded-Proto` directamente (detección robusta de HTTPS mediante `$_SERVER['HTTPS']` y `$_SERVER['HTTP_X_FORWARDED_PROTO']`).
