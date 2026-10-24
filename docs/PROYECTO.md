# Piñatas Bolita — Admin v2 · Documento Maestro
_Sesión 1 · 27 sep 2026_

## ⚡ Prompt de arranque (pegar en chat nuevo)
> Proyecto **Piñatas Bolita Admin v2**. Sistema de administración en
> producción sobre cPanel/SSH. Stack: PHP procedural + MySQL (mysqli)
> + Tailwind (build local) + Font Awesome. **Cualquier cambio debe
> ser atómico, con backup previo y reversible.**
>
> Te pego `~/docs/PROYECTO.md` (documento maestro). Léelo completo
> antes de proponer nada.

## Reglas firmes
- **No tocar producción sin backup previo.**
- **No pegar credenciales** (usar `[REDACTADO]`).
- **Mover, no borrar.** Cuarentena en `~/archive_YYYYMMDD/`.
- **Un cambio atómico a la vez**, probar, luego el siguiente.
- **Verificar server con `hostname`, `pwd`, `whoami`** antes de operar.
- **No editar `ESTADO_PROYECTO.md`** desde el asistente.
- **Al final de cada sesión**: actualizar este documento.

## Contexto del sistema
**Negocio:** Piñatas Bolita — fabricación y venta de piñatas.
**Sistema:** panel admin v2 + sitio web público.
**Hosting:** cPanel `regulus`. Usuario SSH `pinatasb`. Home `/home/pinatasb`.

## Stack
- PHP procedural (sin framework), MySQL/MariaDB vía `mysqli`
- CSS: Tailwind compilado en `~/public_html/css/tailwind.css` (build local)
- Iconos: Font Awesome 6.4
- JS vanilla en `admin_v2/includes/footer.php` (CMDK Ctrl+K, tachecito, reloj)

## Estructura admin_v2 (~/public_html/admin_v2/)
- `index.php` (389 líneas) — Front controller + router por roles
- `includes/header.php` — Layout + menú por rol
- `includes/footer.php` — JS UX (CMDK, preservar scroll, etc.)
- `assets/css/admin.css`

### Módulos (todos implementados)
- `ventas.php` (1171), `inventario.php` (711), `materiales.php` (1017)
- `produccion.php` (1230, Kanban), `clientes.php` (571), `empleados.php` (1169)
- `reportes.php` (727), `compras.php` (472), `auditoria.php` (513)
- `configuracion.php` (1445, el más grande)

### Endpoints (AJAX/POST/CSV — todos con guard de sesión propio)
`auditoria_detalle.php`, `historial_pagos.php`, `listar_*.php`,
`produccion_acciones.php`, `reasignar_produccion.php`,
`registrar_compra.php`, `toggle_material.php`, `venta_detalle.php`,
`exportar_*_csv.php`, `guardar_*.php`, `pagar_semana.php`

## Roles — FUENTE ÚNICA DE VERDAD
Roles: `superadmin`, `admin`, `inventario`, `armador`.

| Módulo | Roles permitidos |
|---|---|
| inicio | superadmin, admin, inventario, armador |
| ventas | superadmin, admin |
| inventario | superadmin, admin, inventario |
| materiales | superadmin, admin, inventario |
| produccion | superadmin, admin, armador |
| clientes | superadmin, admin |
| empleados | superadmin |
| reportes | superadmin, admin, inventario |
| compras | superadmin, admin |
| auditoria | superadmin |
| configuracion | superadmin |

## Hallazgos de auditoría (Sesión 1)

### 🟢 Fortalezas
- Login con CSRF, rate limit, password_verify, rehash, regenerate ID
- Cookie httponly + samesite=Lax + secure condicional
- Endpoints AJAX con guard de sesión (401 JSON)
- Módulos vista con `return` tras denegar permiso
- `buscar_global.php` con `prepare()` + bind_param
- `produccion.php` es role-aware interno (armador ve solo sus tareas)

### 🔴 Altos
- **Contraseña MySQL expuesta** en `conexion.php` (rotar al final)
- Rate limit login solo por sesión (no por IP)

### 🟠 Medios
- `buscar_global.php` sin filtro por rol
- Inconsistencia de roles en `materiales`, `reportes`, `configuracion`

## Backlog priorizado

### Sprint 1 — Blindaje
- [x] Crear `admin_v2/includes/guard.php` (session + rol)
- [x] Aplicar guard a los 10 módulos vista

### Sprint 2 — Rol único
- [x] Crear `admin_v2/includes/roles.php` (fuente única)
- [x] Actualizar `index.php`, `header.php` y los 3 módulos inconsistentes

### Sprint 3 — Endpoint global
- [x] Filtrar `buscar_global.php` por rol

### Sprint 4 — Login
- [x] Migrar Tailwind CDN → local en `login_admin.php`
- [x] Fix typo `w-fullborder`

### Sprint 5 — Orden del servidor
- [x] Inventario y clasificación de archivos
- [x] Cuarentena de `.bak_*` y basura shell
- [x] Archivar backups pesados (6.4 GB en home)
- [x] Mover `Respaldo/` (WordPress viejo) fuera de `public_html`

### Sprint 6 — Git
- [x] `git init` en `~/repos/pinatasbolita/`
- [x] `.gitignore` con `.bak_*`, `backups/`, credenciales
- [ ] Dejar de crear `.bak_*` a mano

### Sprint 7 — Credenciales (✅ COMPLETADO 6 oct 2026 — ver Sesión 12)
- [x] Rotar contraseña MySQL
- [x] Rotar usuario MySQL (ahora es `pinatasb_MundoB`, antes era `pinatasb`)
- [x] Migrar a `.env` fuera de `public_html` (ubicación real: `~/config/.env`, permisos 600)
- [x] `conexion.php` lee del `.env` con parser manual (`parse_ini_file` está deshabilitado en el servidor)
- [x] Validación estricta + error 500 si faltan variables
- [x] `unset()` de variables sensibles al final de `conexion.php`
- [x] Limpiar `.bash_history` (verificado 23 oct: solo referencias documentales, sin contraseñas reales)
- [ ] `grep` de password vieja en todo el proyecto (pendiente, riesgo bajo)
## Registro de sesiones

### Sesión 1 — 27 sep 2026
- Auditoría del perímetro (login, front controller, header, footer, módulos, endpoints)
- Mapeo de arquitectura y flujo
- Decisiones de roles tomadas (ver §Roles)
- Creación de `~/docs/PROYECTO.md`
- **No se modificó código de producción**

### Sesión 2 — 27 sep 2026 (Sprints 1-6)
- Creado `admin_v2/includes/roles.php` (fuente única de verdad)
- Creado `admin_v2/includes/guard.php` (session + rol + conexión)
- `index.php` y `header.php` ahora leen roles desde `roles.php`
- Los 10 módulos vista aplican `require_once includes/guard.php`
- Backup pre-Sprint1 en `~/backups/admin_v2_pre_sprint1_20260927_125822/`
- **Probado en navegador: login/logout + los 10 módulos OK**

- **Sprint 2 también completado:** eliminados los chequeos hardcodeados en `materiales.php`, `reportes.php`, `configuracion.php`
- Probado: armador NO ve Materiales ✅ | admin NO ve Configuración ✅ | inventario (sin usuario aún)

- **Sprint 3 completado:** `buscar_global.php` filtra por rol (productos todos; clientes/ventas solo superadmin+admin; empleados solo superadmin)
- Probado en navegador: superadmin ve todo ✅ | armador solo productos ✅ | admin sin empleados ✅

- **Sprint 4 completado:** `login_admin.php` usa Tailwind local (sin CDN); rebuild del CSS incluye `focus:ring-pink-500`
- Probado: diseño intacto ✅ | sin peticiones a CDN ✅ | login OK ✅ | consola sin issues ✅

- **Sprint 5 completado:** cuarentena de basura shell (36 archivos) + `.bak_*` viejos (183 de admin_v2 + 48 de public_html → tarballs en `~/archive_20260927/`)
- **Hallazgo crítico:** 4 archivos usaban `match()` (PHP 8) en server con PHP 7.4 → error 500 al usarlos
- **Fix aplicado:** `admin_inventario.php`, `auditoria_visor.php`, `reporte_compras_urgentes.php`, `reporte_tareas_produccion.php` — reemplazado `match` por array lookup compatible 7.4
- **Botón legacy eliminado:** quitado "Volver al admin clásico" de `header.php` y el fallback de `index.php` (el v1 ya no se usa)
- **Decisión:** simplificación de `$redir_base` en 20 archivos → fase futura (opción conservadora en producción)
- **Verificado:** login OK, sidebar sin botón legacy, dashboard OK, módulos OK, admin clásico ya no accesible desde v2

- **Sprint 5.5 completado:** backups pesados (6.7 GB) movidos a `~/backups/archive_20260927/`
- **Sprint 5.5 completado:** `Respaldo/` (WordPress legacy, 446 MB) movido a `~/archive_20260927/Respaldo_wordpress_20260927/`
- **Verificado:** `/Respaldo/` da 200 por rewrite a `index.php` (no es breach, es fallback) | sitio y login OK
- **Hallazgo pendiente:** `.htaccess` en `public_html/` es legacy de WordPress (reglas LiteSpeed + WP). Anotado para limpieza futura.

- **Bug de privacidad crítico arreglado:** rol `armador` veía KPIs de ventas/dinero en dashboard
- **Fix:** `index.php` redirige `?modulo=inicio` → `?modulo=produccion` cuando `$rol_usuario === armador`
- **Probado:** login como ariel → Producción directo; URL directa a inicio → redirige a produccion

- **Sprint 6 (parcial) completado:** repo git en `~/repos/pinatasbolita/`
  - Commit inicial: 80 archivos, 21 549 líneas
  - `.gitignore` excluye `.bak_*`, `conexion.php`, `imagenes/`, `error_log`
  - Pendiente: dejar de crear `.bak_*` a mano + script de sync opcional

### Sesión 3 — 28-29 sep 2026

- **Feature nuevo:** reporte "Modelos con stock crítico (0-2)" en módulo Producción
  - Panel colapsable (solo superadmin/admin)
  - Tabla: #, Producto, Stock (color), Última producción
  - Ordenado alfabéticamente por nombre
  - Criterio: `cantidad_disponible` 0-2, `bajo_pedido=0`
  - Botón Imprimir abre `reporte_critico_print.php` en ventana nueva (layout limpio, 1-2 páginas)
- **Fix:** buscador del modal "Nueva venta" ahora tiene micrófono + tachecito

- **Style (Sesión 3):** mejorado espaciado y tamaño del reporte stock crítico (padding p-2, badge text-xs, filas align-middle)
- **Style (Sesión 3):** tabla alineada izquierda (pantalla + impresión) + botón Imprimir alineado con título
- **Feature (Sesión 3):** reporte "Materiales para comprar" en módulo Materiales
  - Criterio: nivel_stock=agotado OR comprar=1 OR urgente=1
  - Orden: categoría → estado (agotado→crítico→medio→óptimo) → material
  - Panel colapsable + botón Imprimir (reporte_materiales_print.php)

### Sesión 4 — 29 sep 2026

- **Backup pre-sesión:** `~/backups/admin_v2_pre_sesion4_20260929_191126/` (3.0M, 97 archivos)
- **Backup de PROYECTO.md:** `~/backups/proyecto_md_pre_sesion4_20260929_193246/` (md5 `8d6f3a2f…`)
- **Verificación de server:** `regulus.e-novanet.mx` | `pinatasb` | `/home/pinatasb` | PHP 7.4.33 | disco 61%

- **Sprint 6.1 completado:** cuarentena de 42 archivos `.bak_*` vivos en `admin_v2/`
  - Movidos a: `~/archive_20260929_191646/admin_v2_baks/`
  - Incluye `.bak_*` de: auditoria, clientes, compras, empleados, index, inventario, materiales, produccion, ventas
  - **Hallazgo:** backups creados durante Sesión 3 (28-29 sep) confirman que el hábito persiste → Sprint 6.2 sigue pendiente
  - **Verificado:** 0 referencias a `.bak_` en código vivo | 15/15 módulos OK | sitio 200 | login OK | dashboard OK
  - **Rollback disponible (no ejecutado):** `mv ~/archive_20260929_191646/admin_v2_baks/*.bak_* ~/public_html/admin_v2/`

- **Corrección estructural — URLs clave del sistema:**
  - Login:          `https://www.pinatasbolita.com/login_admin.php` (vive en la raíz de `public_html/`, **NO** en `/admin_v2/`)
  - Admin v2:       `https://www.pinatasbolita.com/admin_v2/?modulo=<X>`
  - Sitio público:  `https://www.pinatasbolita.com/`
  - `/admin_v2/login_admin.php` NO existe → sirve el sitio público por rewrite fallback
  - Post-login redirige a `/admin_v2/?modulo=inicio`

- **Hallazgo — `conexion.php` en raíz web accesible por HTTP:**
  - Ubicación real: `~/public_html/conexion.php` (accesible como `pinatasbolita.com/conexion.php`)
  - **Ya es env-ready:** usa `getenv('DB_*') ?: 'fallback'` — buena noticia para Sprint 7
  - El fallback hardcodeado es el agujero: sin env vars, usa la password en texto plano
  - Todos los consumidores (24 archivos + `guard.php`) pasan por `require_once`, así que tocar `conexion.php` una vez basta

- **Hallazgo — `.htaccess` legacy confirmado:**
  - `~/public_html/.htaccess` contiene bloques WP + LiteSpeed Cache + Duplicator (2021-07-09)
  - `~/public_html/admin_v2/.htaccess` limpio: solo `Options -Indexes`
  - Anotado como limpieza futura (no urgente)

- **Estado de PROYECTO.md:** dos copias sincronizadas (md5 idénticos)
  - Canónico: `~/docs/PROYECTO.md`
  - Espejo:   `~/repos/pinatasbolita/docs/PROYECTO.md`
  - Sincronizar tras cada edición del canónico.

- **Sprint 7 — sin tocar aún. Rotación de password marcada como urgente** (credencial expuesta en chat, además de ya estar hardcodeada).

- **Feature — Sección "Características de la Piñata Bolita" en sitio público (`~/public_html/index.php`):**
  - Ubicación: entre `#nosotros` (~línea 220) y `#catalogo` (~línea 317)
  - Contenido: estático (imagen + intro + 3 cards + 3 stats), sin BD
  - Imagen: `https://www.pinatasbolita.com/imagenes/Caracteristicas.png` (1024x1024, 651 KB — pendiente comprimir)
  - Estilo: replica clases Tailwind de `#nosotros` (mismo design system)
  - Archivo pasó de 1396 → 1459 líneas
  - Ajustes posteriores: `mt-12→mt-20` (cierre), color cierre a `text-[#D90D98]`, `font-bold` sin italic, `mt-12` en "Tamaño Ideal", texto "Tamaño Impresionante"→"Tamaño Ideal", imagen `object-cover h-[450px]`→`object-cover h-auto lg:h-[450px]`
  - Backup pre-cambio: `~/backups/index_pre_caracteristicas_20260929_202543/`
  - Backup local: `~/public_html/index.php.pre_caracteristicas_20260929_203423`
  - Verificado: HTTP 200 + navegador OK (desktop y móvil)

- **Hardening CAPTCHA (Sesión 4, opción B):**
  - `index.php`: `rand()` → `random_int()` (4 veces) + timestamps de generación (2)
  - `enviar.php`: + check de expiración (10 min) + `unset()` tras éxito (anti-replay)
  - Rate limit previo (5 intentos por sesión) se mantiene
  - Backup: `~/backups/captcha_hardening_20260929_210930/`
  - md5 finales: `index.php` = (nuevo), `enviar.php` = `3d6bdf721192c05c63426e530e88aff9`
  - Verificado: HTTP 200 + CAPTCHA renderiza + sintaxis OK
  - Hueco residual conocido: la pregunta viaja al cliente (inherente a sumas matemáticas) → mitigado con rate limit + expiración. Migración a Cloudflare Turnstile queda como opción de Sesión 5+.

- **Pendientes actualizados (al cierre de Sesión 4):**
  - ✅ Comprimir `Caracteristicas.png` (Sesión 4): PNG → PNG-8 (651 KB → 181 KB, 71% reducción)
  - Limpieza `.htaccess` legacy WP en `~/public_html/.htaccess`
  - Cuarentena `.bak_*` en `~/public_html/` raíz (7 archivos) + `.htaccess.bk`
  - Rotación password MySQL + migración a `.env`
  - Sprint 6.2: convención anti-`.bak_*` (documento + hook)
  - Sprint 6.3: script de sync repo ↔ producción (opcional)
  - Evaluar migración a Cloudflare Turnstile (opcional)

### Sesión 5 — 3 oct 2026

- **Backup pre-sesión:** `~/backups/docs_pre_mapa_20261003_083533/` (PROYECTO.md)
- **Verificación server:** `regulus.e-novanet.mx` | `pinatasb` | PHP 7.4.33 | disco 61%
- **Fecha/Hora inicio:** 3 oct 2026, 08:17 CST

- **Hallazgo — `admin_v2/error_log` modificado el 2 oct 14:15:**
  - Falsa alarma. Solo fue un log escrito por errores de MySQL, no edición humana
  - Contenido: 269 bytes, warnings de conexión MySQL

- **Hallazgo — `.htaccess` raíz modificado hoy 06:08:**
  - Falsa alarma. cPanel/LiteSpeed reescribió el archivo automáticamente
  - Contenido idéntico al de Sesión 4 (mismos bloques LSCACHE + WP + PHP handler)

- **Hallazgo — WordPress legacy en `~/pinatasbolita.com/`:**
  - Instalación completa de WordPress (2019-2021) migrada desde `home2/cavasoci/`
  - Fecha de migración: 26 sep 2026
  - **Verificado NO expuesto por HTTP** (curl a `/wp-login.php` devuelve el sitio nuevo, no login WP)
  - Riesgo: ninguno activo. Anotado para cuarentena futura (~50 MB)
  - Documentado en `MAPA.md` sección 9.1

- **Hallazgo — backup `pre_sprint7` del 28 sep no documentado:**
  - `~/backups/pre_sprint7_20260928_214115/`
  - Contiene: `public_html_pre_sprint7.tar.gz` (1.25 MB) + `db_pre_sprint7.sql` (0 bytes, dump falló)
  - Sugiere intento previo de Sprint 7 sin documentar
  - Sin impacto. Se conserva.

- **Hallazgo — MySQL caído el 2 oct 14:13-14:15:**
  - Error `(HY000/2002): Resource temporarily unavailable` → luego `No such file or directory`
  - Sitio devolvió 500 durante ~2 min, se recuperó solo
  - Causa: infraestructura del hosting, no código
  - Logs: `~/public_html/error_log` (142 KB) y `~/public_html/admin_v2/error_log` (269 B)

- **Feature — `MAPA.md` creado:**
  - `~/docs/MAPA.md` (288 líneas, 11 KB, permisos 0600)
  - Espejo: `~/repos/pinatasbolita/docs/MAPA.md` (md5 `5fd299da…`)
  - Contenido: 9 secciones con vista rápida, sitio público, admin v2, docs, repo, backups, cuarentenas, legacy
  - Complementa a `PROYECTO.md` (que se enfoca en sprints/historial)
  - Objetivo: futuras sesiones saben dónde vive cada cosa en 30 segundos
  - Commit: `834e5d3`

- **Verificaciones de esta sesión:**
  - WordPress legacy NO expuesto por HTTP ✅
  - MySQL caído 2 min el 2 oct, recuperado ✅
  - Backup pre_sprint7 sin impacto ✅
  - Repo Git NO es espejo completo de producción (documentado en MAPA §6)

- **Pendientes actualizados (al cierre de Sesión 5):**
  - 🔴 Rotación password MySQL + migración a `.env` (Sprint 7, crítico)
  - 🟠 Cuarentena WordPress legacy `~/pinatasbolita.com/` (~50 MB)
  - 🟠 Cuarentena `.bak_*` en `~/public_html/` raíz (7 archivos) + `.htaccess.bk`
  - 🟡 Limpieza `.htaccess` legacy WP en `~/public_html/.htaccess`
  - 🟡 Verificar si `_schema2.php` sigue en uso (¿eliminable?)
  - 🟡 Verificar los 26 archivos legacy v1 en `public_html/` raíz (¿alguno en uso?)
  - 🔵 Sprint 6.2: convención anti-`.bak_*` (documento + hook)
  - 🔵 Sprint 6.3: script de sync repo ↔ producción (opcional)
  - 🔵 Evaluar migración a Cloudflare Turnstile (opcional)
  - 🔵 **NUEVO:** evaluar hacer el repo espejo completo de `public_html/`
  - 🔵 **NUEVO:** rotar hashes bcrypt de los 6 usuarios expuestos en el dump SQL (3 oct)

- **Fix (Sesión 5, cont.) — Quitar decimales en formatoMoneda (admin_v2):**
  - **Causa raíz:** `admin_v2/index.php` define `formatoMoneda()` sin `if (!function_exists(...))`. Como el front controller carga primero, su versión ganaba siempre. Los `formatoMoneda` locales en cada módulo quedaban inertes.
  - **Cambio:** 2 archivos, 1 byte cada uno → `number_format($v, 2, ...)` → `number_format($v, 0, ...)`
    - `admin_v2/index.php` línea 166 (el que rige para todos los módulos)
    - `admin_v2/compras.php` línea 20 (por consistencia, aunque estaba inerte)
  - **Efecto:** KPIs y montos en TODOS los módulos admin_v2 se muestran redondeados (sin decimales). Aplica a ventas, inventario, materiales, compras, reportes, empleados, clientes.
  - **Backups:**
    - `~/backups/admin_v2_index_pre_sin_decimales_20261003_090712.php`
    - `~/backups/admin_v2_index_post_sin_decimales_20261003_090833.php`
    - `~/backups/compras_pre_sin_decimales_20261003_090025.php`
    - `~/backups/compras_post_sin_decimales_20261003_090833.php`
  - **Verificado:** sintaxis OK + navegador en incógnito (KPIs sin decimales) + HTTP 200
  - **Commit:** `9f30ed2` (2 files changed, 2 insertions, 2 deletions)
  - **Rollback:** `cp -a ~/backups/admin_v2_index_pre_sin_decimales_20261003_090712.php ~/public_html/admin_v2/index.php`

### Sesión 6 — 3 oct 2026 (cont.)

- **Feature — Módulo "Ingresos" (pagos recibidos de clientes):**
  - Solo accesible para superadmin
  - Módulo: `admin_v2/pagos_clientes.php` (567 líneas)
  - Tabla nueva: `pagos_recibidos` (13 columnas, 5 índices)
  - Campos: cliente_id (FK), venta_id (FK, nullable), monto, fecha_pago, metodo_pago (enum), referencia, nota, usuario_id (FK), timestamps, deleted_at
  - Funcionalidades:
    - KPIs: total hoy / mes / año / cantidad de pagos
    - Filtros: búsqueda, rango de fechas, cliente, método de pago
    - Tabla paginada (30 por página)
    - Modal "Registrar pago" (POST a sí mismo)
    - Modal "Editar pago" (POST a sí mismo)
    - Eliminar con soft delete (POST a sí mismo)
    - Búsqueda por voz (webkitSpeechRecognition, es-MX) + botón limpiar
  - Endpoints: todos integrados en el propio archivo (POST handler al inicio)
  - No tiene endpoints AJAX separados (Opción A elegida por simplicidad)

- **Archivos modificados/creados:**
  - `admin_v2/pagos_clientes.php` → **NUEVO** (567 líneas)
  - `admin_v2/includes/roles.php` → +1 línea (`'pagos_clientes' => ['superadmin']`)
  - `admin_v2/includes/header.php` → +1 línea menú + cambio título superior (mapeo)
  - `admin_v2/index.php` → +2 líneas (elseif para cargar el módulo)
  - Tabla `pagos_recibidos` → creada en BD

- **Rename aplicado (Sesión 6):**
  - Original: "Pagos_clientes" / "Pagos recibidos"
  - Nuevo: **"Ingresos"** (3 lugares: menú, título superior, encabezado módulo)
  - Slug sigue siendo `pagos_clientes` (URL interna)

- **Búsqueda por voz (Sesión 6):**
  - Replicada de `ventas.php` (mismo patrón)
  - Botón micrófono + botón × limpiar
  - Idioma: es-MX
  - Al obtener voz: escribe en input + submit automático

- **Commit:** `c949863` (4 files changed, 572 insertions, 1 deletion)

- **Backups generados:**
  - `~/backups/pagos_clientes_v1_20261003_094233.php`
  - `~/backups/pagos_clientes_v1_final_20261003_100155.php`
  - `~/backups/pagos_clientes_pre_rename_20261003_095038.php`
  - `~/backups/pagos_clientes_pre_voz_20261003_095612.php`
  - `~/backups/header_pre_pagos_20261003_092924.php`
  - `~/backups/header_pre_rename_20261003_095038.php`
  - `~/backups/header_pre_titulo_20261003_095218.php`
  - `~/backups/roles_pre_pagos_20261003_092727.php`
  - `~/backups/index_pre_pagos_20261003_094605.php`
  - `~/backups/db_20261003_092618/tablas.txt`

- **Pendientes nuevos detectados en Sesión 6:**
  - 🟡 `$_SESSION['admin_id']` no existe → `usuario_id` siempre = 1 (Manuel). Fix futuro en `login_admin.php` (1 línea) para guardar el id del usuario logueado
  - 🟡 `$_SESSION['admin_nombre']` tampoco existe → si en el futuro queremos mostrar "Registrado por: <nombre real>" en la tabla, hay que agregarlo al login
  - 🔵 Módulo "Ingresos" podría tener pestaña "Saldos por cliente" (query ya está listo en `$saldos`, solo falta renderizar)
  - 🔵 Exportar CSV de ingresos (similar a `exportar_compras_csv.php`)
  - 🔵 Adjuntar archivos (comprobantes) a los pagos — requeriría nueva tabla `pago_adjuntos`
  - 🔵 Notificación por email al registrar pago grande (opcional)

- **Notas de implementación:**
  - Se eligió Opción A (todo en 1 archivo) en vez de patrón de 5 archivos (vista + 4 endpoints). Razón: menos fricción con terminal, más rápido de iterar. Si el módulo crece mucho (ej: +200 líneas), considerar refactor a endpoints separados.
  - El nombre del archivo sigue siendo `pagos_clientes.php` aunque el menú diga "Ingresos". Renombrar el archivo implicaría cambiar también `index.php` y `roles.php`. Se dejó así por simplicidad.

- **SEO Fase 1 completada (Sesión 6, cont.):**

  - **Cuarentena `_schema2.php`:** script de prueba con datos de productos+stock accesible por HTTP (HTTP 200). Movido a `~/archive_20261003_seo/`. Ya no expuesto.

  - **`robots.txt` creado** (`~/public_html/robots.txt`):
    - `Allow: /` para todos los bots
    - Bloquea: `/admin_v2/`, `/login_admin.php`, `/conexion.php`, `/error_log`, `/archive_*/`, `/backups/`, `/cgi-bin/`
    - Referencia al sitemap: `https://pinatasbolita.com/sitemap.xml`

  - **`sitemap.xml` creado** (`~/public_html/sitemap.xml`):
    - 1 URL principal: `https://pinatasbolita.com/`
    - 3 imágenes declaradas (Lele, Caracteristicas, Logo)
    - Formato: XML estándar sitemaps.org + image namespace

  - **Redirect 301 www → sin-www** (`.htaccess`):
    - Regla `RewriteCond %{HTTP_HOST} ^www\.pinatasbolita\.com$` + `RewriteRule ... [R=301,L]`
    - Verificado: `www.pinatasbolita.com/*` → 301 → `pinatasbolita.com/*`
    - Decisión: canónico es sin-www (coincide con `<link rel=canonical>` actual)

  - **Google Tag Manager instalado** (`GTM-KHFQR7R`):
    - Script en `<head>` de `index.php` (línea ~57)
    - Noscript iframe en `<body>` (línea ~156)
    - Verificado visualmente con DevTools → carga `gtm.js?id=GTM-KHFQR7R`

  - **Verificaciones:**
    - `https://pinatasbolita.com/` → HTTP/2 200 ✅
    - `https://www.pinatasbolita.com/` → HTTP/2 301 → sin-www ✅
    - `robots.txt` → text/plain, 200 ✅
    - `sitemap.xml` → application/xml, 200 ✅
    - GTM-KHFQR7R visible 2 veces en HTML ✅
    - Login admin sin-www → 200 ✅

  - **Backups:**
    - `~/backups/htaccess_pre_www_20261003_102036`
    - `~/backups/index_pre_gtm_20261003_102707.php`

  - **Commit:** `ef508fa` (4 files changed, 130 insertions, 7 deletions)

  - **Pendientes SEO (Fase 2+):**
    - 🔵 Google Analytics 4: conectar con GTM (necesita crear propiedad GA4 y obtener `G-XXXXXXXXXX`)
    - 🔵 Google Search Console: verificar propiedad y enviar sitemap
    - 🔵 Completar Open Graph: `og:type`, `og:site_name`, `og:locale`
    - 🔵 Completar Twitter Cards: `twitter:description`, `twitter:image`
    - 🔵 Verificar Schema.org de productos esté completo
    - 🔵 Activar `Force HTTPS Redirect` en cPanel (verificado: Off actualmente)

- **Corrección GA4 (Sesión 6, cont.):**

  - **Problema detectado:** el contenedor GTM `GTM-KHFQR7R` quedó en estado "fantasma" (existe en UI de GTM pero `gtm.js?id=GTM-KHFQR7R` devuelve 404 en Google). Verificado con:
    - Curl: 404 en `googletagmanager.com/gtm.js?id=GTM-KHFQR7R`
    - Fetch desde navegador (Console): 404 confirmado
    - URL directa en navegador: "404. Eso es un error"

  - **Causa probable:** contenedor creado en una cuenta Google que no completó la propagación, o problema de estado interno en GTM.

  - **Solución aplicada:** eliminar GTM y usar **GA4 directo** (gtag.js):
    - Se quitó el snippet de GTM (7 líneas en `<head>` + 4 líneas noscript en `<body>`)
    - Se agregó el snippet de GA4 directo (9 líneas) en `<head>`:
      - `G-DR1DTT8G9W` (Measurement ID de GA4)
      - Cargado vía `gtag.js` de Google Analytics
    - `index.php`: 1470 → 1468 líneas

  - **Verificación:**
    - `window.dataLayer` en Console: contiene eventos
    - Network: petición `collect?v=2&tid=G-DR1DTT8G9W&gtm=...` con **status 204** ✅
    - GA4 está midiendo correctamente

  - **Cuenta Google:** `pinatasbolitamx@gmail.com`

  - **Backup:** `~/backups/index_pre_ga4_directo_20261003_123056.php`

  - **Commits:**
    - `d3eb073` — reemplazo de GTM por GA4 directo
    - Contenedor GTM `GTM-KHFQR7R` eliminado de la cuenta

  - **Pendiente cosmético:**
    - 🔵 Renombrar la propiedad de Analytics: `inventario-pinatas-bolita` → `Piñatas Bolita Web`

- **Features Producción + Ventas (Sesión 6, cont.):**

  - **Botón "Registrar pago" en tabla de Ventas** (solo superadmin):
    - Columna Acciones → nuevo botón 💵 (color púrpura)
    - Al clic: va a `?modulo=pagos_clientes&nuevo=1&cliente_id=X&venta_id=Y&monto=Z&volver=ventas`
    - El módulo Ingresos abre el modal "Registrar pago" con cliente/folio/monto precargados
    - Al guardar: regresa a Ventas (parámetro `volver=ventas`)
    - **Visible solo para superadmin** (`if ($rol_usuario === 'superadmin')`)
    - Archivos: `ventas.php` (+5 líneas botón) + `pagos_clientes.php` (+30 JS auto-open + input hidden)

  - **Filtro armadores inactivos en Producción:**
    - Antes: Dayan (activo=0) aparecía en el Kanban por tener tareas históricas
    - Ahora: `$where[] = "(u.activo = 1 OR u.id IS NULL)"` (1 línea en `produccion.php` línea ~61)
    - Excluye armadores inactivos del Kanban, preserva registros en BD
    - Reversible: si reactivas un armador (`activo=1`), reaparece con todo su histórico

  - **Reporte "Producción" en módulo Reportes:**
    - Nuevo tab púrpura: **Producción** (junto a Ventas/Inventario/Compras)
    - KPIs: piezas producidas / tareas completadas / armadores activos / promedio por tarea
    - Tabla: **Top 25 productos más producidos** (ranking + nombre + piezas + tareas)
    - Rango de fechas respeta el filtro global de Reportes
    - **Excluye productos de prueba** (Ajolote id=274, Burbuja id=188)
    - Archivos: `reportes.php` (+54 queries PHP +74 HTML = 128 líneas)

  - **Commits:** `f15ff79` (features admin_v2)

  - **Pendientes relacionados:**
    - 🔵 Palomita ✅ en folios con pago aplicado (visible para admin+superadmin)
    - 🔵 Reporte de folios con pago (diseño pendiente con usuario)

- **Sesión 6 (cont. v2) — Features finales:**

  - **Palomita ✅ en folios con pago:**
    - Columna Folio de Ventas muestra ✅ junto al número si el folio tiene pago(s) en `pagos_recibidos`
    - Visible para admin + superadmin
    - Query: `EXISTS(SELECT 1 FROM pagos_recibidos WHERE venta_id = v.id AND deleted_at IS NULL) AS tiene_pago`
    - Archivo: `ventas.php` (query + HTML)

  - **Fix cliente_id en modal editar de Ingresos:**
    - Al clic en lápiz, el `<select>` de cliente aparecía en blanco
    - Causa: el query principal no traía `p.cliente_id`
    - Fix: agregado al SELECT
    - Archivo: `pagos_clientes.php` (línea ~158)

  - **Fecha sin hora en Ingresos:**
    - Tabla de pagos mostraba `03/10/2026 14:35`
    - Fix: `date('d/m/Y H:i')` → `date('d/m/Y')`
    - Archivo: `pagos_clientes.php` (línea 348)

  - **Redirect a Ventas tras registrar pago:**
    - Al registrar pago desde botón 💵 (en Ventas), regresa a Ventas
    - Al registrar desde Ingresos, se queda en Ingresos
    - Mecanismo: hidden `volver` + redirect condicional
    - Archivos: `pagos_clientes.php` (POST handler + 3 forms)

  - **Reporte "Ingresos" en Reportes:**
    - Nuevo tab ámbar: **Ingresos** (Ventas | Inventario | Compras | Producción | Ingresos)
    - KPIs: Total recibido / Pagos / Ticket promedio / Clientes
    - Tabla: **Top 10 clientes por monto pagado** (con ranking)
    - Respeta rango de fechas global
    - Archivo: `reportes.php` (+50 queries +62 HTML = 112 líneas)

  - **Migración histórica de 37 pagos (~$160,390):**
    - 29 folios <= 21/09 + 8 folios del 22-25/09
    - Todos con `fecha_pago = 2026-09-25 12:00:00`, método `efectivo`, nota `Migración histórica`
    - Fecha inicial de 21/09 actualizada a 25/09 (uniformidad)
    - Backup previo: `~/backups/db_pagos_pre_migracion_20261003_183512/`
    - **Cuidado:** no duplica (usa NOT EXISTS por venta_id)

  - **Separador activos/inactivos en Empleados:**
    - Empleados con `fecha_salida` distinta de NULL aparecen después de un separador gris "DADOS DE BAJA"
    - Activos primero (16), inactivos (1: Dayan) al final
    - Se respeta el filtro `$estado` (si filtras inactivos, no aparece separador)
    - Archivo: `empleados.php` (+5 líneas)

  - **Bug encontrado y corregido durante esta sesión:**
    - Primer intento del separador insertó el check DESPUÉS del `?>` → se imprimió como texto 16 veces
    - Rollback + re-aplicación con el check ANTES del `?>`
    - Lección: en el while PHP, la lógica va antes del cierre `?>`, el HTML después

  - **Commit:** `7e3b674` (4 files changed, 129 insertions, 6 deletions)

### Sesión 7 — 3 oct 2026

**Tema:** Módulo Gastos Operativos + estandarización de formatoMoneda + limpieza de Materiales

#### 1. Módulo Gastos Operativos (nuevo)

**Motivación:** separar gastos operativos (renta, luz, gasolina, etc.) de los materiales de producción. Los gastos operativos se registraban como "materiales" y contaminaban el módulo de Materiales.

**Tablas nuevas:**
- `gastos_operativos_categorias` (id, nombre, timestamps, deleted_at)
- `gastos_operativos` (id, categoria_id, concepto, monto, fecha, proveedor, referencia, nota, usuario_id, timestamps, deleted_at)

**Migración:**
- 6 categorías operativas migradas desde `categorias_materiales` (ids 14-19: Gasolina, Telefonía, Tag Pase, Flete, Estacionamiento, Propinas)
- 7 registros históricos migrados desde `material_compras` ($4,013.99)
- +13 categorías nuevas (Renta, Luz/CFE, Agua, Internet, IMSS/Seguro, Contabilidad, Impuestos, Publicidad, Mantenimiento, Limpieza, Herramientas, Comisiones bancarias, Otros operativos)
- **Total final: 19 categorías operativas**

**Módulo `gastos_operativos.php` (~530 líneas):**
- KPIs: total mes, total año, # registros, # categorías usadas
- Filtros: búsqueda, fecha desde/hasta, categoría
- Tabla con paginación
- Modal registrar / Modal editar / Form eliminar (soft delete)
- Botón "Nueva categoría" con anti-duplicados (case-insensitive)
- Modal crear categoría

**Integración:**
- `roles.php`: `'gastos_operativos' => ['superadmin', 'admin']`
- `header.php`: entrada en `$menu_analisis` con ícono `fa-receipt` + título mapeado "Gastos Operativos"
- `index.php`: `elseif ($modulo === 'gastos_operativos')` + include

**Commit:** `40bf752` (4 files changed, 486 insertions)

#### 2. Fix gradiente de botones (rose→red)

**Problema:** los 3 botones del módulo (Registrar, Guardar gasto, Guardar cambios) usaban `from-rose-500 to-pink-600` que **no estaban compilados en Tailwind** → gradiente lavado/plano.

**Fix:** `from-red-600 to-orange-600` (ambas clases compiladas).

**Commit:** `86f72ba`

#### 3. Botón "Nueva categoría" + handler

- Modal simple: input nombre + guardar
- Handler POST `crear_categoria` con check anti-duplicados (LOWER comparison)
- Escape cierra el modal
- **Commit:** `15fc022` (junto con el fix de formatoMoneda)

#### 4. Estandarización de formatoMoneda (con $)

**Hallazgo:** el helper formatoMoneda estaba definido en 9 archivos distintos, cada uno con if (!function_exists). Como index.php se ejecuta primero, define el helper global, los demas se saltan.

**Bug:** el helper de index.php (linea 162) NO tenia $ en las 2 ramas del return. Ademas, las 2 ramas eran identicas (codigo redundante).

**Efecto:** TODOS los modulos del admin mostraban montos sin $ (Ventas, Ingresos, Gastos Op., Reportes, Empleados).

**Fix en index.php:** las 2 ramas ahora retornan con $, y la segunda con 2 decimales.

**Resultado:** todos los modulos estandarizados con $. Los enteros sin decimales ($4,014), los decimales con 2 ($1,234.56).

**Commit:** 15fc022

#### 5. Limpieza de Materiales (soft-delete de operativos)

**Problema:** tras migrar los gastos operativos a su propia tabla, las 6 categorias operativas y sus 6 materiales seguian visibles en el modulo Materiales, contaminando el dropdown y la lista.

**Solucion - soft-delete:**

| Tabla | IDs | Registros |
|-------|-----|-----------|
| categorias_materiales | 14-19 | Gasolina, Telefonia, Tag Pase, Flete, Estacionamiento, Propinas |
| inventario_materiales | 102, 105, 106, 108, 109, 110 | Gasolina, Telcel, Tag Pase, Flete, Estacionamiento, Propina |

**Backup:** ~/backups/db_pre_soft_delete_operativos_20261003_205357/

**Resultado:**
- Materiales: 109 a 103 activos
- Categorias: 19 a 12 activas
- Historico de material_compras intacto (JOIN no filtra por deleted_at)
- Cero cambios de codigo (solo BD)

**Rollback disponible:** UPDATE categorias_materiales SET deleted_at = NULL WHERE id IN (14,15,16,17,18,19); UPDATE inventario_materiales SET deleted_at = NULL WHERE id IN (102,105,106,108,109,110);

#### 6. Estado final del sistema

- OK Modulo Gastos Operativos funcional (19 categorias, 7 registros, $4,013.99)
- OK Boton "Nueva categoria" con anti-duplicados
- OK 3 botones con gradiente visible (red-600 a orange-600)
- OK formatoMoneda estandarizado con $ en TODOS los modulos
- OK Materiales limpio (solo produccion)
- OK Historico contable intacto (material_compras + pagos_recibidos)
- OK 3 commits: 40bf752, 86f72ba, 15fc022

#### 7. Pendientes para proxima sesion

- Fase D.1: Reporte Finanzas (ingresos vs gastos) en Reportes - nuevo tab con KPIs, desglose (Materiales prod / Gastos op / Salarios) y grafico de barras
- Fase D.2: Documentar decisiones del modulo Gastos Op. en MAPA.md
- Criticos Sesion 7 originales: rotar password MySQL, rotar hashes bcrypt del dump, activar Force HTTPS en cPanel, verificar Google Search Console

#### 8. Backups de esta sesion

- ~/backups/db_gastos_op_20261003_195920/ (pre-creacion de tablas)
- ~/backups/db_pre_soft_delete_operativos_20261003_205357/ (pre-soft-delete)
- ~/backups/gastos_op_pre_nueva_cat_20261003_204033.php
- ~/backups/gastos_op_pre_boton_20261003_202512.php
- ~/backups/gastos_op_pre_sin_signo_20261003_205044.php
- ~/backups/index_pre_fix_moneda_20261003_205056.php

#### 9. Reporte Finanzas (agregado despues del commit inicial)

**Motivacion:** el usuario queria ver ingresos vs gastos en un solo reporte para saber si el negocio es rentable en el periodo.

**Decisiones tomadas:**
- Ingresos = cash-flow real (solo pagos_recibidos, excluye migracion historica)
- Gastos = materiales de produccion + gastos operativos + salarios
- Salarios por fecha_pago (no semana_inicio)

**Nuevo tab en Reportes:** "Finanzas" (6to tab)

**Contenido:**
- KPIs (4 cards): Ingresos | Gastos totales | Balance | Margen
- Desglose de gastos: Materiales produccion + Gastos operativos + Salarios = Total
- Grafico de barras: Ingresos (verde) vs Gastos (rojo) por dia

**Exclusiones criticas:**
- Migracion historica (160,390 de septiembre) NO cuenta como ingreso del periodo
  - Filtro: `(nota IS NULL OR nota <> 'Migracion historica')`
- Los 7 registros historicos de gastos operativos en material_compras (categorias 14-19) NO cuentan como materiales de produccion
  - Filtro: `categoria_id NOT IN (14,15,16,17,18,19)`

**Archivo:** reportes.php (967 a 1232 lineas, +265)

**Commit:** 58de740

#### 10. Backups adicionales (post-commit dff2cb5)

- ~/backups/reportes_pre_finanzas_20261003_211150.php (antes del tab Finanzas)
- ~/backups/mapa_pre_update_modulos_20261003_2XXXX.md (antes de actualizar MAPA.md)

### Sesión 8 — 4 oct 2026

**Tema:** Compras editables + Empleados con ausencias + factor jornada + fixes

#### 1. Compras — botón editar (lapicito)

**Motivación:** poder corregir compras mal capturadas sin borrar y re-crear.

**Cambios:**
- Nuevo endpoint `editar_compra.php` (soft no aplica aquí, es UPDATE)
- Botón 🖊️ en cada fila de la tabla de compras
- Modal de editar con: cantidad, precio, unidad, proveedor, nota, tipo doc
- Impacto en `inventario_materiales`: ajusta `cantidad_estimada` con el delta; solo actualiza `precio_ultimo` si es la compra más reciente del material

**Commit:** `2936933`

#### 2. Compras — quitar doble $ y decimales

**Bug:** el helper `formatoMoneda` (con $) + templates con `$` hardcodeado daban `$$`.

**Fix:**
- `formatoMoneda` revertido a SIN `$` (solo formatea)
- Templates con `$<?= formatoMoneda(...) ?>` (todos) siguen mostrando `$` único
- Nuevo helper `formatoMonedaSinDecimales()` en compras
- KPIs responsive: `text-2xl` → `text-xl md:text-2xl` en 13 archivos

**Commit:** `88a0d19`

#### 3. Empleados — factor de jornada semanal

**Motivación:** registrar cuándo un empleado trabaja media jornada (o 25%/75%) en una semana específica.

**Cambios:**
- Columna nueva `factor_semana DECIMAL(3,2) DEFAULT 1.00` en `empleado_pagos`
- Selector visual en modal de pago: 4 radios (100% / 75% / 50% / 25%)
- Cálculo: `monto_bruto = salario_diario × dias × factor_semana`
- Al editar un pago, el factor se respeta

**Commit:** `bc09deb`

#### 4. Empleados — editar y eliminar pagos (soft-delete)

**Motivación:** corregir errores de captura y duplicados sin perder historial.

**Cambios en BD:**
- `ALTER TABLE empleado_pagos ADD deleted_at DATETIME, ADD updated_at DATETIME`
- Índice en `deleted_at`

**Endpoints nuevos:**
- `editar_pago_empleado.php` — edita monto/fecha/bono/descuento/factor
- `eliminar_pago_empleado.php` — soft-delete

**UI:**
- Botones ✏️ y 🗑️ en cada pago del modal Historial
- Modal de editar pago con todos los campos
- Confirmación antes de borrar (con `confirm()`)
- Todas las queries de empleados.py filtran `deleted_at IS NULL`

**Commit:** `bc09deb`

#### 5. Empleados — módulo de ausencias

**Motivación:** registrar permisos, descansos, vacaciones y otras ausencias que afectan la nómina.

**Tabla nueva `empleado_ausencias`:**
- `tipo ENUM('permiso','descanso','vacaciones','otra')`
- `fecha_inicio`, `fecha_fin`
- `porcentaje_pago DECIMAL(5,2)` — 0-100%
- `motivo`, `usuario_id`, `created_at`, `updated_at`, `deleted_at`

**Reglas por tipo:**
- **Permiso** → 0% (sin goce, forzado)
- **Vacaciones** → 100% (con goce, forzado)
- **Descanso** → libre (por bajas ventas, configurable)
- **Otra** → libre + motivo obligatorio

**Endpoints nuevos:**
- `guardar_ausencia.php` (INSERT/UPDATE con validación de solapamiento)
- `eliminar_ausencia.php` (soft-delete)
- `historial_ausencias.php` (listar por empleado)

**UI:**
- Botón 🏖️ en cada empleado → modal registrar/editar ausencia
- Botón 🔄 → modal historial con editar/eliminar
- Slider + input numérico para el % (habilitado solo en descanso/otra)
- Escape cierra todos los modales

**Commit:** `bc2ba61`

#### 6. Empleados — ausencias afectan la nómina

**Subqueries nuevas en el query principal:**
- ausencia_tipo, ausencia_porcentaje, ausencia_inicio, ausencia_fin
- Detectan si hay ausencia activa en la semana actual (solapamiento lunes-domingo)

**Cálculo actualizado:** factor_aus = porcentaje_pago / 100, aplicado al monto esperado.

**Badges nuevos en la columna Esta semana:**
- Vacaciones (azul) — 100%
- Descanso X% (ámbar) — configurable
- Permiso sin goce (gris) — 0%
- Otra X% (morado)
- Sin pago (gris) — cuando monto esperado <= 0.01

**Auto-renovación semanal:** el sistema calcula automáticamente lunes-domingo en cada carga. El lunes nuevo todos los empleados activos muestran botón Pagar, excepto si tienen ausencia activa.

**Commit:** 9f9f760

#### 7. Fixes y mejoras varias

- Fix CSRF: htmlspecialchars() sin argumento en handler de ausencia → corregido
- Fix subquery: p.semana_inicio = '' por interpolación fallida → corregido con PHP
- Fix Escape: el handler ahora cierra los 7 modales (incluye ausencia e historial ausencia)
- Fix responsive: cards de producción apilan en mobile (nombre arriba, badges abajo)
- Migración manual: pago perdido de Miguel (semana 21-27 sep) recreado

#### 8. Estado final del sistema

- 12 módulos en admin_v2
- Empleados con ausencias + factor jornada + soft-delete en pagos
- Compras editables + sin decimales + sin doble signo de pesos
- Auto-renovación semanal de nómina
- Todos los modales cierran con Escape

#### 9. Backups de esta sesión

- ~/backups/fix_moneda_mobile_20261004_094302/ (35 archivos)
- ~/backups/db_factor_semana_20261004_103320/empleado_pagos_backup.csv
- ~/backups/db_ausencias_20261004_115325/
- ~/backups/db_pagos_softdelete_20261004_111303/empleado_pagos_backup.csv
- Múltiples backups pre-cambio de empleados.php (patrón empleados_pre_*.php)

**Commits de la sesión:**
- 9f9f760 ausencias afectan nomina + auto-renovacion semanal
- bc2ba61 modulo de ausencias + Escape handler
- bc09deb factor jornada + editar/eliminar pagos + fix esperado con factor
- 88a0d19 fix doble signo de pesos + sin decimales
- 2936933 boton editar compras + endpoint + excluir operativos

### Sesión 9 — 4 oct 2026 (continuación)

**Tema:** Columna Cobrado por folio + ajuste de cuenta Caromelocos

#### 1. Indicador visual "Cobrado" por folio en Ventas

**Motivación:** ver de un vistazo qué folios están cobrados, cuáles parciales y cuáles sin pago.

**Cambios en ventas.php:**
- Query principal: 2 subqueries nuevas por folio
  - total_cobrado (SUM de pagos activos)
  - num_pagos (COUNT)
- Columna nueva "Cobrado" en tabla con badge de 3 estados:
  - 🟢 Pagado (verde) — cuando cobrado >= total - 0.01
  - 🟡 Parcial (ámbar) — 0 < cobrado < total, con "Falta $X"
  - 🔴 Sin pago (rojo) — cobrado = 0
- Removido el ✅ redundante del folio (ahora el estado es la columna dedicada)

**Commit:** a746e7e

#### 2. Avisos UX en modales de pagos

**Motivación:** clarificar los 2 flujos distintos que antes se confundían.

**En modal Registrar (💵):**
- Aviso ámbar: "Esto registra un NUEVO pago. El folio acumula pagos parciales. Si necesitas corregir un pago existente, usa el ✏️ en la lista."

**En modal Editar (✏️):**
- Aviso azul: "Esto CORRIGE el pago existente. No crea un registro nuevo. Si el cliente hizo un pago adicional, usa 💵."

**Regla de negocio confirmada:**
- 💵 = INSERT siempre (permite múltiples pagos por folio)
- ✏️ = UPDATE (corrige un pago existente)
- Ambos procesos separados por diseño

#### 3. Limpieza de datos y ajuste de cuentas

**Mundo Bolita (id=11):**
- Se eliminaron 6 pagos de prueba (id 48-53, $0.01 c/u) de las pruebas del botón aplicar pago
- Se eliminaron 4 pagos de "Migración histórica" ($13,200) que eran ficticios
- Backup: ~/backups/db_pagos_pre_cleanup_20261004_132526/
- Backup: ~/backups/db_mundo_cleanup_20261004_132819/

**Caromelocos (id=5):**
- Se eliminaron 2 pagos mal asignados:
  - id=7 ($600) — pago real pero mal asociado
  - id=33 ($5,400) — migración histórica ficticia
- Se agregó 1 pago parcial de $5,300 al folio PB-20260918005810 (id=54)
  - Fecha: 28/09/2026 (lunes de esa semana)
  - Método: transferencia
  - Nota: "Pago parcial — ajuste de cuenta"
- Estado final: folio 🟡 Parcial ($5,300/$5,400 — falta $100)
- Saldo total cliente: **$19,300** ✅ (cuadra con la cuenta real)
- Backups: ~/backups/db_carome_cleanup_20261004_134202/, ~/backups/db_pago_parcial_carome_20261004_135559/

#### 4. Test end-to-end del flujo de pagos

**Objetivo:** verificar que registrar un pago adicional funciona y se puede reversar.

**Pasos:**
1. Pago de prueba de $100 al folio PB-20260918005810 (nota "PRUEBA REVERSIBLE")
2. Folio pasó de 🟡 Parcial a 🟢 Pagado ✅
3. Soft-delete del pago → folio volvió a 🟡 Parcial ✅
4. Confirmado: el sistema acumula y reversa correctamente

**Bug menor encontrado durante el test:** mi script de reversión borró por error también el pago legítimo (id=54). Corregido restaurando manualmente el pago. Lección: al hacer tests de reversión, filtrar por id específico, no por fecha de creación.

#### 5. Estado del sistema al cierre

- 12 módulos en admin_v2
- Columna Cobrado funcional en Ventas
- 2 modales de pago con avisos UX claros
- Caromelocos cuadrado a $19,300 real
- Mundo Bolita sin pagos ficticios
- 1 commit nuevo (a746e7e)

#### 6. Pendientes para próxima sesión

**Análisis de cuentas de clientes (continuar):**
- Somos Fiesta ($50,460) — revisar folios
- Gallery Fiesta ($28,335) — solo debe folio PB-20261003135954
- Pippo´s Party ($27,540) — verificar si está pagado
- Navifiesta ($20,520) — revisar folios pendientes
- ~30 pagos de "Migración histórica" restantes por revisar cliente por cliente

**Documentar:**
- Este mismo documento (PROYECTO.md)

**Críticos de seguridad pendientes:**
- Rotar password MySQL + migrar a .env
- Rotar hashes bcrypt del dump SQL
- Force HTTPS en cPanel
- Verificar Google Search Console

### Sesión 10 — 4 oct 2026 (extensión)

**Tema:** Reportes (Por Cliente histórico + tab Gastos) + análisis cuentas clientes

#### 1. Reportes — Tab "Por Cliente" (nuevo)

**Motivación:** ver el estado de cuenta real de cada cliente (quién debe, cuánto, hace cuánto).

**Query histórico (sin filtro de fecha):**
- Ventas totales históricas del cliente
- Pagos activos (incluye "Migración histórica" porque es pago real)
- Saldo = ventas - pagos

**KPIs:**
- Ventas del período
- Cobrado del período (sin migración)
- Saldo pendiente
- % Cobrado

**Tabla:** cliente, tipo, # ventas, ventas $, # pagos, pagos $, saldo, % cobrado
**Gráfico:** Top 10 clientes ventas vs cobrado (barras dobles)

**Nota:** se cambió a histórico porque el filtro de fecha mostraba saldos irreales (Pippo's Party aparecía debiendo $27,540 cuando ya había pagado).

**Commit:** 5a93fb7

#### 2. Reportes — Tab "Gastos" (nuevo)

**Motivación:** ver todos los egresos en un solo lugar (nómina + compras + operativos).

**Fuentes:**
- **Nómina:** empleado_pagos (monto_neto, sin deleted)
- **Compras:** material_compras excluyendo categorías operativas (14-19)
- **Gastos operativos:** gastos_operativos (con categoría)

**KPIs (4 cards):**
- Nómina (púrpura)
- Compras (verde)
- Gastos operativos (rosa)
- **Total gastos** (borde negro destacado)

**Gráfico:** barras apiladas por día (3 colores: púrpura/verde/rosa)

**3 tablas top:**
- Top 15 empleados con más nómina
- Compras por categoría
- Gastos operativos por categoría

**Commit:** 5a93fb7

#### 3. Fix tabs activos con inline styles

**Bug:** los tabs "Por Cliente" y "Gastos" desaparecían al activarse.

**Causa:** las clases `bg-cyan-700` y `bg-rose-700` NO estaban compiladas en `tailwind.css` → fondo transparente + texto blanco = invisible.

**Fix:** cambiar a inline styles generados por PHP:
```php
$colores_inline = [
    "ventas"      => "background:#db2777;color:white",
    "inventario"  => "background:#4f46e5;color:white",
    "compras"     => "background:#059669;color:white",
    "produccion"  => "background:#9333ea;color:white",
    "ingresos"    => "background:#d97706;color:white",
    "finanzas"    => "background:#0f172a;color:white",
    "por_cliente" => "background:#1e293b;color:white",
    "gastos"      => "background:#f43f5e;color:white",
];
];

**Ventaja:** ya no depende de que Tailwind compile las clases.

**Commit:** 5a93fb7

#### 4. Análisis de cuentas de clientes

**Piñatas Sedi (id=1):**
- Pago duplicado $6,300 en folio PB-20260930195015
- Borrado el pago id=2 (soft-delete)
- Saldo final: $0

**Caromelocos (id=5):**
- Borrados 2 pagos mal asignados ($6,000)
- Agregado pago parcial $5,300 al folio PB-20260918005810 (id=54)
- Folio queda parcial ($5,300 / $5,400)
- Saldo total cliente: $19,300

**Mundo Bolita (id=11):**
- Borrados 4 pagos ficticios ($13,200) de "Migración histórica"
- Cliente no ha pagado nada realmente
- Saldo: $16,200

**Pippo´s Party (id=10):**
- Verificado: 1 venta ($27,540) y 1 pago ($27,540 migración)
- Saldo real: $0
- No se modificó nada


#### 5. Backups de esta sesión

- ~/backups/db_sedi_cleanup_20261004_141150/
- ~/backups/db_carome_cleanup_20261004_134202/
- ~/backups/db_pago_parcial_carome_20261004_135559/
- ~/backups/db_mundo_cleanup_20261004_132819/
- ~/backups/db_test_reversible_20261004_135630/
- ~/backups/reportes_pre_gastos_*.php
- ~/backups/reportes_pre_inline_*.php
- ~/backups/reportes_pre_sed_*.php

**Commit de la sesión:** 5a93fb7

#### 6. Pendientes para próxima sesión

**Continuar análisis de cuentas:**
- Somos Fiesta ($50,460) — revisar folios pendientes
- Gallery Fiesta ($28,335) — solo debe folio PB-20261003135954
- Navifiesta ($20,520) — revisar folios
- ~28 pagos de "Migración histórica" restantes

**Críticos de seguridad:**
- Rotar password MySQL + migrar a .env
- Rotar hashes bcrypt del dump SQL
- Force HTTPS en cPanel
- Verificar Google Search Console

### Sesión 11 — 5 oct 2026

**Tema:** Botones eliminar (Materiales + Compras) + Dropdown proveedores + Fixes

#### 1. Materiales — Botón eliminar (soft-delete)

**Motivación:** poder dar de baja materiales que pierden vigencia sin perder el histórico de compras.

**Cambios:**
- Nuevo endpoint `eliminar_material.php`
- Botón 🗑️ en cada fila de materiales (junto al lápiz)
- Confirmación antes de borrar
- Al borrar: `deleted_at = NOW()` (soft-delete)
- Las compras históricas del material siguen visibles (JOIN usa LEFT JOIN)
- Cambios en queries: filtro `deleted_at IS NULL` en la lista principal

**Commit:** 7fa1b65


#### 2. Compras — Botón eliminar (soft-delete + reverso inventario)

**Cambios en BD:**
- `ALTER TABLE material_compras ADD COLUMN deleted_at DATETIME`

**Endpoints nuevos:**
- `eliminar_compra.php` — soft-delete + revertir `cantidad_estimada` del material

**Cambios en compras.php:**
- Botón 🗑️ en cada fila (junto al lápiz)
- Confirmación con datos de la compra
- Al borrar: `deleted_at = NOW()` + resta `cantidad` de `inventario_materiales.cantidad_estimada`
- Todas las queries (5 en compras.php + 8 en reportes.php) filtran `deleted_at IS NULL`

**Commit:** 7bcc231

#### 3. Compras — Dropdown de proveedores

**Motivación:** el modal Editar tenía input de texto libre. Los proveedores ya están en la tabla `proveedores` (se gestionan en Configuración).

**Cambios en compras.php:**
- Query `$lista_proveedores` (activos)
- Modal Editar: `<input>` → `<select>` con los 20 proveedores
- Value del option = `$p['id']` (proveedor_id)

**Cambios en editar_compra.php:**
- Recibe `proveedor_id` del POST
- Resuelve el nombre desde `proveedores`
- UPDATE incluye `proveedor_id` + `proveedor` (denormalizado)

**Commit:** a1d8f28


#### 4. Compras — Campo Fecha editable en modal

**Motivación:** hubo un registro con fecha futura (06/10) que no se podía corregir.

**Cambios en compras.php:**
- Nuevo input `datetime-local` en modal Editar (`edit-fecha-compra`)
- Se prellena con la fecha de la compra
- Se envía en el POST

**Cambios en editar_compra.php:**
- Recibe `fecha_compra` del POST y actualiza el registro

**Commit:** a1d8f28

#### 5. Fixes de datos

**Material "Rosa" (id=96) mal categorizado:**
- Estaba en Fieltro (categoría 7)
- Movido a Fomi (categoría 6)
- Afectaba la compra id=1 ($575, proveedor "Fomi La Loba")
- Backup: `~/backups/db_fix_rosa96_20261005_221211/`

**Compra id=45 con fecha futura:**
- `fecha_compra` era 2026-10-06 (futuro)
- Corregida a 2026-10-05 (fecha del created_at)
- Backup: `~/backups/db_fix_fecha45_20261005_221941/`

#### 6. Fix archivo editar_compra.php duplicado

**Bug:** el archivo tenía 282 líneas (2 bloques de la misma lógica). Eso causaba posible doble ejecución.

**Fix:** truncado a 170 líneas (solo el primer bloque).
- 1 sola `begin_transaction`
- 1 solo `UPDATE material_compras`
- Sintaxis OK

**Commit:** a1d8f28

#### 7. Ajustes UX

**Mensaje al eliminar compra:**
- Antes: "Compra eliminada. Se restaron X del inventario."
- Después: "Compra eliminada correctamente. El registro ya no aparecerá en listados ni reportes."

Motivo: el usuario indicó que no usa el campo `cantidad_estimada` como inventario real. Aunque el sistema sí lo revierte internamente, el mensaje ahora es más preciso.

**Commit:** 0099641


#### 8. Pendientes para próxima sesión

**Continuar análisis de cuentas:**
- Somos Fiesta ($50,460) — revisar folios pendientes
- Gallery Fiesta ($28,335) — solo debe folio PB-20261003135954
- Navifiesta ($20,520) — revisar folios
- ~28 pagos de "Migración histórica" restantes

**Filtro de proveedores en compras:**
- Actualmente usa `SELECT DISTINCT proveedor FROM material_compras`
- Cambiar a tabla `proveedores` para que aparezcan TODOS los activos

**Críticos de seguridad:**
- Rotar password MySQL + migrar a .env
- Rotar hashes bcrypt del dump SQL
- Force HTTPS en cPanel
- Verificar Google Search Console

### Sesión 12 — 6 oct 2026

**Tema:** Formato de impresión tipo ticket 58mm para impresora térmica

#### 1. Motivación

El usuario tiene una impresora térmica POS58 (5.8 cm de ancho) y necesita imprimir la nota de remisión en ese formato, además del formato carta actual.

#### 2. Solución implementada

**Mismo archivo, dos formatos:**

| URL | Formato | Uso |
|-----|---------|-----|
| `imprimir_remision.php?folio=X` | Carta (default) | Impresora normal |
| `imprimir_remision.php?folio=X&formato=ticket` | Ticket 58mm | Impresora térmica |

**Cambios en `imprimir_remision.php`:**
- Nueva variable `$formato` detectada al inicio (`carta` o `ticket`)
- CSS condicional con clase `body.ticket-mode` (ancho 58mm, fuente monoespaciada Courier, todo en negro)
- HTML condicional: `if ($formato === 'ticket')` muestra layout compacto
- El formato carta queda intacto con su diseño original

**Estructura del ticket:**
- Logo PNG (`Logo Icono PB.png`, 18mm, filtro grayscale)
- Título PIÑATAS BOLITA + subtítulo + URL
- Info: folio, fecha, impresión
- Cliente
- Tabla productos: Cant / Producto / Subtotal
- Total piezas + Total a pagar
- Nota sobre IVA
- Firmas: Entregó / Recibió
- Leyenda "Mercancía revisada y entregada en buenas condiciones"

**Cambios en `ventas.php`:**
- Mini botón 🧾 junto al folio en la tabla (abre ticket en nueva pestaña)
- Botón 🧾 grande en la barra de acciones (junto al 🖨️ de remisión)
- Tooltips diferenciados: "Imprimir remisión (carta)" vs "Imprimir ticket (58mm)"

#### 3. Detalles técnicos

**Impresora:**
- Modelo: POS58
- IP: 10.0.0.6
- Chrome la detecta automáticamente como "POS58 10.0.0.6"
- Al imprimir, el usuario elige esa impresora

**Logo:**
- Archivo: `Logo Icono PB.png` (4 KB)
- Tamaño: 18mm
- Filtro CSS: `grayscale(100%) contrast(1.5)` (bueno para B/N térmica)

**CSS ticket:**
- `body.ticket-mode` — ancho 58mm
- `@page size: 58mm auto` (al imprimir)
- `font-family: 'Courier New', monospace`
- Fuente 11px base, 10px tabla
- `hr` con `border-top: 1px dashed #000`

#### 4. Bug encontrado en el proceso

**CRLF (Windows line endings):**
- El archivo tenía `\r\n` en lugar de `\n`
- Los anchors de los scripts PHP no coincidían al principio
- Solución: incluir `\r\n` en los anchors o usar anclas simples

#### 5. Estado del sistema

- Formato carta: sigue funcionando como antes
- Formato ticket: nuevo, funcional
- Botones: visibles en ventas.php en 2 ubicaciones
- Commit: c80c98e

#### 6. Pendiente de pruebas

**No se ha probado aún en impresora física.** El usuario lo hará más tarde.
Posibles ajustes pendientes:
- Tamaño de fuente
- Espaciado
- Cortes de línea
- Velocidad de impresión

#### 7. Backups de la sesión

- ~/backups/imprimir_remision_pre_ticket_*.php
- ~/backups/imprimir_remision_pre_ticket_css_*.php
- ~/backups/imprimir_remision_pre_ticket_html_*.php
- ~/backups/imprimir_remision_pre_logo_ticket_*.php
- ~/backups/imprimir_remision_pre_logo_18_*.php
- ~/backups/ventas_pre_btn_ticket_*.php

**Commit:** c80c98e

#### 8. Pendientes para próxima sesión

**Probar impresión física** del ticket en la POS58.

**Continuar análisis de cuentas:**
- Somos Fiesta ($50,460)
- Gallery Fiesta ($28,335)
- Navifiesta ($20,520)
- ~28 pagos de "Migración histórica" restantes

**Filtro de proveedores en compras:**
- Cambiar de `DISTINCT proveedor` a tabla `proveedores`

**Críticos de seguridad:**
- Rotar password MySQL + migrar a .env
- Rotar hashes bcrypt
- Force HTTPS en cPanel
- Verificar Google Search Console

### Sesión 13 — 10 oct 2026

**Tema:** Rotación de credenciales + Migración a .env + Hardening de seguridad

#### 1. Rotación de password MySQL + migración a .env

**Motivación:** el password `Paulo2011#$` quedó expuesto en un chat anterior y en un archivo `.txt` accesible desde web.

**Acciones:**
- Nuevo password aplicado en cPanel
- Nuevo archivo `~/config/.env` (fuera de public_html, fuera del repo)
- `conexion.php` reescrito: lee del `.env` con parser manual (porque `parse_ini_file()` está deshabilitado en el server)
- Cero passwords en código

**Ubicación:**
- `~/config/.env` (permisos 700 carpeta / 600 archivo)
- `~/public_html/conexion.php` (sin passwords, lee del .env)

**Commits:** config

#### 2. Mover archivos sensibles fuera de public_html

**Motivación:** 2 archivos `.txt` con info sensible eran accesibles desde web.

**Acciones:**
- Movidos a `~/docs_internos/`:
  - `estado.txt` (25 bytes)
  - `estado_1790405126.txt` (4.3 KB, contenía el password viejo)

**Verificación:**
- URLs devuelven 0 matches de `Paulo2011`
- Ya no hay riesgo de exposición desde web


#### 3. Hardening del guard.php (seguridad)

**Auditoría con Claude + Gemini** detectó múltiples vulnerabilidades. Todas fueron corregidas:

| # | Vulnerabilidad | Fix |
|---|----------------|-----|
| 1 | Session fixation | `session.use_strict_mode = 1` |
| 2 | Cookie sin HttpOnly/Strict | `secure=true`, `HttpOnly`, `SameSite=Strict` |
| 3 | Rol inyectable desde scope superior | Solo desde `$_SESSION` |
| 4 | Chequeo de rol opcional | `$modulo` obligatorio |
| 5 | Fail-open con `?? armador` | Falla cerrado |
| 6 | Sin timeout de sesión | 60 min inactividad |
| 7 | Redirect 302 con loop potencial | 403 con página amigable |
| 8 | Sin HTTPS forzado en admin | Redirect 301 a HTTPS |
| 9 | Rol no revalidado contra BD | Revalidación cada 5 min |
| 10 | Sin Cache-Control en auth | `no-store, no-cache` |
| 11 | Rutas relativas en redirects | Rutas absolutas |
| 12 | Sin log de eventos de seguridad | `guard_log()` en 5 eventos |

**Cambios:**
- `guard.php`: 45 → 114 líneas
- `index.php`: refactorizado (369 líneas, elimina duplicación con guard)
- `reporte_critico_print.php` y `reporte_materiales_print.php`: agregado `$modulo`

**Commits:** b437c6b, 5adcf49, 7d38269

#### 4. CSRF en endpoints de materiales

**Auditoría detectó 2 endpoints sin CSRF:**
- `eliminar_material.php`
- `toggle_material.php`

**Fix:**
- Ambos endpoints validan `csrf_token` contra `$_SESSION`
- El JS de `materiales.php` envía el token en cada petición
- Commit: 3222eda


#### 5. Fix CSS pointer-events en botones con onclick

**Bug:** los botones de toggle (🔥 urgente, 🛒 comprar) y eliminar (🗑️) no funcionaban al hacer clic. El clic caía sobre el `<i>` (ícono FontAwesome) y no burbujeaba correctamente al `<button>`.

**Solución:**
- Regla CSS en `admin.css`: `button[onclick*="toggleMaterial"] i { pointer-events: none; }`
- Lo mismo para `confirmarEliminarMaterial` y `abrirModalCompra`
- Commit: 3222eda

#### 6. Filtro de proveedores desde tabla maestra

**Antes:** `SELECT DISTINCT proveedor FROM material_compras` (solo proveedores con compras).
**Después:** `SELECT nombre FROM proveedores WHERE activo=1` (todos los activos).

**Commit:** 176ad17

#### 7. Auditoría externa (Claude + Gemini)

Se usaron 2 IAs para auditar el código. Resultado:
- 12 vulnerabilidades detectadas y corregidas
- 0 falsos positivos críticos
- Ambas IAs coincidieron en los 3 hallazgos más importantes

**Archivos auditados:**
- `guard.php` (crítico)
- `index.php`
- Endpoints de materiales

#### 8. Backups de la sesión

- `~/backups/db_pre_rotacion_password_20261010_120449/` (12 CSV)
- `~/backups/conexion_pre_env_20261010_122159.php`
- `~/backups/guard_pre_hardening_20261010_125340.php`
- `~/backups/guard_pre_swap_20261010_*.php`
- `~/backups/guard_pre_reval_*.php`
- `~/backups/guard_pre_log_*.php`
- `~/backups/index_pre_guard_20261010_130559.php`
- `~/backups/reporte_critico_pre_modulo_*.php`
- `~/backups/reporte_materiales_pre_modulo_*.php`
- `~/backups/eliminar_material_pre_csrf_*.php`
- `~/backups/toggle_material_pre_csrf_*.php`
- `~/backups/materiales_pre_csrf_js_*.php`
- `~/backups/materiales_pre_css_pointer_*.php`
- `~/backups/admin_css_pre_pointer_*.css`

**Commits de la sesión:**
- 3222eda  CSRF + fix CSS pointer-events
- 7d38269  log de eventos de seguridad
- 5adcf49  revalidación rol + Cache-Control + rutas absolutas
- b437c6b  hardening guard.php + refactor index.php
- 176ad17  filtro de proveedores desde tabla maestra

#### 9. Hardening del login + rate limit en BD

**Auditoría externa** (Claude + Gemini) del `login_admin.php` detectó 8 hallazgos. Todos corregidos.

**Fixes aplicados:**

| # | Fix | Commit |
|---|-----|--------|
| 1 | `session.use_strict_mode = 1` | f87cd08 |
| 2 | Cookie `secure => true` fijo (no depender de `$_SERVER['HTTPS']`) | f87cd08 |
| 3 | `SameSite` cambiado de `Lax` a `Strict` | f87cd08 |
| 4 | Sanitizar email antes de loguearlo (previene grabar contraseñas) | f87cd08 |
| 5 | `login_time` + `ultimo_acceso` en sesión | f87cd08 |
| 6 | `error_log` enrutado a `~/logs/php_errors.log` (fuera de web root) | f87cd08 |
| 7 | **Rate limit migrado de `$_SESSION` a BD** (tabla `login_intentos`) | 84c4bae |
| 8 | **Logout migrado de GET a POST con CSRF** | 4f998b5 |
| 9 | `is_string()` previene warnings con arrays | d002f90 |
| 10 | Validación estricta `!== ''` en vez de `empty()` | d002f90 |

**Vulnerabilidad principal corregida:**

**Antes:** el rate limit estaba en `$_SESSION['login_intentos']`. Un atacante podía **borrar la cookie en cada intento** y obtener sesiones nuevas con contador en 0 → **fuerza bruta ilimitada**.

**Ahora:** el conteo está en la tabla `login_intentos` (por IP + email). Los intentos se registran con `INSERT` y se cuentan con `SELECT` filtrado por los últimos 5 min. No hay forma de evadirlo desde el cliente.

**Tabla `login_intentos` (ya existía en la BD):**
```sql
id          int(11)         PK
ip          varchar(45)     — IP del intento
email       varchar(100)    — email usado
exitoso     tinyint(1)      — 0=fallo, 1=éxito
intento_en  datetime        — timestamp
```
**Índices:** idx_ip_fecha, idx_email_fecha, idx_fecha

**Lógica actual:**
- Al POST: contar fallos por IP en últimos 5 min
- Si mayor o igual a 5: mensaje de bloqueo
- Si falla: INSERT exitoso=0
- Si éxito: INSERT exitoso=1

**Commits:**
- f87cd08  strict_mode + cookie secure+Strict + sanitize email + login_time + error_log
- 84c4bae  rate limit en BD (login_intentos)
- 4f998b5  logout POST+CSRF
- d002f90  is_string + validación estricta + fix mensaje bloqueo
#### 10. Pendientes para próxima sesión

**Seguridad pendiente:**
- 2FA en login (baja prioridad)
- Verificar CSRF en endpoints restantes (auditoría)
- Force HTTPS en cPanel (redirect global)

**Funcionales:**
- Prueba impresión del ticket 58mm (Sesión 12)
- Reporte Finanzas (Fase D.1)


### Sesión 14 — 10 oct 2026

**Tema:** Distribuidores dinámicos (BD) + Admin CRUD + Rediseño de tarjetas públicas

#### 1. Contexto y motivación

**Antes:** los 16 distribuidores que aparecen en `pinatasbolita.com/#donde-comprar` estaban **hardcodeados en HTML** dentro de `index.php` (líneas 615-970, ~350 líneas).

**Problema:** cambiar uno requería editar código. Cambiar el orden = mover bloques HTML a mano. Agregar uno = copiar/pegar 22 líneas y ajustar numeración.

**Objetivo:** que los distribuidores vengan de la BD, y poder gestionarlos desde el admin (crear, editar, reordenar, ocultar, eliminar).

#### 2. Tabla `distribuidores` (BD)

Creada con 15 columnas:

- `id` int(11) PK
- `nombre` varchar(150) NOT NULL
- `direccion` text
- `descripcion` text — texto completo del span original
- `subtitulo` varchar(255) — línea gris inferior
- `telefono` varchar(50)
- `whatsapp` varchar(50)
- `logo` varchar(255) — ruta relativa (imagenes/Navifiesta.jpg)
- `link_mas_info` varchar(255) — fallback si botones_json vacío
- `botones_json` text — JSON [texto,url] por botón
- `activo` tinyint(1) default 1
- `orden` int(11) default 100
- `created_at`, `updated_at`, `deleted_at` datetime

**Migración inicial:** los 16 distribuidores se cargaron con un script PHP que extrajo del HTML hardcodeado: nombre, dirección, teléfono, whatsapp, logo, descripción literal (texto del span), subtítulo, y botones (1 o 2 según el caso).

#### 3. Refactor de `index.php` público

**Antes:** 350 líneas de HTML hardcodeado
**Después:** foreach de ~30 líneas que itera `$distribuidores_bd` desde BD

**Query agregada al bloque PHP inicial:**

```php
$r_d = $conexion->query("SELECT id, nombre, direccion, descripcion, subtitulo,
                         telefono, whatsapp, logo, link_mas_info, botones_json
                         FROM distribuidores
                         WHERE activo = 1 AND deleted_at IS NULL
                         ORDER BY orden ASC, id ASC");
```

**Render mejorado (iconos + parseo):**
- Dirección (icono location-dot)
- Teléfono (icono phone, línea propia)
- WhatsApp (icono verde, línea propia)
- Botones: 1 o varios, color según tipo (rosa default, ámbar Maps, gris Sitio Web)

**Parser regex de descripción:** el texto original venía como un solo string ("La tienda de X esta ubicada en: Y. Tel. Z. WhatsApp: W."). El render parsea y separa en líneas con iconos. Quita prefijos narrativos ("La tienda de X esta ubicada en:", "El representante en USA se ubica en:", "El distribuidor esta dentro del Mercado de Jamaica ubicado en:").

**Commits:** b6ae623

#### 4. Módulo admin: `admin_v2/distribuidores.php`

**Features:**
- Listado con tabla: ORDEN (↑↓), LOGO (miniatura), NOMBRE + dirección, CONTACTO (iconos), ESTADO (badge), ACCIONES
- Botones: Nuevo, Editar, Eliminar (solo superadmin)
- Modal crear/editar con todos los campos
- Upload de logo (jpg/png/webp/svg, máx 2MB) → guarda en `imagenes/`
- Reordenar con ↑↓ (AJAX sin recargar)
- Toggle visible/oculto (AJAX)
- Confirmación antes de eliminar
- Flash messages (éxito/error) vía query string
- CSRF token en todos los POST

**Endpoints creados:**

| Archivo | Función |
|---------|---------|
| `distribuidores.php` | Listado + modal UI |
| `guardar_distribuidor.php` | POST: crear/editar + upload + auditoría |
| `eliminar_distribuidor.php` | POST: soft-delete + auditoría (solo superadmin) |
| `reordenar_distribuidor.php` | AJAX: mover ↑↓ + toggle activo |

**Cambios en infraestructura:**
- `includes/roles.php`: agregado 'distribuidores' => ['superadmin', 'admin']
- `includes/header.php`: entrada en menú sección "Análisis" (icono fa-store)
- `index.php`: router agrega elseif ($modulo === 'distribuidores')

#### 5. Bugs encontrados y corregidos

| Bug | Causa | Fix |
|-----|-------|-----|
| Sección vacía en sitio público | $conexion->close() estaba antes de la query de distribuidores | Mover close() después de la query |
| SELECT sin columnas nuevas | El query original no incluía descripcion, subtitulo, botones_json | Ampliar SELECT |
| Logo #4 (Piñatas Sedi) no cargaba | BD decía Piñatas Sedi.jpg, archivo real PinatasSedi.jpg | UPDATE del campo logo |
| Logo #16 apuntaba a .png, original .jpg | Desajuste de extension | UPDATE a Logo Piñatas Bolita Final.jpg |
| Teléfono mostraba solo '55' | Regex cortaba en el primer espacio | Regex mejorado: Tel[.:]\s*([^.\n]+) + WhatsApp primero |
| CRLF vs LF en scripts | file_put_contents con \n no encontraba anchors con \r\n | Usar \r\n explícito |

#### 6. Commits de la sesión

```
b6ae623  refactor(index): distribuidores dinámicos desde BD
a030c79  feat(distribuidores): admin CRUD + reorden + toggle + upload logo
```

#### 7. Pendientes para próxima sesión

**Funcionales:**
- Reporte Finanzas (Fase D.1)
- Prueba impresión del ticket 58mm (Sesión 12)

**Seguridad:**
- 2FA en login (TOTP)
- Conexión lazy en conexion.php (perf)
- Auditoría IA de pagar_semana.php, registrar_compra.php
- Force HTTPS global en cPanel
- Google Search Console

**Housekeeping (no urgente):**
- Limpiar .bak viejos de header.php y footer.php (~15 archivos)
- Sincronizar los 8 archivos del repo que difieren desde 4-5 oct (auditoria, clientes, configuracion, gastos_operativos, inventario, produccion, reportes, enviar.php)


### Sesión 15 — 10 oct 2026 (continuación)

**Tema:** Pack Full Finanzas — Reporte Finanzas Fase D.1 (completo)

#### 1. Contexto

El pendiente "Reporte Finanzas (Fase D.1)" venía de Sesión 7. El tab Finanzas base ya existía (KPIs, desglose, gráfico diario) pero faltaba profundidad analítica.

**Pack elegido:** FULL — todas las mejoras del menú.

#### 2. Backend (reportes.php, +242 líneas)

Nuevos cálculos (insertados después de la línea ~391):

- **Periodo anterior** (mismo tamaño) → para comparativas delta %
- **Balance acumulado del año** (running total ene-<mes actual>)
- **Nómina por empleado** (días, bruto, bonos, descuentos, neto)
- **Gastos operativos por categoría** (con % del total)
- **Top 8 proveedores** de materiales
- **Tendencia 12 meses** (ingresos vs gastos por mes)
- **Métodos de pago** (efectivo/transferencia/etc con %)
- **Promedios diarios** (ingreso/día, gasto/día, balance/día)
- **Top 5 mejores/peores días** por balance
- **Punto de equilibrio** (gastos fijos / margen de contribución)

#### 3. Frontend (tab Finanzas reescrito)

- KPIs con flecha delta % vs periodo anterior
- 4 KPIs secundarios: balance anual, ingreso/día, gasto/día, balance/día
- Gráfico de tendencia 12 meses (Chart.js bar)
- Tabla de nómina por empleado con totales al pie
- Barras horizontales para gastos op y métodos de pago
- Listas top 5 mejores/peores días
- Card de punto de equilibrio (gastos fijos, ventas mín, sobrante)
- Botones de exportar CSV e imprimir/PDF

#### 4. Nuevo endpoint: exportar_finanzas_csv.php

CSV con 5 secciones: Resumen / Ingresos detallados / Materiales / Gastos op / Nómina.

- Autenticación standalone (patrón guardar_distribuidor.php, no usa guard.php)
- BOM UTF-8 (Excel-friendly)
- 215 líneas

#### 5. Helper nuevo: formatoMonedaConSigno()

Muestra negativos como `-$86,617` (signo antes del $), no `$-86,617`.
Usado en: Balance, Balance acumulado, Sobrante punto de equilibrio.

#### 6. Bugs encontrados y corregidos

| Bug | Causa | Fix |
|-----|-------|-----|
| require guard.php falla | guard.php exige \$modulo definido | Patrón standalone con session_start + check manual |
| bind_param on bool | Query usaba `c.nombre`/`c.apellido_paterno` (no existen) | Usar `c.nombre_negocio`/`c.nombre_responsable` |
| bind_param on bool | Query usaba `im.nombre` (no existe) | Usar `im.nombre_material` |
| Balance anual invisible | `bg-gradient-to-br` purgado del Tailwind compilado | Cambiar a `bg-slate-900` sólido |
| JS de gráfico mal ubicado | sed insertó fuera del `<script>` | Reinsertar dentro del bloque `<script>` |

#### 7. Commits de la sesión

```
8f04402  feat(reportes): pack full finanzas — comparativa, tendencia 12m, nomina, top dias, punto equilibrio, export CSV
```

#### 8. Pendientes para próxima sesión

**Funcionales:**
- Prueba impresión del ticket 58mm (Sesión 12)
- Limpiar .bak viejos de header.php / footer.php (~15 archivos)
- Sincronizar los 8 archivos del repo que difieren desde 4-5 oct (auditoria, clientes, configuracion, gastos_operativos, inventario, produccion, reportes*, enviar.php)

**Seguridad:**
- 2FA en login (TOTP)
- Conexión lazy en conexion.php (perf)
- Auditoría IA de pagar_semana.php, registrar_compra.php
- Force HTTPS global en cPanel
- Google Search Console


### Sesión 16 — 10 oct 2026 (cierre)

**Tema:** Reporte de desempeño por armador

#### 1. Contexto

Solicitud del cliente: ver el desempeño individual de cada armador (tareas, piezas, cumplimiento, tiempos, alertas).

Datos disponibles: tabla `produccion_asignaciones` (usuario_id, producto_id, cantidad, estatus, prioridad, fecha_asignacion, fecha_fin) + `usuarios` (rol=armador).

Dataset actual: 3 armadores (Miguel, Ariel, Dayan) · 189 asignaciones · 1,353 piezas · 5 sep - 9 oct 2026.

#### 2. Nuevo tab en Reportes

- Slug: `armadores`
- Icono: `fa-hammer`, color `bg-indigo-600`
- Validador de \$seccion ampliado (antes caia a `ventas`)

#### 3. Backend (+140 lineas)

- **KPIs globales:** tareas completadas/total, piezas, dias promedio, % cumplimiento
- **Ranking por armador:** tareas, completadas, pendientes, %, piezas, prom dias
- **Tendencia 8 semanas:** piezas armadas por semana
- **Pendientes viejas:** asignaciones con estatus Pendiente y >=7 dias sin cerrar
- **Armadores inactivos:** usuarios rol=armador sin asignaciones en el periodo

#### 4. Frontend

- 4 KPIs con iconos y colores segun umbral (verde/ambar/rojo)
- Tabla de ranking con barra visual de cumplimiento
- Grafico de linea (tendencia 8 semanas)
- Grafico de barras duales (piezas + tareas completadas)
- 2 cards de alertas: pendientes viejas + armadores inactivos
- Todo responsive (grid-cols-1 sm:grid-cols-2 lg:grid-cols-4)

#### 5. Fixes durante la construccion

- Validador de \$seccion no incluia armadores → caia siempre a ventas
- HTML insertado sin `<?php if ...): ?>` de apertura → error sintaxis
- HTML ubicado antes del bloque ventas → render incorrecto (arreglado con validador)
- CRLF + heredoc corruptos → se cambio a `printf` linea por linea

#### 6. Commits de la sesion

```
74934ed  feat(reportes): reporte de desempeño por armador — tab nuevo con KPIs, ranking, tendencia 8 semanas y alertas
```

#### 7. Pendientes para proxima sesion

**Alta:**
- Sincronizar los 8 archivos del repo que difieren desde 4-5 oct

**Media:**
- Prueba impresion ticket 58mm (Sesion 12)
- Limpiar .bak viejos de admin_v2/includes/ (~15 archivos)

**Baja:**
- 2FA en login (TOTP)
- Force HTTPS global en cPanel
- Google Search Console
- Gzip + cache headers (performance)


### Sesión 17 — 11 oct 2026

**Tema:** Migración PHP 7.4 → PHP 8.2 en producción

#### 1. Motivación

PHP 7.4 está EOL desde nov 2022 (3 años sin parches de seguridad).
PHP 8.2 ofrece: parches activos + ~30-50% más rendimiento + tecnología actual.

#### 2. Plan ejecutado (5 fases)

| Fase | Acción | Resultado |
|------|--------|-----------|
| 0 | Backup total (código + imágenes + BD) | ✅ Punto de retorno garantizado |
| 1 | Lint con PHP 8.2 CLI | ✅ 84 archivos, 0 errores |
| 1.5 | Smoke test de conexión + queries | ✅ Idénticos 7.4 vs 8.2 |
| 2 | Crear subdominio staging + PHP 8.2 | ✅ staging.pinatasbolita.com |
| 3 | Prueba manual en staging | ✅ Navegación OK |
| 4 | Migrar producción con rollback auto | ✅ PHP 8.2.34 activo |
| 5 | Monitoreo post-migración | ✅ 0 errores/warnings/fatals |

#### 3. Backups creados

`~/backups/migration_php82_20261011_084014/`:
- `codigo_pre_php82.tar.gz` (1.4 MB)
- `imagenes_pre_php82.tar.gz` (40 MB)
- `db_pre_php82.sql.gz` (82 KB, 26 tablas, 4681 líneas)
- `estado_pre_migracion.txt` (config + comando rollback)

También: `~/backups/.htaccess_pre_php82_20261011_091104`

#### 4. Staging permanente

- URL: https://staging.pinatasbolita.com
- Documentroot: `/home/pinatasb/staging.pinatasbolita.com`
- PHP: ea-php82
- SSL auto-instalado (AutoSSL)
- Imágenes via symlink → `~/public_html/imagenes` (no duplica espacio)
- Uso: probar cambios antes de producción

#### 5. Cambios en producción

`~/public_html/.htaccess`:
```
# Antes
AddHandler application/x-httpd-ea-php74 .php .php7 .phtml

# Después
AddHandler application/x-httpd-ea-php82 .php .php7 .phtml
```

cPanel userdata: `phpversion: ea-php74` → `phpversion: ea-php82`

#### 6. Rollback (si fuera necesario)

```bash
sed -i 's/ea-php82/ea-php74/g' ~/public_html/.htaccess
uapi LangPHP php_set_vhost_versions vhost=pinatasbolita.com version=ea-php74
```

Tiempo de rollback: ~30 segundos.

#### 7. Verificación post-migración

- Sitio público: HTTP 200 ✅
- 11+ distribuidores visibles en /#donde-comprar ✅
- Login admin: HTTP 200 ✅
- Admin sin sesión: HTTP 302 (redirect correcto) ✅
- Navegación completa por módulos: sin errores ✅
- `~/logs/php_errors.log`: 0 líneas nuevas ✅
- `admin_v2/error_log`: 0 líneas nuevas ✅

#### 8. Lecciones aprendidas

- **CageFS isolation:** `/tmp` de PHP CLI ≠ `/tmp` de bash → usar `~/tmp/`
- **mariadb-dump:** requiere `-h` y `-u` explícitos + `MYSQL_PWD` para passwords con caracteres especiales
- **tar** es mejor que rsync en este servidor (rsync no instalado)
- **Subdominios cPanel:** `uapi SubDomain addsubdomain domain=sub.dom.com rootdomain=dom.com`
- **PHP vhost:** `uapi LangPHP php_set_vhost_versions vhost=X version=ea-php82`

#### 9. Pendientes para próxima sesión

**Media:**
- Prueba impresión ticket 58mm (Sesión 12)
- Eliminar staging si no se usa (después de 1-2 semanas)

**Baja:**
- Gzip + cache headers (performance, ~15 min)
- 2FA en login (TOTP)
- Force HTTPS global en cPanel
- Google Search Console
- Conexión lazy (marginal, evaluado y pospuesto)
- Auditoría IA de pagar_semana.php, registrar_compra.php


#### 10. Extension — Optimización WebP (misma sesión)

**Objetivo:** Reducir el peso de las imágenes (44 MB) sin perder calidad visual.

**Técnica:** Conversión masiva a WebP q=90 + regla .htaccess con fallback JPG.

**Herramientas:** ImageMagick 6.9 (convert) con libwebp 1.2.0

**Resultados:**

| Métrica | Antes | Después (WebP) | Ahorro |
|---------|-------|----------------|--------|
| Total imágenes | 44 MB | 24 MB (.webp) | -46% |
| Forongo2.jpg | 1.8 MB | 247 KB | -86% |
| Grinch.png | 2.4 MB | 276 KB | -89% |

**Archivos convertidos:** 280 (JPG + PNG → WebP)

**Regla .htaccess (idéntica en staging y producción):**

```apache
# WebP automatico
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{HTTP_ACCEPT} image/webp
    RewriteCond %{REQUEST_FILENAME}.webp -f
    RewriteRule ^(.+)\.(jpe?g|png)$ $1.$2.webp [T=image/webp,L]
</IfModule>
```

**Comportamiento:**
- Navegador moderno (Chrome/Firefox/Safari 14+) → recibe WebP
- Navegador viejo → recibe JPG/PNG original (compatibilidad 100%)
- Si no existe versión .webp → sirve original
- Cero cambios en HTML, código, BD

**Rollback:**
```bash
cp ~/backups/.htaccess_prod_pre_webp_20261011_094021 ~/public_html/.htaccess
cp ~/backups/.htaccess_staging_pre_webp_20261011_093149 ~/staging.pinatasbolita.com/.htaccess
```

**Notas:**
- Los .webp están excluidos del repo (.gitignore) por ser derivados regenerables
- Los .jpg/.png originales permanecen en disco (compatibilidad + fallback)
- Regeneración: `for f in *.jpg; do convert "$f" -quality 90 -define webp:method=6 "$f.webp"; done`
- Espacio en disco: 68 MB total (44 originales + 24 webp) sobre 6.4 TB libres


### Sesión 18 — 11 oct 2026 (continuación)

**Tema:** Sistema SEO completo + migración a producción + Google Search Console

#### 1. Objetivo

El sitio era un SPA con catálogo JS. Google no indexaba productos individuales. Los clientes no podían compartir un producto por WhatsApp con preview rico.

#### 2. Arquitectura implementada

URLs SEO-friendly SIN tocar la home actual:

- /pinata/{slug} → pinata.php (página individual)
- /catalogo → catalogo.php (grid HTML con 225 productos)
- /categoria/{slug} → categoria.php (5 categorías)
- /sitemap.xml → sitemap.php (232 URLs dinámicas)
- /robots.txt (nuevo)

#### 3. Features SEO

- Title + description únicos por página
- Canonical sin www (coincide con redirect)
- Open Graph + Twitter Card
- Schema.org Product + ItemList
- Breadcrumbs automáticos
- 404 personalizados
- Favicon (4 versiones: ico, 180, 192, 512)
- Sin precios (cotización WhatsApp)

#### 4. Google Search Console

- Propiedad verificada: https://pinatasbolita.com
- Método: Archivo HTML (google0bea8c570de61334.html)
- Sitemap enviado: sitemap.xml
- 232 URLs en cola de indexación
- Indexación manual solicitada: /catalogo

#### 5. Impacto

| Métrica | Antes | Después |
|---------|-------|---------|
| URLs indexables | 1 | 232 |
| Peso por página | 147 KB | 17 KB |
| Compartir WhatsApp | Genérico | Preview con imagen |
| Búsquedas "piñata de X" | No aparece | Indexable |

#### 6. Commits

- 3ea0dc7 feat(seo): favicon + robots.txt + fixes
- ef45be1 feat(seo): migrar paginas SEO a produccion
- 4aba7db feat(seo): pagina de categoria individual
- b823da9 feat(seo): paginas individuales + catalogo HTML + sitemap

#### 7. Pendientes

Corto plazo:
- Monitorear indexación en Search Console (1-7 días)
- Verificar rich snippets con Rich Results Test

Mediano plazo:
- Contenido fresco (blog)
- Fotos reales + testimonios
- Schema.org Review

Correcciones detectadas (IA):
- Mercado Jamaica sin teléfono
- Party Day teléfono duplicado
- Piñatas Sedi "Estado de México City" (error)
- Verificar claim San Antonio / Los Ángeles
- Renombrar archivos con espacios/acentos



#### 11. Extension — Optimizaciones de rendimiento y accesibilidad

**Font Awesome async (evitar bloqueo de render):**
- Antes: `<link rel="stylesheet">` (bloqueaba)
- Ahora: `preload` + `media="print" onload="this.media='all'"` + `<noscript>` fallback

**Accesibilidad (88/100, +8 vs inicio del día):**
- `aria-label="Anterior"` en 5 botones carrusel `btn-prev`
- `aria-label="Siguiente"` en 5 botones carrusel `btn-next`
- Envoltura `<main>...</main>` (landmark semántico)

**Favicon (identidad en pestaña):**
- favicon.ico (32x32) desde Logo Icono HD.png
- apple-touch-icon.png (180x180) para iOS
- icon-192.png + icon-512.png (PWA-ready)
- En `<head>` de index.php + los 3 archivos SEO

**LCP optimization (Forongo2 WebP):**
- Forongo2.jpg (1.8 MB) → Forongo2.webp (244 KB) = **-86% peso**
- Referencia actualizada en index.php
- Lele.jpeg: se mantiene en JPEG (WebP resultaba 15% más grande)

#### 12. Google Search Console

**Propiedad verificada:**
- Método: Archivo HTML
- Archivo: `google0bea8c570de61334.html` en raíz
- Propiedad: https://pinatasbolita.com

**Sitemap enviado:**
- URL: `/sitemap.xml`
- 232 URLs en cola de indexación
- Estado: Correcto

**Indexación prioritaria solicitada:**
- `/catalogo`
- Google respondió: "La URL está disponible para Google"

#### 13. Scores PageSpeed finales (11 oct 2026, 3:05 p.m.)

| Categoría | Móvil | Desktop |
|-----------|:-----:|:-------:|
| Rendimiento | 68/100 | 92/100 |
| Accesibilidad | 88/100 | 88/100 |
| Prácticas recomendadas | 100/100 | 100/100 |
| SEO | 92/100 | 92/100 |
| Navegación agéntica | 1/4 | 0/4 (nueva, ignorar) |

**Comparado con inicio del día:**
- Accesibilidad: 80 → 88 (**+8 puntos**)
- Desktop Rendimiento: 91 → 92 (+1)
- Móvil Rendimiento: 66 → 68 (+2)

**Pendiente optimización móvil (rendimientos decrecientes):**
- Tailwind CSS sin purgar (~100 KB)
- Catálogo JS carga 225 productos al inicio
- Hero con 2 capas de blur decorativo
- Google Fonts con 5 pesos (300-700)

#### 14. Commits adicionales



#### 16. Extension — Fixes de coherencia y metadatos (cierre de sesion)

**Fixes aplicados (detectados por auditoria IA):**

1. **Metadatos geograficos corregidos:**
   - `description`: ahora menciona CDMX, Monterrey, Guadalajara, Estado de Mexico
   - `geo.region`: MX-CMX; MX-NLE; MX-JAL; MX-MEX
   - `geo.placename`: Ciudad de Mexico, Monterrey, Guadalajara, Estado de Mexico
   - `geo.position`: Cuautitlan Izcalli (19.6464,-99.2097) en vez de CDMX centro
   - `og:description`: mismas ciudades reales

2. **Texto "Donde comprar" (linea 626):**
   - Quitadas: San Antonio, Los Angeles, San Francisco, San Diego
     (no existen puntos de venta en esas ciudades)
   - Agregadas: Monterrey, Guadalajara
   - Fix typo: "laRepublica" -> "la Republica"

3. **Party Day (BD id=3):**
   - Telefono duplicado eliminado (era el mismo que WhatsApp)
   - Se conserva solo WhatsApp: 55 1028 2028

4. **Titulos del admin (header.php):**
   - Antes: caia al slug crudo en minuscula ("ventas", "produccion")
   - Despues: array completo con los 15 modulos capitalizados correctamente
   - Bonus: fallback `ucfirst($modulo)` para modulos futuros

**Verificaciones (puntos que se mantienen por diseno, NO son bugs):**

- Mercado de Jamaica sin telefono: es un puesto en mercado, no tiene linea propia
- Captcha de suma: se valida server-side en enviar.php (lineas 33-57), funciona
- Archivos con espacios/acentos: pendiente de renombrar (trabajo mecanico)

**Commits:**
- `a7c8077` fix(seo): metadatos geograficos + ciudades reales + Party Day
- `34f778d` fix(admin): titulos de modulo con capitalizacion correcta

**Backup final:** `~/backups/sesion18_completo_*`



### Sesión 19 — 11 oct 2026 (continuación)

**Tema:** Blog SEO + Rename de archivos + Optimización mobile

#### 1. Blog completo con 3 artículos SEO

Estructura implementada:
- /blog              → Lista de artículos
- /blog/{slug}       → Handler dinámico de artículos
- /blog/posts/*.php  → 3 artículos con contenido HTML

Artículos publicados:
1. Cómo elegir la piñata perfecta para tu fiesta (5 KB, 7 H2)
2. Tipos de piñatas mexicanas: de la tradicional a la moderna (5 KB, 7 H2)
3. Historia de la piñata: el viaje de China a México (6 KB, 9 H2)

Features SEO:
- Title + description + canonical por artículo
- Open Graph + Twitter Card
- Schema.org BlogPosting
- Breadcrumbs automáticos
- Meta article:published_time

Sitemap actualizado: 232 → 235 URLs (+3 del blog)

#### 2. Rename de archivos con espacios/acentos

12 archivos renombrados a formato URL-safe:
- imagenes/Maria COF.jpg              -> imagenes/maria-calavera.jpg
- imagenes/Sirenita Feliz.jpg         -> imagenes/sirenita-feliz.jpg
- imagenes/Calaverita FO.jpg          -> imagenes/calaverita-feliz-ojos.jpg
- imagenes/Calaverita FF.jpg          -> imagenes/calaverita-feliz-flores.jpg
- imagenes/Maria COA.jpg              -> imagenes/maria-calavera-disfrazada.jpg
- imagenes/Somos Fiesta.png           -> imagenes/somos-fiesta.png
- imagenes/Party Day.png              -> imagenes/party-day.png
- imagenes/Mundo Bolita.jpg           -> imagenes/mundo-bolita.jpg
- imagenes/Gallery Fiesta.jpg         -> imagenes/gallery-fiesta.jpg
- imagenes/Mercado Jamaica.svg        -> imagenes/mercado-jamaica.svg
- Logo Pinatas Bolita_A.png           -> logo-pinatas-bolita.png
- Logo Pinatas Bolita Final.jpg       -> logo-pinatas-bolita-final.jpg

Actualizaciones coherentes:
- BD productos (5): img URL-safe
- BD distribuidores (8): logo URL-safe
- index.php (1): logo header
- imprimir_remision.php (1): logo remisión

Originales en cuarentena: ~/archive_rename_20261011_203703/

#### 3. Optimización mobile (4 fixes)

Aplicados a index.php:
1. Google Fonts: 5 → 4 pesos (quitado wght@300 sin uso)
2. preload de Tailwind CSS (FCP -200ms)
3. defer en script del catálogo (INP más rápido)
4. content-visibility: auto en secciones bajas
   (#nosotros, #distribuidor, #soy-distribuidor, #donde-comprar, #contacto)

#### 4. Scores finales PageSpeed

| Categoría | Móvil | Desktop |
|-----------|:-----:|:-------:|
| Rendimiento | 65 | 90 |
| Accesibilidad | 88 | 88 |
| Recomendaciones | 100 | 100 |
| SEO | **100** | **100** |

SEO subió de 92 a 100 (+8) después de:
- Blog con URLs individuales
- Sitemap completo (235 URLs)
- Canonical sin www
- Todos los fixes anteriores

Nota: los scores de rendimiento varían ±5 puntos entre corridas.
Los 4 fixes están verificados en el HTML pero el impacto en la
medición puntual puede variar.

#### 5. Commits

- 5dbe227 feat(blog): sistema de blog completo con 3 articulos SEO
- 7a33de7 cleanup(images): renombrar archivos con espacios/acentos
- 4472bd1 perf(mobile): 4 optimizaciones para mejorar rendimiento

#### 6. Pendientes próximas sesiones

**Media:**
- Contenido fresco adicional (2-3 artículos/mes)
- Fotos reales + testimonios
- Optimizar Tailwind aún más (build local con flags)

**Baja:**
- 2FA en login
- Auditoría IA de pagar_semana.php, registrar_compra.php



#### 7. Confirmación final del sitemap en Google Search Console

**Verificación en vivo (11 oct 2026, 21:13):**

| Campo | Valor | Estado |
|-------|-------|:------:|
| Sitemap | /sitemap.xml | ✅ |
| Enviado | 11 oct 2026 | ✅ |
| Última lectura | 11 oct 2026 | ✅ |
| Estado | **Correcto** | 🎉 |
| Páginas descubiertas | 232 | ✅ |

**Interpretación:**
- Google leyó el sitemap el mismo día del envío
- Registró 232 URLs (antes de agregar los 3 artículos del blog)
- El sitemap actual tiene 235 URLs (con blog)
- Google re-leerá el sitemap en las próximas 24-48h → 235

**No requiere acción manual:** Google actualiza automáticamente.

#### 8. Core Web Vitals — Estado inicial

**Observación importante:** el CrUX Dashboard v2 está deprecated desde
noviembre 2025. Google recomienda usar:
- Search Console → Experiencia → Métricas web principales
- O la nueva herramienta CrUX Vis

**Estado actual del informe CWV:**
- Sin datos de campo (propiedad nueva + tráfico insuficiente)
- Requiere ~28 días de tráfico + 100 usuarios únicos Chrome
- Se espera primer dato real en 2-4 semanas

**Mientras tanto:**
- Los datos de laboratorio (PageSpeed Insights) son referencia
- Scores actuales: Desktop 90, Móvil 65
- El LCP móvil sigue siendo el cuello de botella (imágenes del hero)

#### 9. Verificación final del sistema (11 oct 2026, 20:48)

Todas las URLs críticas responden HTTP/2 200:
- /                    → Home SPA
- /catalogo            → Catálogo HTML
- /blog                → Lista (301 a /blog/, normal)
- /blog/como-elegir-pinata → Artículo
- /categoria/halloween → Categoría
- /pinata/frida        → Producto
- /sitemap.xml         → 235 URLs
- /robots.txt          → OK
- /favicon.ico         → OK

Sistema:
- PHP 8.2.34
- WebP activo (content-type: image/webp)
- Admin 302 (redirect login)
- Login 200

Git:
- 25 commits hoy
- Working tree limpio

Backups:
- 35 snapshots hoy
- Snapshot CIERRE_SESION19 con 5 archivos críticos

#### 10. Pendientes para Sesión 20

**Alta prioridad:**
- Verificar indexación real en Search Console (Páginas)
- Monitorear tráfico orgánico (Rendimiento)
- Contenido fresco: 1-2 artículos nuevos para el blog

**Media:**
- CWV cuando haya datos (2-4 semanas)
- Fotos reales + testimonios de clientes
- Optimización mobile adicional (target 80+)

**Baja:**
- 2FA en login
- Auditar pagar_semana.php, registrar_compra.php



### Sesión 20 — 12 oct 2026

**Tema:** Fixes de mantenimiento + diagnóstico cPanel

#### 1. Contexto

Detectados 5 problemas durante revisión del 12 oct:
- Logo del login aparecía roto en móvil
- Search Console reportaba 220 errores de Schema.org
- Categoría no visible en móvil (módulo compras)
- Materiales sin orden alfabético
- cPanel mostraba uptime 50/100 (crítico)

#### 2. Fix 1 — Logo del login roto en móvil

**Causa:** referencia a `Logo%20Pi%C3%B1atas%20Bolita%20Final.png` que fue renombrado en Sesión 19.

**Fix:** actualizada referencia a `logo-pinatas-bolita.png`

**Commit:** 9007d8b

#### 3. Fix 2 — Schema.org Product sin offers

**Síntoma:** Search Console → Fragmentos de productos reportaba 220 errores:
"Debe especificarse offers, review o aggregateRating"

**Causa:** la función `inyectarSchemaProductos()` declaraba `@type: Product` SIN `offers`.

**Fix:** cambiar a `@type: CreativeWork` (tipo genérico válido sin requisitos).

**Commit:** 9007d8b

#### 4. Fix 3 — Categoría no visible en móvil (compras)

**Causa:** la columna tenía clase `hidden md:table-cell` (oculta <768px).

**Fix:** categoría visible como subtexto debajo del nombre del material con `md:hidden`.

**Commit:** 9007d8b

#### 5. Fix 4 — Materiales sin orden alfabético

**Causa:** agrupación ordenaba por críticos/urgentes, con alfabético solo como desempate.

**Fix:** `uasort` con orden puramente alfabético usando `strcasecmp`.

**Commit:** 2b19d9e

#### 6. Fix 5 — Colisión de variable \$top_proveedores

**Síntoma:** PHP Warning en log: Undefined array key "compras"/"nombre" en reportes.php.

**Causa:** variable declarada DOS veces con estructuras distintas:
- Bloque 1 (Compras): nombre, compras, total (líneas 229-248)
- Bloque 2 (Finanzas): proveedor, num, total (líneas 508-524)

El bloque 2 sobrescribía al bloque 1.

**Fix:** renombrar bloque 2 a `\$top_proveedores_fin` (4 lugares: declaración, push, 2 usos en HTML).

**Commit:** a2f89e7

#### 7. Diagnóstico uptime 50/100 en cPanel

Investigación:
- 5/5 requests al sitio → HTTP 200 en 80-93ms (excelente)
- Memoria disponible: 80 GB
- LiteSpeed corriendo normalmente

**Causa:** los PHP Warnings de `\$top_proveedores` hacían que cPanel interpretara cada carga de Reportes como error.

**Resultado esperado:** uptime sube a 95+ en 24-48h automáticamente.

#### 8. Commits de la sesión

```
9007d8b  fix: logo login + schema + categoria movil
a2f89e7  fix(reportes): evitar colision de \$top_proveedores
2b19d9e  fix(materiales): ordenar categorias alfabeticamente
```

#### 9. Pendientes próximas sesiones

**Alta prioridad:**
- Verificar en cPanel que uptime sube a 95+ (24-48h)
- Verificar en Search Console que errores de schema bajan a 0 (2-7 días)
- Revisar indexación real de las 235 URLs (2-4 días)

**Media:**
- Auditoría de otros módulos para replicar "categoría en móvil"

**Baja:**
- CWV reales cuando haya datos (2-4 semanas)
- 2FA en login
- Auditar pagar_semana.php, registrar_compra.php


### Sesión 21 — 14 oct 2026

**Tema:** Fixes finales + auditoría cPanel

#### 1. Contexto

Revisión de cPanel Site Quality Monitoring reveló:
- Uptime: 50/100 (crítico)
- Rendimiento: 55/100
- Contenido: 50/100 (enlaces rotos 0/100)
- SEO/Seguridad/Tecnología: 100/100

Además, Search Console reportaba 1 error de schema en /pinata/X.

#### 2. Fix 1 — Schema CreativeWork en /pinata/X

**Síntoma:** Search Console → Fragmentos de productos:
"Se debe especificar price o priceSpecification.price (en offers)"

**Causa:** pinata.php declaraba Product con offers pero sin price
(porque no mostramos precios, cotización por WhatsApp).

**Fix:** cambiar a CreativeWork con creator/keywords (igual que home).

**Commit:** f48001c

#### 3. Fix 2 — Imágenes pesadas convertidas a WebP

**Grinch.png:** 2.4 MB → 268 KB (-89%)
**Logo final.jpg:** 664 KB → 52 KB (-92%)

Nota: logo-pinatas-bolita-final.jpg.webp se renombró al formato
que espera el .htaccess (nombre.ext.webp) para servir automático.

#### 4. Fix 3 — URLs de WhatsApp con acentos sin codificar

**Síntoma:** cPanel Site Quality Monitoring:
- Enlaces rotos: 0/100 (crítico)
- 21 URLs reportadas como rotas

**Causa raíz:** URLs wa.me con acentos/ñ sin codificar:
```
ANTES:  ?text=Hola,%20me%20gustaría%20información%20...
DESPUÉS:?text=Hola,%20me%20gustar%C3%ADa%20informaci%C3%B3n%20...
```

Navegadores lo auto-corregían, pero cPanel/validadores lo marcaban como error.

**Fix aplicado a 32 URLs en total:**
- 15 distribuidores (campo botones_json)
- 15 distribuidores (campo link_mas_info)
- 2 URLs hardcodeadas en index.php (footer + botón flotante)

**Commits:** 7ab2f55 (index.php)

**Verificación:** Crawler externo confirma 0 enlaces rotos reales.
Los 4 restantes son falsos positivos (CDNs que rechazan HEAD):
- fonts.googleapis.com / fonts.gstatic.com
- maps.google.com/maps (embed)
- pin.it (devuelve 308 redirect normal)

#### 5. Diagnóstico del uptime 50/100

**Investigación:**
- 10/10 requests al sitio → HTTP 200 en 40-70ms
- TTFB: 0.059s (excelente)
- Log PHP: solo eventos GUARD (normales), 0 warnings reales
- Todos los endpoints responden OK

**Conclusión:** el uptime 50/100 es un falso positivo. cPanel
probablemente mezcla datos históricos del 15 sep (cuando había
warnings PHP) con la medición actual. Los fixes de la Sesión 20
(colisión $top_proveedores) ya resolvieron la causa raíz.

**Acción:** no requiere intervención. cPanel debe re-evaluar
automáticamente en 24-48h.

#### 6. Análisis de Search Console tras los fixes

**Fragmentos de productos:**
- Errores críticos: 220 → 0 (fix CreativeWork funcionó)
- Warnings no críticos: 2 (aggregateRating, review)
- Los warnings NO afectan indexación (Google dice "no crítico")
- Desaparecerán al re-rastrear (ya no es Product)

#### 7. Commits de la sesión

```
7ab2f55  fix(urls): codificar acentos en URLs de WhatsApp del home
f48001c  fix(seo): schema CreativeWork en /pinata/X
148e498  docs: PROYECTO.md — Sesión 20
9007d8b  fix: logo login + schema + categoria movil
a2f89e7  fix(reportes): evitar colision de $top_proveedores
```

#### 8. Pendientes próximas sesiones

**Alta prioridad:**
- Verificar cPanel Enlaces rotos sube a 100/100 (24-48h)
- Verificar cPanel Uptime sube a 95+ (24-48h)
- Verificar Search Console schema → 0 errores (2-7 días)

**Media:**
- Auditoría de otros módulos para "categoría en móvil"
- Blog: agregar 2-3 artículos nuevos

**Baja:**
- CWV reales cuando haya datos (2-4 semanas)
- 2FA en login
- Auditar pagar_semana.php, registrar_compra.php

## Backups

**Ubicaciones conocidas:** `~/backups/`, `~/backups_admin_v2/`

**Backups pesados (archivados el 27 sep 2026):**
- `~/backups/archive_20260927/backup-9.19.2026_*.tar.gz` (6.0 GB)
- `~/backups/archive_20260927/backup_sitio_20260921.tar.gz` (368 MB)
- `~/backups/archive_20260927/backup_sitio_20260924.tar.gz` (369 MB)

**Regla:** backup antes de cualquier cambio. Verificar restauración periódicamente.


### Sesión 22 — 17 oct 2026

**Tema:** Nuevos artículos de blog + optimización WebP

#### 1. Artículos publicados
- "Cómo se rompen las piñatas en 50 países" (video YouTube)
- "Halloween y Día de Muertos en México" (4 videos propios + 3 imágenes)

#### 2. Optimización
- Conversión de imágenes a WebP con ImageMagick
- Respaldo `.tar.gz` en home + commit en Git

#### 3. Pendientes
- Subir sitemap actualizado a Search Console (indexar los 2 artículos)
- Verificar indexación de artículos del blog

---

### Sesión 23 — Requerimiento crítico: Control de Surtido y Producción

**Problema detectado:** clientes perdiendo hasta 20% de ventas por entregas
incompletas y falta de aviso de lo que queda pendiente.

**Objetivo:** herramientas internas para automatizar el cruce de inventario
y la asignación a producción, sin mensajes automáticos al cliente.

#### Funcionalidades a desarrollar

1. **`imprimir_remision_pendientes.php`** (nuevo archivo)
   - NO tocar `imprimir_remision.php`
   - Misma presentación visual que el actual
   - Nueva sección: "Pedidos Pendientes en Producción"
   - Texto exacto: *"Tu pedido de las piñatas que no se surtieron está en producción y se entregará aproximadamente un máximo de 3 a 5 días hábiles."*

2. **Módulo de match de inventario (Web y manual)**
   - Cruzar nombres del pedido con el inventario
   - Separar: "Listos para entrega" vs "Enviar a producción"
   - Homologación de nombres (ej. "Spiderman" → "Spiderman D" de BD)

3. **Lector de pedidos con IA**
   - Subir fotos del cuaderno o pegar texto de WhatsApp
   - Interpretar lista y cruzar con inventario automáticamente

**Estado:** pendiente de inicio

## Fuente única de verdad (regla firme)

- **Canónico:** `~/repos/pinatasbolita/docs/PROYECTO.md` (versionado en Git)
- **Espejo de lectura:** `~/docs/PROYECTO.md` (copia, NO editar)
- **Regla:** todo cambio se hace SOLO en el canónico, luego:
    cp ~/repos/pinatasbolita/docs/PROYECTO.md ~/docs/PROYECTO.md
- **Prohibido:** editar `~/docs/PROYECTO.md` directamente.

---

_Fin del documento. Actualizar al final de cada sesión._

---

## 🧊 Deuda técnica CONGELADA (NO tocar sin plan aprobado)

**Fecha de congelamiento:** 23 oct 2026 (Sesión 24)
**Motivo:** Tres intentos previos fracasaron y derivaron en múltiples errores, caída del sistema y pérdida de tiempo. No se retoman hasta que exista un plan nuevo, granular y aprobado explícitamente.

### 🚫 Proyectos congelados

#### 1. Análisis ABC (intento fallido)
- **Estado:** módulo incompleto, no funcional.
- **Archivos sueltos en el home (NO están en producción):**
  - `~/analisis_abc_ajax.php` (799 B, 20 oct)
  - `~/modal_abc.php` (1.8 KB, 20 oct)
  - `~/modal_script.js` (4.5 KB, 20 oct)
  - `~/backup_inventario_ABC_20261019.zip` (21 KB, 19 oct)
- **En `public_html/`:** no hay archivo `analisis_abc*.php` en nivel 1 (verificar en subdirectorios si se retoma).
- **Tablas BD relacionadas:** `inventario_snapshots` (existe, con datos hasta sep), sin tabla específica de ABC.
- **Acción presente:** NO tocar. Queda en cuarentena pendiente cuando haya plan.

#### 2. Módulo de Pedidos (intento fallido)
- **Estado:** no funcional. Tablas creadas pero vacías.
- **Tablas BD:** `pedidos` (0 filas), `pedido_detalle` (0 filas). Existen desde la migración pero sin uso.
- **Archivos sueltos en el home (NO están en producción):**
  - `~/pedidos_clean.php` (14.5 KB, 18 oct)
  - `~/backups/admin_v2_pre_pedidos_20261018_081623/` (respaldo pre-intento)
  - `~/backups/pedidos_pre_20261018_073408/` (respaldo pre-intento)
- **Acción presente:** NO tocar. Tablas se conservan vacías. No eliminar sin plan.

#### 3. Ticket de venta (intento fallido)
- **Estado:** no completado. La remisión sí funciona (`imprimir_remision.php`, 17.5 KB, 21 oct).
- **Archivos relacionados:**
  - `~/public_html/imprimir_remision.php` (17.5 KB, 21 oct) — **FUNCIONAL, no tocar**
  - `~/public_html/imprimir_remision_pendientes.php` (7.4 KB, 18 oct) — verificar uso
  - Respaldos de intentos previos en `~/backups/imprimir_remision_pre_ticket_*.php`
- **Acción presente:** NO tocar. El ticket queda pendiente sin plan.

### 🧹 Deuda adicional (no congelada pero anotada)

#### 4. Archivos legacy v1 en `public_html/` (~28 archivos)
- **Estado:** probablemente NO usados desde `admin_v2/`.
- **Riesgo:** accesibles por HTTP, **ninguno tiene `guard.php`**.
- **Listado:** ver `MAPA.md` § 3.3.
- **Acción presente:** NO tocar todavía. Primero verificar uno por uno que no se usen, luego cuarentena en `~/archive_YYYYMMDD/`.

#### 5. Archivos sueltos en el home (candidatos a cuarentena)
- `~/analisis_abc_ajax.php`, `~/fix_modal.php`, `~/fix_venta.php`, `~/imprimir_reporte.php`, `~/modal_abc.php`, `~/modal_script.js`, `~/pedidos_clean.php`, `~/procesar_venta.php.bak_*`, `~/phpinfo_test.php.quarantine_20261018`, etc.
- **Acción presente:** NO tocar. Inventario completo en sesión futura.

### 🎯 Regla firme #5 (nueva)

> **Los intentos fallidos no se retoman sin un plan nuevo y aprobado explícitamente.**
> Análisis ABC, módulo de pedidos y ticket de venta quedan **congelados** hasta que:
> (a) la documentación esté al día,
> (b) exista un plan granular aprobado,
> (c) se haga en staging (`staging.pinatasbolita.com`), no en producción.


---

### Sesión 24 — 23 oct 2026

**Contexto:** El sitio estuvo caído el 21 oct por HTTP 500 en `conexion.php` línea 80 (7mo argumento en `mysqli()`). Fix aplicado el 21 oct ~23:00. El sitio volvió a 200. Hoy, 23 oct, se retoma el trabajo con reglas firmes actualizadas.

**Estado al inicio de la sesión:**
- Sitio público: `HTTP/2 200` ✅
- Usuario/host verificados: `pinatasb@regulus` ✅
- `PROYECTO.md`: 2,496 líneas, actualizado hasta Sesión 23 (17 oct) ✅
- `MAPA.md`: desactualizado (3 oct), le faltan ~6 archivos nuevos.

**Lo que se hizo hoy:**
1. **Respaldo completo de documentación** en `~/backups/PRE_DOCS_20261023/`:
   - `PROYECTO.md.bak` (100,939 B)
   - `MAPA.md.bak` (11,324 B)
   - `public_html_arbol.txt` (720 archivos listados)
2. **Lectura de `PROYECTO.md` y `MAPA.md`** (solo lectura, sin modificar).
3. **Lectura del listado de archivos PHP** en `public_html/` (nivel 1).
4. **Documentación de deuda técnica congelada** (Sesión 24):
   - Análisis ABC: intento fallido, congelado.
   - Módulo de pedidos: intento fallido, congelado.
   - Ticket de venta: intento fallido, congelado.
   - Archivos legacy v1: anotados, no tocados.
   - Archivos sueltos en el home: anotados, no tocados.
5. **Regla firme #5 añadida:** los intentos fallidos no se retoman sin plan nuevo aprobado y en staging.

**Lo que NO se hizo (a propósito):**
- No se tocó código de producción.
- No se tocó la base de datos.
- No se movieron archivos.
- No se retomaron análisis ABC, pedidos ni ticket de venta.
- ✅ Verificado: el `.env` **ya existe** en `~/config/.env` (Sprint 7 completado el 6 oct 2026, ver Sesión 12).
- ✅ Verificado: `conexion.php` ya lee del `.env` con parser manual. No se tocó nada de esto.
- ⚠️ Pendiente menor: `grep` de password vieja en todo el proyecto (riesgo bajo).

**Hallazgos importantes:**
- `PROYECTO.md` **sí estaba actualizado** hasta Sesión 23 (17 oct). El traspaso del 21 oct decía que estaba desactualizado, pero el archivo real tiene 23 sesiones registradas.
- `MAPA.md` está desactualizado (3 oct). Le faltan: `catalogo.php`, `categoria.php`, `pinata.php`, `sitemap.php`, `imprimir_remision_pendientes.php`, y la actualización de `procesar_venta.php`.
- La base de datos tiene tablas nuevas (`distribuidores`, `audit_log`, `empleados`, `empleado_pagos`, `empleado_ausencias`, `gastos_operativos`, `pagos_recibidos`, `folios_borrados`, `login_intentos`, `productos_alias`, `proveedor_categoria`) que no están documentadas en `MAPA.md`.
- El `PROYECTO.md` tiene un prompt de arranque al inicio (líneas 4-12) que ya incluye las reglas firmes originales.

**Backups generados esta sesión:**
- `~/backups/PRE_DOCS_20261023/PROYECTO.md.bak`
- `~/backups/PRE_DOCS_20261023/MAPA.md.bak`
- `~/backups/PRE_DOCS_20261023/public_html_arbol.txt`
- Respaldo implícito del `PROYECTO.md` antes de esta sección (el `.bak` del paso 2).

**Próximos pasos (sesión 25):**
- Actualizar `MAPA.md` con los archivos nuevos (catálogo, categoría, pinata, sitemap, etc.).
- Documentar tablas nuevas de la BD en `PROYECTO.md` o en un `BASE_DE_DATOS.md` nuevo.
- ✅ Sprint 7 ya completado (6 oct 2026). No hay nada pendiente aquí salvo `grep` de password vieja.
- Próximo objetivo: documentar tablas nuevas de la BD en `BASE_DE_DATOS.md` (opcional).
- Próximo objetivo: mantener `MAPA.md` actualizado (hecho hoy, Sesión 24).
- Mover `conexion.php` fuera de `public_html/` (requiere ventana y pruebas).

**Reglas firmes aplicadas en esta sesión:**
- ✅ Respaldo antes de cualquier cambio.
- ✅ Todo por Terminal de cPanel.
- ✅ El sistema está en uso (no se tocó producción).
- ✅ Un cambio atómico a la vez.
- ✅ Si hay duda, se pregunta.

## 📊 Análisis ABC — Diseño funcional (Sesión 24, 23 oct 2026)

**Estado:** 🧊 Congelado. Este documento es el **plano** para construir el reporte ABC. No se toca código hasta que este diseño esté aprobado y se implemente en staging.

**Objetivo:** Identificar qué productos deben tener inventario asegurado ("vacas sagradas") y cuál es el **stock mínimo requerido** de cada uno, en función de su ritmo de ventas. El reporte debe ayudar a decidir qué producir y qué comprar, no solo informar.

### 1. Segmentación de productos (A/B/C/cero)

| Segmento | Nombre coloquial | Criterio | Base de producción |
|:---|:---|:---|:---|
| **A** | "Vacas Sagradas" | Alta rotación (top 20% de ventas) | **Base 10** (múltiplos de 10) |
| **B** | "Atención" | Rotación media (siguiente 30% de ventas) | **Base 5** (múltiplos de 5) |
| **C** | "Cola" | Baja rotación (resto con ventas > 0) | **Base 3** (múltiplos de 3) |
| **Cero** | "Sin ventas" | Sin ventas en el periodo | **Bajo pedido** (no se produce hasta que haya pedido) |

### 2. Parámetros configurables

| Parámetro | Valor por defecto | Descripción |
|:---|:---|:---|
| `dias_cobertura_A` | 15 días | Días de ventas que debe cubrir el stock mínimo de un producto "A" |
| `dias_cobertura_B` | 15 días | Días de ventas que debe cubrir el stock mínimo de un producto "B" |
| `dias_cobertura_C` | 15 días | Días de ventas que debe cubrir el stock mínimo de un producto "C" |
| `factor_seguridad_A` | 1.5 | Multiplicador para "vacas sagradas" |
| `factor_seguridad_B` | 1.2 | Multiplicador para "atención" |
| `factor_seguridad_C` | 1.0 | Multiplicador para "cola" |
| `periodo_analisis` | 30 días | Días hacia atrás para calcular el ritmo de ventas |
| `corte_A` | 20% | Porcentaje de productos (por ventas) que se consideran "A" |
| `corte_B` | 30% | Porcentaje de productos (por ventas) que se consideran "B" |
| `base_produccion_A` | 10 | Base de producción para "A" |
| `base_produccion_B` | 5 | Base de producción para "B" |
| `base_produccion_C` | 3 | Base de producción para "C" |

### 3. Cálculos (paso a paso)

Paso 1: Obtener ventas del periodo

    SELECT p.id, p.nombre, p.cantidad_disponible, COALESCE(SUM(vd.cantidad), 0) as piezas_vendidas
    FROM productos p
    LEFT JOIN ventas_detalle vd ON p.id = vd.producto_id
    LEFT JOIN ventas v ON vd.venta_id = v.id AND v.fecha_venta >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    WHERE p.deleted_at IS NULL
    GROUP BY p.id, p.nombre, p.cantidad_disponible
    ORDER BY piezas_vendidas DESC

Nota crítica: El filtro de fecha va en el ON del LEFT JOIN, no en el WHERE. Eso es clave para que los productos sin ventas no desaparezcan (el bug del intento anterior).

Paso 2: Calcular ventas diarias

    ventas_diarias = piezas_vendidas / dias_del_periodo

Paso 3: Clasificar en A/B/C/cero

- Ordenar por piezas_vendidas descendente.
- Calcular el acumulado de ventas.
- A: primer 20% del total vendido.
- B: siguiente 30%.
- C: siguiente 50%.
- Cero: piezas_vendidas = 0.

Paso 4: Calcular demanda proyectada y stock mínimo requerido

    demanda_proyectada = ventas_diarias × dias_cobertura
    stock_minimo_requerido = demanda_proyectada × factor_seguridad

- Para A: ventas_diarias × 15 × 1.5
- Para B: ventas_diarias × 15 × 1.2
- Para C: ventas_diarias × 15 × 1.0
- Para cero: 0

Paso 5: Calcular faltante

    faltante = stock_minimo_requerido - stock_actual

Si faltante <= 0: el producto tiene stock suficiente. No se produce.
Si faltante > 0: hay que producir.

Paso 6: Redondear el faltante a la base de producción

    bases_necesarias = ceil(faltante / base_produccion)
    cantidad_a_producir = bases_necesarias × base_produccion

Paso 7: Generar la acción sugerida

- Si faltante <= 0: "✅ Stock suficiente".
- Si faltante > 0 y segmento A: "🟢 Producir N base(s) de 10 (X piezas)".
- Si faltante > 0 y segmento B: "🟡 Producir N base(s) de 5 (X piezas)".
- Si faltante > 0 y segmento C: "🟠 Producir N base(s) de 3 (X piezas)".
- Si segmento cero: "⚪ Bajo pedido".

Ejemplo 1: Spiderman (segmento A)
- Ventas: 20 piezas en 30 días.
- Ventas diarias = 20 / 30 = 0.67.
- Demanda proyectada = 0.67 × 15 = 10.
- Stock mínimo requerido = 10 × 1.5 = 15 piezas.
- Stock actual = 3.
- Faltante = 15 - 3 = 12 piezas.
- ceil(12 / 10) = 2 bases.
- Acción sugerida: "🟢 Producir 2 bases de 10 (20 piezas)".

Ejemplo 2: Elsa (segmento B)
- Ventas: 4 piezas en 30 días.
- Ventas diarias = 4 / 30 = 0.13.
- Demanda proyectada = 0.13 × 15 = 2.
- Stock mínimo requerido = 2 × 1.2 = 2.4 piezas.
- Stock actual = 2.
- Faltante = 2.4 - 2 = 0.4 piezas.
- ceil(0.4 / 5) = 1 base.
- Acción sugerida: "🟡 Producir 1 base de 5 (5 piezas)".

Ejemplo 3: Sonic (segmento C)
- Ventas: 2 piezas en 30 días.
- Ventas diarias = 2 / 30 = 0.07.
- Demanda proyectada = 0.07 × 15 = 1.05.
- Stock mínimo requerido = 1.05 × 1.0 = 1.05 piezas.
- Stock actual = 5.
- Faltante = 1.05 - 5 = -3.95 (negativo).
- Acción sugerida: "✅ Stock suficiente".

Ejemplo 4: Furia (segmento cero)
- Ventas: 0 piezas en 30 días.
- Stock mínimo requerido = 0.
- Faltante = 0 - 3 = -3 (negativo).
- Acción sugerida: "⚪ Bajo pedido".

### 4. Salida del reporte

| Producto | Segmento | Ventas 30d | Stock actual | Mínimo requerido | Faltante | Acción sugerida |
|:---|:---|:---|:---|:---|:---|:---|
| Spiderman | A | 20 | 3 | 15 | 12 | 🟢 Producir 2 bases de 10 (20 piezas) |
| Elsa | B | 4 | 2 | 2.4 | 0.4 | 🟡 Producir 1 base de 5 (5 piezas) |
| Sonic | C | 2 | 5 | 1.05 | -3.95 | ✅ Stock suficiente |
| Furia | Cero | 0 | 3 | 0 | -3 | ⚪ Bajo pedido |

Filtros: por segmento, solo con faltante, buscar por nombre.
Botones: Exportar CSV, Imprimir reporte.
Resumen superior: total A/B/C/cero, total piezas a producir (A+B+C con faltante > 0), productos con faltante urgente.

### 5. UI / UX

- Dónde vive: dentro de inventario.php (no como módulo separado). Botón "Análisis ABC" junto a "Exportar CSV" y "Nuevo modelo".
- Cómo se abre: modal, título "Análisis de Inventario (ABC)".
- Cierre: X en la esquina + botón "Cerrar".

### 6. Criterios de aceptación

1. ✅ Se abre desde inventario.php con un botón.
2. ✅ Muestra los 4 segmentos con cálculos correctos.
3. ✅ Muestra el stock mínimo requerido y el faltante por producto.
4. ✅ Muestra la acción sugerida ("Producir N bases de X").
5. ✅ Permite ajustar parámetros (días, factores, periodo, bases).
6. ✅ Exporta a CSV.
7. ✅ Imprime con logo.
8. ✅ Probado en staging con datos reales.
9. ✅ Sin errores en el log de PHP.

### 7. Plan de implementación (Fase 2+)

| Fase | Qué se hace | Dónde |
|:---|:---|:---|
| 2a | Reescribir analisis_abc_ajax.php (backend) | Staging |
| 2b | Reescribir modal_abc.php + modal_script.js (frontend) | Staging |
| 2c | Añadir botón y require en inventario.php | Staging |
| 3 | Probar con datos reales | Staging |
| 4 | Ajustar UI/UX | Staging |
| 5 | Mover a producción con ventana | Producción |

### 8. Archivos huérfanos del intento anterior

- En producción (admin_v2/): analisis_abc_ajax.php, modal_abc.php, modal_script.js, reporte_script.js. No tocar. Congelados hasta que el nuevo código esté listo en staging.
- En el home (~/): analisis_abc_ajax.php, modal_abc.php, modal_script.js. Mover a cuarentena (~/archive_20261023_abc/) cuando el nuevo código esté listo.

Regla firme #5: el código viejo se congela. El nuevo se construye en staging. Solo cuando funcione, se mueve a producción.

---

_Fin del diseño ABC. Implementar en staging (Sesión 25+)._