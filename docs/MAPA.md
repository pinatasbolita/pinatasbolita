# Mapa del Sistema — Piñatas Bolita
_Última actualización: 23 oct 2026 (Sesión 24)_
_Documento complementario a `PROYECTO.md`. Enfocado en "dónde vive cada cosa"._

## 1. Vista rápida — dónde está cada cosa

| Área | Ruta | Contenido | Tamaño aprox. |
|---|---|---|---|
| Sitio público (raíz) | `~/public_html/` | Homepage + catálogo + login + endpoints legacy v1 | ~48 MB |
| Panel admin v2 | `~/public_html/admin_v2/` | 14 módulos vista + includes + endpoints | ~950 KB |
| CSS compilado | `~/public_html/css/` | `tailwind.css` (build local) | ~224 KB |
| Imágenes | `~/public_html/imagenes/` | 281 archivos de producto | ~44 MB |
| Blog | `~/public_html/blog/` | Blog público (11 oct 2026) | variable |
| Documentación | `~/docs/` | `PROYECTO.md` (maestro) + `MAPA.md` + backups | ~130 KB |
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
- **Staging:** `https://staging.pinatasbolita.com/` (directorio `~/staging.pinatasbolita.com/`)

---

## 3. Sitio público — raíz (`~/public_html/`)

### 3.1 Core activo (usado en producción)

| Archivo | Tamaño | Función |
|---|---|---|
| `index.php` | 84 KB | Homepage one-pager + CAPTCHA de contacto |
| `login_admin.php` | 10.7 KB | Formulario de login al admin v2 |
| `enviar.php` | 4.5 KB | Endpoint POST de contacto/distribuidores + valida CAPTCHA |
| `conexion.php` | 3.4 KB | Conexión MySQL (env-ready, ver Sprint 7 en PROYECTO.md) |

### 3.2 Catálogo público (nuevo, 11-13 oct 2026)

| Archivo | Fecha | Función |
|---|---|---|
| `catalogo.php` | 11 oct | Catálogo público de productos |
| `categoria.php` | 11 oct | Vista de productos por categoría |
| `pinata.php` | 13 oct | Detalle público de una piñata |
| `sitemap.php` | 11 oct | Sitemap XML para SEO |
| `blog/` (directorio) | 11 oct | Blog público del sitio |

### 3.3 Endpoints AJAX/CSV consumidos por admin_v2

| Archivo | Función |
|---|---|
| `buscar_global.php` | Búsqueda global (filtrada por rol desde Sprint 3) |
| `imprimir_remision.php` | Impresión de remisión (FUNCIONAL, 21 oct) |
| `imprimir_remision_pendientes.php` | Remisión de pedidos pendientes (18 oct) |
| `procesar_venta.php` | Procesamiento de venta (actualizado 18 oct) |
| `guardar_pedido_ajax.php` | Guarda pedido nuevo (texto/PDF/imagen) — 24 oct |
| `traductor_pedidos_ajax.php` | Traduce texto WhatsApp → productos detectados — 24 oct |
| `extraer_texto_pdf_ajax.php` | Extrae texto de PDF (smalot/pdfparser) — 24 oct |
| `detalle_pedido_ajax.php` | Devuelve detalle de un pedido (JSON) — 24 oct |
| `completar_pedido_ajax.php` | Marca pedido como completado (NO genera venta) — 24 oct |
| `consultar_pedidos_pendientes_ajax.php` | Lista pendientes de un cliente — 24 oct |
| `mandar_produccion_ajax.php` | Crea tarea en Kanban (redondeo base ABC) — 24 oct |
| `obtener_armadores_ajax.php` | Lista armadores activos (Miguel, Ariel) — 24 oct |

### 3.4 Archivos legacy v1 (probablemente NO usados)

Estos archivos son del admin clásico v1. **Ninguno está incluido desde admin_v2.** Verificar antes de mover a cuarentena.

Listado completo en: `~/backups/PRE_DOCS_20261023/public_html_arbol.txt` (720 archivos).

Archivos principales: `admin_inventario.php`, `asignar_produccion.php`, `auditoria_visor.php`, `guardar_empleado.php`, `reporte_tareas_produccion.php`, `guardar_producto.php`, `modificar_producto_folio.php`, `reporte_stock_disponible.php`, `agregar_producto_folio.php`, `reporte_compras_urgentes.php`, `actualizacion_flash_stock.php`, `reporte_stock_critico.php`, `guardar_cliente.php`, `reporte_stock_cero.php`, `guardar_material.php`, `agregar_multiples_folio.php`, `eliminar_folio.php`, `actualizar_precio_venta.php`, `guardar_usuario.php`, `auditoria.php`, `actualizar_stock_producto.php`, `actualizar_bajo_pedido.php`, `registrar_inventario_diario.php`, `reporte_asignacion.php`, `exportar_excel.php`.

**Nota:** Estos archivos son accesibles por HTTP. Ninguno tiene `guard.php`. Verificarlos individualmente antes de cuarentena.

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

### 4.3 Módulos vista activos en el menú (14)

| Módulo | Archivo | Fecha mod. | Roles permitidos |
|---|---|---|---|
| Inicio | `index.php` (vista) | 20 oct | superadmin, admin, inventario, armador |
| Ventas | `ventas.php` | 21 oct | superadmin, admin |
| Inventario | `inventario.php` | 20 oct | superadmin, admin, inventario |
| Materiales | `materiales.php` | 11 oct | superadmin, admin, inventario |
| Producción | `produccion.php` | 4 oct | superadmin, admin, armador |
| Clientes | `clientes.php` | 4 oct | superadmin, admin |
| Ingresos | `pagos_clientes.php` | 4 oct | superadmin, admin |

**Nota (25 oct 2026):** El módulo `Pedidos` está **en desarrollo**, oculto del menú (`header.php` con la línea comentada) hasta completar funcionalidad y pruebas. **NO publicar en producción todavía.** Para reactivar el enlace (solo cuando esté listo):
`['pedidos', 'Pedidos', 'fa-box-open', $roles_map['ventas']],`
| Empleados | `empleados.php` | 4 oct | superadmin |
| Reportes | `reportes.php` | 12 oct | superadmin, admin, inventario |
| Compras | `compras.php` | 12 oct | superadmin, admin |
| Gastos Op. | `gastos_operativos.php` | 4 oct | superadmin, admin |
| Auditoría | `auditoria.php` | 4 oct | superadmin |
| Configuración | `configuracion.php` | 4 oct | superadmin |
| Distribuidores | `distribuidores.php` | 10 oct | superadmin, admin |

### 4.4 Endpoints AJAX/POST/CSV

Todos incluyen `guard.php` (401 JSON si no hay sesión).

**Ventas:**
- `venta_detalle.php`, `guardar_categoria.php`, `guardar_categoria_producto.php`

**Producción:**
- `produccion_acciones.php`, `reasignar_produccion.php`, `guardar_produccion.php`

**Compras/Materiales:**
- `registrar_compra.php`, `editar_compra.php`, `eliminar_compra.php`
- `toggle_material.php`, `eliminar_material.php`
- `guardar_proveedor.php`

**Empleados:**
- `historial_pagos.php`, `pagar_semana.php`
- `editar_pago_empleado.php`, `eliminar_pago_empleado.php`
- `guardar_ausencia.php`, `eliminar_ausencia.php`, `historial_ausencias.php`

**Usuarios:**
- `guardar_usuario_admin.php`, `listar_armadores_activos.php`

**Distribuidores:**
- `guardar_distribuidor.php`, `eliminar_distribuidor.php`, `reordenar_distribuidor.php`

**Auxiliares (dropdowns):**
- `listar_categorias.php`, `listar_proveedores.php`

**Auditoría:**
- `auditoria_detalle.php`

**Exportación:**
- `exportar_ventas_csv.php`, `exportar_inventario_csv.php`, `exportar_compras_csv.php`, `exportar_finanzas_csv.php`

**Reportes imprimibles:**
- `reporte_critico_print.php`, `reporte_materiales_print.php`, `imprimir_reporte.php`

### 4.5 Assets

| Ruta | Contenido |
|---|---|
| `assets/css/admin.css` | CSS propio del admin (complementa Tailwind) |

### 4.6 Archivos huérfanos / congelados (NO en el menú)

| Archivo | Fecha | Estado | Nota |
|---|---|---|---|
| `pedidos.php` | 24 oct | 🚧 En desarrollo (oculto) | Módulo de pedidos en construcción. Oculto del menú hasta completar funcionalidad y pruebas. NO publicar aún. Respaldo: `~/backups/MODULO_PEDIDOS_PAUSA_20261024_180938/`. |
| `pedidos_pendientes.php` | 24 oct | 🚧 En desarrollo (oculto) | Pantalla de pendientes con stock real y botón "Mandar a producir". Oculto junto con el módulo. |
| `~pedidos_clean.php` | 18 oct | 🧊 Legacy | Respaldo del intento anterior. No usado. |
| `analisis_abc_ajax.php` | 20 oct | ✅ Funcional | Análisis ABC activo. No está en el menú lateral pero es consumido por el módulo de Producción (modal ABC). |
| `modal_abc.php` | 20 oct | ✅ Funcional | Modal de análisis ABC, integrado en Producción. |

**Regla:** NO tocar sin plan aprobado. Ver `PROYECTO.md` § Deuda técnica CONGELADA.

---

## 5. Documentación (`~/docs/`)

| Archivo | Tamaño | Función |
|---|---|---|
| `PROYECTO.md` | ~107 KB (2,616 líneas) | **Documento maestro** + 24 sesiones + deuda congelada |
| `MAPA.md` | este archivo | Mapa de dónde vive cada cosa |
| `PROYECTO.md.bak_*` | variable | Versiones históricas por sprint/sesión |
| `MAPA.md.bak_*` | variable | Versiones históricas del mapa |

**Sincronización:** `~/docs/PROYECTO.md` es el canónico. Se copia a `~/repos/pinatasbolita/docs/PROYECTO.md` tras cada edición.

---

## 6. Repositorio Git (`~/repos/pinatasbolita/`)

**Estado:** repo completo con estructura por capas. La optimización SEO/rendimiento y el registro con Google (Search Console + Analytics) ya están hechos y versionados.

### 6.1 Estructura del repo por capas

| Directorio | Propósito | Archivos clave |
|---|---|---|
| `public_html/` | Base de producción (admin_v2 + legacy) | 97 archivos (admin_v2 completo, legacy v1) |
| `seo_produccion/` | Versiones optimizadas SEO/rendimiento + registro Google | `index_produccion.php`, `catalogo.php`, `categoria.php`, `pinata.php`, `sitemap.php`, `robots.txt`, iconos PWA, `imprimir_remision_produccion.php` |
| `blog_produccion/` | Blog público optimizado | `index.php`, `articulo.php`, `posts/*.php`, `sitemap_produccion.php` |
| `staging_nuevos/` | Versiones staging antes de pasar a producción | `catalogo.php`, `categoria.php`, `pinata.php`, `sitemap.php` |
| `docs/` | Documentación sincronizada | `PROYECTO.md`, `MAPA.md` |

### 6.2 Mapeo `*_produccion` → `public_html/`

| Archivo en repo | Copia en producción |
|---|---|
| `seo_produccion/index_produccion.php` | `~/public_html/index.php` |
| `seo_produccion/catalogo.php` | `~/public_html/catalogo.php` |
| `seo_produccion/categoria.php` | `~/public_html/categoria.php` |
| `seo_produccion/pinata.php` | `~/public_html/pinata.php` |
| `seo_produccion/sitemap.php` | `~/public_html/sitemap.php` |
| `seo_produccion/imprimir_remision_produccion.php` | `~/public_html/imprimir_remision.php` |
| `seo_produccion/robots.txt` | `~/public_html/robots.txt` |
| `seo_produccion/icon-*.png`, `apple-touch-icon.png`, `favicon.ico` | `~/public_html/` (raíz) |
| `blog_produccion/` | `~/public_html/blog/` |

### 6.3 Optimización y registro Google (ya hecho)

- ✅ Google Search Console: verificado.
- ✅ Google Analytics (GA4): activo (Sesión 5-6, ~3 oct 2026).
- ✅ Sitemap XML: generado y enviado.
- ✅ `robots.txt`: configurado.
- ✅ WebP automático: activo.
- ✅ Optimización de imágenes: hecha (Sesión 5).
- ✅ Blog SEO: `blog_produccion/` con posts optimizados.
- ✅ Iconos PWA: `icon-192.png`, `icon-512.png`, `apple-touch-icon.png`.

### 6.4 Lo que NO está versionado (a propósito)

- Archivos legacy v1 en `public_html/` (excepto los 97 versionados)
- `imagenes/` (44 MB, excluido por `.gitignore`)
- `conexion.php` (excluido por `.gitignore` — credenciales)
- `public_html/pedidos.php` (en desarrollo, oculto — no versionado aún)
- `public_html/admin_v2/analisis_abc_ajax.php` (congelado)
- `public_html/admin_v2/modal_abc.php` (congelado)

### 6.5 Último commit

- **`a00e0f9`** (23 oct 2026, Sesión 24) — `docs(sesion24): actualizar MAPA.md con 14 módulos reales + Sprint 7 verificado como completado`
## 7. Backups (`~/backups/`)

### 7.1 Respaldo del Módulo de Pedidos (24 oct 2026)

- **Carpeta:** `~/backups/MODULO_PEDIDOS_PAUSA_20261024_180938/`
- **Contenido:** 13 archivos PHP + `estructura_bd.sql` + `lib_pdfparser.tar.gz` + `DOCUMENTACION.md`
- **Estado:** módulo en desarrollo activo, oculto del menú. Pendiente: relación ventas↔pedidos.


### 7.1 Backups clave

| Archivo | Tamaño | Fecha |
|---|---|---|
| `SISTEMA_COMPLETO_POST_20261021_230556.tar.gz` | 24 MB | 21 oct |
| `conexion_POST_FIX_20261021_230024.php` | 3.4 KB | 21 oct |
| `conexion_roto_20261021_225613.php` | 3.4 KB | 21 oct (referencia) |
| `PRE_DOCS_20261023/` | 172 KB | 23 oct (Sesión 24) |

### 7.2 Backups pre-sesión / por área

Directorios en `~/backups/` con patrón `<área>_pre_<cambio>_<YYYYMMDD_HHMMSS>/`. Docenas de backups atómicos por archivo (ver `ls ~/backups/` para el listado completo).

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
| `~/archive_20261011/` | Backups varios (11 oct) |
| `~/archive_20261018_*` | Limpieza masiva 18 oct (basura, rename, sql_sueltos, trash_2019_2021) |

---

## 9. Legacy / inactivo

### 9.1 WordPress 2019-2021 — `~/pinatasbolita.com/`

- **Estado:** abandonado, NO accesible por HTTP (verificado 3 oct 2026).
- **Riesgo:** ninguno activo. Anotado para cuarentena futura (~50 MB).

### 9.2 Archivos sueltos en el home (candidatos a cuarentena)

`~/analisis_abc_ajax.php`, `~/fix_modal.php`, `~/fix_venta.php`, `~/imprimir_reporte.php`, `~/modal_abc.php`, `~/modal_script.js`, `~/pedidos_clean.php`, `~/procesar_venta.php.bak_*`, `~/phpinfo_test.php.quarantine_20261018`, etc.

**Acción presente:** NO tocar. Inventario completo en sesión futura.

---

## 10. Proyectos especiales (histórico de descongelados)

**Al 25 oct 2026 no hay deuda técnica congelada.** Los 3 proyectos que estuvieron pausados o "fallidos" fueron revisados, descongelados y su estado real es:

| Proyecto | Estado real | Archivos | Tablas BD |
|---|---|---|---|
| Análisis ABC | ✅ Funcional | `admin_v2/analisis_abc_ajax.php`, `admin_v2/modal_abc.php` | — (usa tablas de productos) |
| Ticket de venta | ✅ Funcional | `imprimir_remision.php` (formatos remisión y ticket) | — |
| Módulo de pedidos | 🚧 En desarrollo (oculto del menú) | `admin_v2/pedidos.php`, `admin_v2/pedidos_pendientes.php` + 8 AJAX en `~/staging.pinatasbolita.com/admin_v2/` | `pedidos` (1 fila test), `pedido_detalle` (8 filas test), `productos_alias` (13 filas) |

**Pendiente del módulo de pedidos para considerarlo listo para producción:** (1) vincular `ventas` ↔ `pedidos` en `procesar_venta.php`, (2) probar absorción de pendientes (`consultar_pedidos_pendientes_ajax.php`), (3) pruebas con datos reales. Respaldo: `~/backups/MODULO_PEDIDOS_PAUSA_20261024_180938/`.

**Histórico:** Los 3 proyectos estuvieron marcados como "🧊 Congelados" en el MAPA anterior (sesión 24, 23 oct) por clasificación errónea. Fueron descongelados y verificados en la sesión del 25 oct.

**Regla firme #5 (sigue vigente):** Los intentos fallidos reales no se retoman sin un plan nuevo y aprobado explícitamente, y se hacen en staging.

_Fin del MAPA.md. Actualizar cuando cambie la estructura del sistema._

---

## Flujo de Desarrollo, Despliegue y Respaldos

### 1. Crear rama para un cambio nuevo

    cd ~/repos/pinatasbolita && git checkout main && git checkout -b feature/nombre-cambio

### 2. Guardar cambios y probar en Staging

    git add . && git commit -m "Descripcion del cambio"
    ~/scripts/deploy_staging.sh

### 3. Pasar a Produccion (una vez validado en staging)

    cd ~/repos/pinatasbolita && git checkout main && git merge feature/nombre-cambio
    ~/scripts/deploy_prod.sh
    git branch -d feature/nombre-cambio

### 4. Respaldos automaticos
* **Codigo:** Repositorio privado en GitHub (pinatasbolita/pinatasbolita) via SSH puerto 443.
* **Produccion:** deploy_prod.sh guarda respaldo en ~/respaldos_bak/ (conserva los ultimos 10 .tar.gz).
* **Base de datos (pinatasb_web):** ~/scripts/backup_db.sh ejecutado por Cron Job diario en ~/respaldos_db/ (conserva ultimos 14 dias).
