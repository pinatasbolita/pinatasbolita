# Mapa del Sistema — Piñatas Bolita
_Última actualización: 3 oct 2026_
_Documento complementario a `PROYECTO.md`. Enfocado en "dónde vive cada cosa"._

## 1. Vista rápida — dónde está cada cosa

| Área | Ruta | Contenido | Tamaño |
|---|---|---|---|
| Sitio público (raíz) | `~/public_html/` | Homepage + login + endpoints legacy v1 | ~48 MB |
| Panel admin v2 | `~/public_html/admin_v2/` | 11 módulos + includes + endpoints | ~932 KB |
| CSS compilado | `~/public_html/css/` | `tailwind.css` (build local) | ~224 KB |
| Imágenes | `~/public_html/imagenes/` | 281 archivos de producto | ~44 MB |
| Documentación | `~/docs/` | `PROYECTO.md` (maestro) + backups | ~104 KB |
| Repositorio Git | `~/repos/pinatasbolita/` | Espejo parcial de código + docs | ~4.6 MB |
| Backups | `~/backups/` | Pesados + pre-sesión + SQL dumps | ~6.7 GB |
| Cuarentenas | `~/archive_YYYYMMDD/` | Cosas sacadas de producción | variable |
| Legacy (NO expuesto) | `~/pinatasbolita.com/` | WordPress 2019-2021 abandonado | ~50 MB |

## 2. Dominio y URL pública

- **Dominio:** `www.pinatasbolita.com` (canonical: `pinatasbolita.com`)
- **DocumentRoot:** `~/public_html/`
- **Login admin:** `https://www.pinatasbolita.com/login_admin.php`
- **Panel admin v2:** `https://www.pinatasbolita.com/admin_v2/?modulo=<X>`
- **Sitio público:** `https://www.pinatasbolita.com/`

---

## 3. Sitio público — raíz (`~/public_html/`)

### 3.1 Core activo (usado en producción)

| Archivo | Tamaño | Función |
|---|---|---|
| `index.php` | 101 KB | Homepage one-pager del sitio + CAPTCHA de contacto |
| `login_admin.php` | 8.7 KB | Formulario de login al admin v2 |
| `enviar.php` | 4.5 KB | Endpoint POST de contacto/distribuidores + valida CAPTCHA |
| `conexion.php` | 1 KB | Conexión MySQL (env-ready, ver Sprint 7 en PROYECTO.md) |

### 3.2 Endpoints AJAX/CSV consumidos por admin_v2

| Archivo | Función |
|---|---|
| `buscar_global.php` | Búsqueda global (filtrada por rol desde Sprint 3) |
| `_schema2.php` | ¿? (verificar uso) |

### 3.3 Archivos legacy v1 (probablemente NO usados)

Estos archivos son del admin clásico v1. **Ninguno está incluido desde admin_v2.** Verificar antes de mover a cuarentena.

| Archivo | Tamaño | Función probable |
|---|---|---|
| `admin_inventario.php` | 137 KB | Admin de inventario v1 |
| `asignar_produccion.php` | 63 KB | Asignación de producción v1 |
| `auditoria_visor.php` | 20 KB | Visor de auditoría v1 |
| `imprimir_remision.php` | 11 KB | Impresión de remisión |
| `guardar_empleado.php` | 11 KB | Guardar empleados |
| `reporte_tareas_produccion.php` | 13 KB | Reporte de tareas v1 |
| `guardar_producto.php` | 7.7 KB | Guardar productos |
| `modificar_producto_folio.php` | 6.5 KB | Modificar folio |
| `reporte_stock_disponible.php` | 6.4 KB | Reporte stock disponible |
| `agregar_producto_folio.php` | 6.2 KB | Agregar producto a folio |
| `procesar_venta.php` | 5.8 KB | Procesar venta |
| `reporte_compras_urgentes.php` | 5.7 KB | Reporte de compras urgentes |
| `actualizacion_flash_stock.php` | 5.6 KB | Actualización flash de stock |
| `reporte_stock_critico.php` | 5.4 KB | Reporte stock crítico |
| `guardar_cliente.php` | 5.4 KB | Guardar cliente |
| `reporte_stock_cero.php` | 5.3 KB | Reporte stock cero |
| `guardar_material.php` | 5.2 KB | Guardar material |
| `agregar_multiples_folio.php` | 5 KB | Agregar múltiples a folio |
| `eliminar_folio.php` | 4.5 KB | Eliminar folio |
| `actualizar_precio_venta.php` | 4.3 KB | Actualizar precio |
| `guardar_usuario.php` | 3.8 KB | Guardar usuario |
| `auditoria.php` | 2.8 KB | Auditoría v1 |
| `actualizar_stock_producto.php` | 2.4 KB | Actualizar stock |
| `actualizar_bajo_pedido.php` | 2.3 KB | Cambio bajo pedido |
| `registrar_inventario_diario.php` | 3.4 KB | Inventario diario |
| `reporte_asignacion.php` | 10 KB | Reporte asignación |
| `exportar_excel.php` | 722 B | Exportar a Excel |

**Nota:** Estos archivos son accesibles por HTTP. Ninguno tiene `guard.php`. Verificarlos individualmente antes de cuarentena (Sprint 6.2 futuro).


---

## 4. Panel admin v2 (`~/public_html/admin_v2/`)

### 4.1 Front controller y enrutamiento

| Archivo | Función |
|---|---|
| `index.php` | Router por `?modulo=<X>`; verifica sesión, carga header + módulo + footer |

### 4.2 Includes (compartidos por todos los módulos)

| Archivo | Función |
|---|---|
| `includes/guard.php` | Session start + verificación de rol + `require_once conexion.php` |
| `includes/roles.php` | **Fuente única de verdad** de la matriz rol → módulos |
| `includes/header.php` | Layout: menú lateral, logo, nombre de usuario, breadcrumbs |
| `includes/footer.php` | JS UX: CMDK (Ctrl+K), preservar scroll, reloj, tachecito |

### 4.3 Módulos vista (12)

| Módulo | Tamaño | Roles permitidos |
|---|---|---|
| `ventas.php` | 1230 líneas | superadmin, admin |
| `inventario.php` | 712 líneas | superadmin, admin, inventario |
| `materiales.php` | 1115 líneas | superadmin, admin, inventario |
| `produccion.php` | 1330 líneas | superadmin, admin, armador |
| `clientes.php` | 572 líneas | superadmin, admin |
| `pagos_clientes.php` | 605 líneas | superadmin, admin |
| `empleados.php` | 1175 líneas | superadmin |
| `reportes.php` | 1232 líneas | superadmin, admin, inventario |
| `compras.php` | 473 líneas | superadmin, admin |
| `gastos_operativos.php` | 532 líneas | superadmin, admin |
| `auditoria.php` | 514 líneas | superadmin |
| `configuracion.php` | 1442 líneas | superadmin |

### 4.4 Endpoints AJAX/POST/CSV

Todos incluyen `guard.php` (401 JSON si no hay sesión).

**Endpoints de ventas:**
| Archivo | Función |
|---|---|
| `venta_detalle.php` | Detalle de una venta |
| `guardar_categoria.php` | Guardar categoría de producto |
| `guardar_categoria_producto.php` | Guardar asociación producto ↔ categoría |

**Endpoints de producción:**
| Archivo | Función |
|---|---|
| `produccion_acciones.php` | Acciones sobre tareas (crear, completar, cancelar) |
| `reasignar_produccion.php` | Reasignación masiva de tareas entre armadores |
| `guardar_produccion.php` | Crear tarea de producción |

**Endpoints de compras/materiales:**
| Archivo | Función |
|---|---|
| `registrar_compra.php` | Registrar compra de material |
| `toggle_material.php` | Toggle rápido `comprar` / `urgente` |
| `guardar_proveedor.php` | Guardar proveedor |

**Endpoints de empleados:**
| Archivo | Función |
|---|---|
| `historial_pagos.php` | Historial de pagos por empleado |
| `pagar_semana.php` | Registrar pago semanal |

**Endpoints de usuarios:**
| Archivo | Función |
|---|---|
| `guardar_usuario_admin.php` | Guardar usuario del panel |
| `listar_armadores_activos.php` | Listar armadores con sesión activa |

**Endpoints auxiliares (dropdowns):**
| Archivo | Función |
|---|---|
| `listar_categorias.php` | Listar categorías de productos |
| `listar_proveedores.php` | Listar proveedores |

**Endpoints de auditoría:**
| Archivo | Función |
|---|---|
| `auditoria_detalle.php` | Detalle de un registro del audit_log |

**Endpoints de exportación:**
| Archivo | Función |
|---|---|
| `exportar_ventas_csv.php` | CSV de ventas |
| `exportar_inventario_csv.php` | CSV de inventario |
| `exportar_compras_csv.php` | CSV de compras |

**Reportes imprimibles (abren en ventana nueva):**
| Archivo | Función |
|---|---|
| `reporte_critico_print.php` | Reporte stock crítico 0-2 (Sesión 3) |
| `reporte_materiales_print.php` | Reporte materiales para comprar (Sesión 3) |

### 4.5 Assets

| Ruta | Contenido |
|---|---|
| `assets/css/admin.css` | CSS propio del admin (complementa Tailwind) |


---

## 5. Documentación (`~/docs/`)

| Archivo | Tamaño | Función |
|---|---|---|
| `PROYECTO.md` | ~14 KB | **Documento maestro** del proyecto. Reglas, sprints, historial de sesiones |
| `MAPA.md` | este archivo | Mapa de dónde vive cada cosa (complementario) |
| `PROYECTO.md.bak_s1..s5` | ~6 KB c/u | Versiones históricas por sprint (27 sep) |
| `PROYECTO.md.bak_pre_sesion4_*` | 9.4 KB | Snapshot antes de Sesión 4 (29 sep 08:14) |
| `PROYECTO.md.bak_pre_cierre_s4_*` | 12.4 KB | Snapshot antes de cerrar Sesión 4 (29 sep 19:38) |
| `PROYECTO.md.bak_pre_imagen_*` | 14.1 KB | Snapshot antes de comprimir imagen (29 sep 21:23) |

**Sincronización:** `~/docs/PROYECTO.md` es el canónico. Se copia a `~/repos/pinatasbolita/docs/PROYECTO.md` tras cada edición.

---

## 6. Repositorio Git (`~/repos/pinatasbolita/`)

**Estado:** repo parcial. **NO es espejo completo de producción.**




**Lo que NO versiona:**
- `index.php`, `login_admin.php`, `enviar.php` de la raíz
- Los ~30 archivos legacy v1 en la raíz
- `imagenes/` (44 MB, excluido por `.gitignore`)
- `conexion.php` (excluido por `.gitignore` — credenciales)

**Último commit conocido:** `35fb10a` (29 sep 2026)


---

## 7. Backups (`~/backups/`)

### 7.1 Backups pesados (archivados)

| Archivo | Tamaño |
|---|---|
| `archive_20260927/backup-9.19.2026_*.tar.gz` | 6.0 GB |
| `archive_20260927/backup_sitio_20260921.tar.gz` | 368 MB |
| `archive_20260927/backup_sitio_20260924.tar.gz` | 369 MB |

### 7.2 Backups pre-sesión / por área

| Directorio | Contenido | Fecha |
|---|---|---|
| `admin_v2_pre_sprint1_20260927_125822/` | admin_v2 antes de Sprint 1 | 27 sep |
| `admin_v2_pre_sesion4_20260929_191126/` | admin_v2 antes de Sesión 4 | 29 sep |
| `captcha_hardening_20260929_210930/` | index.php + enviar.php pre-hardening | 29 sep |
| `imagenes_pre_optimizacion/` | Caracteristicas.png original (636 KB) | 29 sep |
| `index_pre_caracteristicas_20260929_202543/` | index.php pre-sección Características | 29 sep |
| `proyecto_md_pre_sesion4_20260929_193246/` | PROYECTO.md pre-Sesión 4 | 29 sep |
| `docs_pre_mapa_20261003_083533/` | PROYECTO.md pre-MAPA | 3 oct |
| `pre_sprint7_20260928_214115/` | tar del sitio + dump fallido (0 bytes) | 28 sep |

### 7.3 SQL dumps sueltos

- `bd_bolita_20260925_214556.sql` (309 KB)
- `productos_bak_20260926_*.sql` (3 archivos)

**Regla:** backup antes de cualquier cambio. Verificar restauración periódicamente.


---

## 8. Cuarentenas (`~/archive_*/`)

| Directorio | Contenido |
|---|---|
| `~/archive_20260927/` | Basura shell + `.bak_*` de admin_v2 y public_html (Sesión 5) |
| `~/archive_20260927/Respaldo_wordpress_20260927/` | WordPress legacy (446 MB) |
| `~/archive_20260929_191646/admin_v2_baks/` | 42 `.bak_*` vivos en admin_v2 (Sesión 4, Sprint 6.1) |


---

## 9. Legacy / inactivo

### 9.1 WordPress 2019-2021 — `~/pinatasbolita.com/`

- **Origen:** migración desde `home2/cavasoci/pinatasbolita.com` (otro hosting)
- **Fecha de migración:** 26 sep 2026
- **Estado:** abandonado, NO accesible por HTTP (verificado 3 oct 2026)
- **Riesgo:** ninguno activo. Anotado para cuarentena futura (~50 MB)
- **Contenido:** `wp-admin/`, `wp-content/`, `wp-includes/`, `wp-config.php`, `xmlrpc.php`

### 9.2 Otros `.htaccess` residuales

- `~/pinatasbolita.com/.htaccess` (legacy, no expuesto)
- `~/.trash/homedir/kigu.mx/.htaccess` (papelera, dominio viejo)
- `~/.trash/homedir/pinatasbolita.com/.htaccess` (papelera, WP legacy)

### 9.3 `.htaccess` raíz `public_html/`

Contiene bloques legacy WP + LiteSpeed + PHP handler. Anotado para limpieza en Sesión 4 pendiente.

---

_Fin del MAPA.md. Actualizar cuando cambie la estructura del sistema._

