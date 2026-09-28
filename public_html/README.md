# Piñatas Bolita — Sistema de Administración

Sistema web de administración para Piñatas Bolita: gestión de productos, ventas, clientes, producción, materiales, empleados y auditoría.

**Última actualización:** Septiembre 2026
**Versión:** 2.0

---

## 📋 Tabla de contenido

1. [Descripción general](#descripción-general)
2. [Tecnologías](#tecnologías)
3. [Estructura de archivos](#estructura-de-archivos)
4. [Base de datos](#base-de-datos)
5. [Configuración](#configuración)
6. [Roles y permisos](#roles-y-permisos)
7. [Flujos principales](#flujos-principales)
8. [Tareas comunes](#tareas-comunes)
9. [Seguridad](#seguridad)
10. [Auditoría](#auditoría)
11. [Tailwind CSS](#tailwind-css)
12. [Backups](#backups)
13. [Troubleshooting](#troubleshooting)

---

## 📖 Descripción general

Sistema administrativo de **Piñatas Bolita** con módulos integrados:

- **Catálogo público:** productos visibles en la web con categorías.
- **Ventas:** registro de pedidos, historial, folios, remisiones.
- **Inventario:** productos, stock, precios, códigos.
- **Producción:** asignación de tareas a armadores con cards por usuario.
- **Materiales:** control de insumos para producción.
- **Clientes:** distribuidores y sus datos de contacto.
- **Empleados:** directorio con datos laborales.
- **Usuarios:** gestión de accesos al panel.
- **Auditoría:** log completo de todas las operaciones.

---

## 🔧 Tecnologías

| Componente | Versión / Detalle |
|---|---|
| PHP | 8.4.24 |
| MariaDB | 10.6.24 |
| Tailwind CSS | v4.3.3 (compilado localmente) |
| Font Awesome | 6.4.0 (CDN) |
| Google Fonts | Poppins (CDN) |
| Servidor | cPanel (hosting compartido) |

---

## 📁 Estructura de archivos

public_html/
├── index.php # Catálogo público (front)
├── login_admin.php # Login con rate limiting
├── admin_inventario.php # Panel principal (6 pestañas)
├── asignar_produccion.php # Panel de producción
├── auditoria_visor.php # Visor del log de auditoría
├── conexion.php # ÚNICO archivo con credenciales
│
├── css/
│ └── tailwind.css # CSS compilado (~65 KB)
│
├── guardar_producto.php # CRUD productos + audit + soft delete
├── guardar_cliente.php # CRUD clientes + audit
├── guardar_empleado.php # CRUD empleados + audit + soft delete
├── guardar_usuario.php # CRUD usuarios + audit
├── guardar_material.php # CRUD materiales + audit + soft delete
│
├── procesar_venta.php # Crear venta + audit
├── eliminar_folio.php # Soft delete de folios + audit
├── agregar_producto_folio.php # Añadir producto a folio + audit
├── modificar_producto_folio.php # Modificar cantidad + audit
├── actualizar_precio_venta.php # Cambiar precio de folio + audit
├── actualizacion_flash_stock.php # Formato flash de inventario
│
├── imprimir_remision.php # Nota de remisión imprimible
├── reporte_tareas_produccion.php # Reporte con cards por armador
├── reporte_stock_critico.php # Productos con 1-3 piezas
├── reporte_stock_disponible.php # Productos con stock > 0
├── reporte_stock_cero.php # Productos agotados
├── reporte_compras_urgentes.php # Materiales a comprar
├── reporte_asignacion.php # Tareas de producción (histórico)
│
├── auditoria.php # Helper: registrar_auditoria()
└── README.md # Este archivo
/home/pinatasb/tailwind-build/ # Directorio de compilación (fuera de public_html)
├── tailwindcss-linux-x64 # Binario CLI
├── src/input.css # Config de Tailwind
└── build.sh # Script de recompilación


---

## 🗄️ Base de datos

**Nombre:** `pinatasb_web`
**Charset:** `utf8mb4` con `utf8mb4_unicode_ci`

### Tablas maestras

| Tabla | Descripción | Soft delete | Timestamps |
|---|---|---|---|
| `productos` | Catálogo de piñatas | ✅ | ✅ |
| `clientes` | Distribuidores | ✅ | ✅ |
| `empleados` | Trabajadores | ✅ | ✅ |
| `usuarios` | Accesos al panel | ✅ | ✅ |
| `categorias` | Categorías de productos | ✅ | ✅ |
| `categorias_materiales` | Categorías de insumos | ✅ | ✅ |
| `inventario_materiales` | Insumos para producción | ✅ | ✅ |

### Tablas transaccionales

| Tabla | Descripción | Timestamps |
|---|---|---|
| `ventas` | Encabezado de cada venta | ✅ |
| `ventas_detalle` | Líneas de cada venta (FK a `ventas.id`) | ✅ |
| `produccion_asignaciones` | Tareas de producción | ✅ |
| `folios_borrados` | Histórico de ventas eliminadas | — |
| `login_intentos` | Auditoría de logins | — |
| `audit_log` | Log completo de cambios | — |
| `producto_categoria` | Relación productos↔categorías | — |

### Tablas eliminadas (histórico)

- `administradores` → unificado en `usuarios`
- `armadores` → unificado en `usuarios.rol='armador'`
- `produccion_stock_critico` → unificado en `produccion_asignaciones`

### Backups de tablas eliminadas

- `produccion_stock_critico_backup_20260919`
- `armadores_backup_20260919`

*(Se pueden borrar cuando ya no se necesiten para consulta histórica.)*

---

## ⚙️ Configuración

### Conexión a la base de datos

Todas las credenciales viven **únicamente** en `conexion.php`:

```php
$host       = getenv('DB_HOST') ?: 'localhost';
$usuario    = getenv('DB_USER') ?: 'pinatasb_pinatasb';
$contrasena = getenv('DB_PASS') ?: '**********';  // Ver archivo real
$base_datos = getenv('DB_NAME') ?: 'pinatasb_web';

Reglas:
•	❌ Nunca hardcodear credenciales en otros archivos. Siempre usar require_once 'conexion.php';.
•	🔐 La contraseña de MySQL se rotó en septiembre 2026. Cambiarla cada 6 meses.
•	📝 Después de cambiar la contraseña en cPanel, actualizar conexion.php.
Archivos con credenciales
# Verificar que solo conexion.php las tenga
grep -l "DB_PASS\|contrasena" /home/pinatasb/public_html/*.php

👥 Roles y permisos
Rol	Descripción	Pestañas visibles
superadmin	Acceso total	Todo + Auditoría
admin	Administrador	Ventas, Inventario, Materiales, Clientes, Producción
inventario	Control de stock	Inventario, Materiales
armador	Producción	Solo sus tareas asignadas
Nota: solo los superadmin pueden eliminar registros.
🔄 Flujos principales
Registrar una venta
1.	Admin → Ventas → Registrar Pedido
2.	Seleccionar cliente, marcar cantidades de productos.
3.	"Procesar Venta y Descontar Stock".
4.	El sistema:
o	Genera folio único (PB-YYYYMMDDHHMMSS).
o	Valida stock con FOR UPDATE.
o	Descuenta stock.
o	Registra en audit_log.
Agregar producto a folio existente
1.	Ventas → Historial → botón "+"
2.	Seleccionar producto y cantidad.
3.	El sistema:
o	Valida stock.
o	Inserta o actualiza la línea.
o	Recalcula totales desde ventas_detalle.
o	Registra en audit_log.
Eliminar folio (soft delete)
1.	Ventas → Historial → ícono de basura 🗑️ (solo superadmin)
2.	El sistema:
o	Devuelve stock al inventario.
o	Registra en folios_borrados.
o	Borra físicamente ventas_detalle y ventas.
o	Registra en audit_log.
Crear asignación de producción
1.	Panel de Producción → Nueva Asignación
2.	Seleccionar origen (agotados / críticos / catálogo), producto, armador, cantidad.
3.	El sistema:
o	Inserta en produccion_asignaciones.
o	Registra en audit_log.
Marcar como completado
1.	Producción → dropdown de estatus → "Completado"
2.	El sistema:
o	Actualiza estatus y fecha_fin.
o	Suma las piezas al stock del producto.
o	Registra en audit_log.
o	Usa transacción + FOR UPDATE para evitar doble ejecución.
🛠️ Tareas comunes
Ver el log de auditoría
Admin → header → botón morado "Auditoría"
Filtros disponibles:
•	Usuario
•	Tabla
•	Acción (INSERT / UPDATE / DELETE / SOFT_DELETE / RESTORE)
•	Rango de fechas
•	ID de registro
Botón "Exportar CSV" para descargar.
Recompilar Tailwind
Cuando agregues clases nuevas a los archivos PHP:
bash
/home/pinatasb/tailwind-build/build.sh
Espera ~10 segundos. El CSS se regenera en public_html/css/tailwind.css.
Restaurar un registro con soft delete
Por ahora: manual vía phpMyAdmin:
sql
UPDATE productos SET deleted_at = NULL WHERE id = X;
Pendiente: botón en el admin (Opción D del roadmap).
Hacer backup de la base de datos
Vía phpMyAdmin (recomendado):
1.	phpMyAdmin → pinatasb_web → Exportar
2.	Método: Rápido → Formato: SQL → Exportar
Vía Terminal (si funciona):
bash
MYSQL_PWD='***' mysqldump -u pinatasb_pinatasb pinatasb_web > backup_$(date +%Y%m%d).sql
(El password va sin comillas simples dentro del MYSQL_PWD.)
Verificar integridad de datos
sql
-- Detalles huérfanos (debe dar 0)
SELECT COUNT(*) FROM ventas_detalle vd
LEFT JOIN ventas v ON vd.venta_id = v.id
WHERE v.id IS NULL;

-- Stock negativo (debe dar 0)
SELECT COUNT(*) FROM productos WHERE cantidad_disponible < 0;

-- Totales inconsistentes (debe dar 0)
SELECT COUNT(*) FROM (
    SELECT v.id, v.total_piezas, COALESCE(SUM(vd.cantidad), 0) AS real
    FROM ventas v
    LEFT JOIN ventas_detalle vd ON vd.venta_id = v.id
    GROUP BY v.id, v.total_piezas
    HAVING v.total_piezas <> real
) AS x;
🔒 Seguridad
Medidas implementadas
Medida	Detalle
Contraseñas hasheadas	bcrypt con password_hash()
Rate limiting	Por IP + email en login_intentos
Anti timing attack	password_verify() siempre se ejecuta (con hash dummy si el usuario no existe)
CSRF	Token en todos los formularios POST
Session fixation	session_regenerate_id(true) tras login
Cookies de sesión	HttpOnly + SameSite=Lax + Secure (si HTTPS)
SQL injection	Prepared statements en todo el código
XSS	htmlspecialchars() en toda salida
Soft delete	Registros no se borran físicamente
Rotación de contraseña MySQL
Cada 6 meses:
1.	cPanel → MySQL Databases → Usuarios → cambiar contraseña de pinatasb_pinatasb.
2.	Actualizar conexion.php.
3.	Probar todo el sistema.
4.	Borrar cualquier .bak de conexion.php.
Logs del servidor
•	~/logs/error_log — errores de PHP
•	~/logs/*access* — accesos HTTP
•	📋 Auditoría
•	Tabla audit_log
•	Registra todas las operaciones importantes:
•	sql
•	SELECT * FROM audit_log ORDER BY id DESC LIMIT 10;
•	Estructura:
Campo	Descripción
usuario_id	ID del usuario que hizo la operación
usuario_nombre	Snapshot del nombre (por si se borra el usuario)
tabla	Tabla afectada
registro_id	ID del registro afectado
accion	INSERT / UPDATE / DELETE / SOFT_DELETE / RESTORE
datos_antes	JSON con valores previos
datos_despues	JSON con valores nuevos
ip	IP del usuario
fecha	Timestamp
Operaciones auditadas:
•	Productos (crear, editar, eliminar)
•	Clientes (crear, editar)
•	Empleados (crear, editar, eliminar)
•	Usuarios (crear, editar)
•	Materiales (crear, editar, eliminar)
•	Ventas (crear, editar precio, agregar producto, modificar cantidad, eliminar)
•	Producción (crear, cambiar estatus, modificar, eliminar)
Retención de datos
La tabla crecerá con el tiempo. Con uso normal:
•	~50 operaciones/día → ~18,000 registros/año
•	Peso estimado: ~10-20 MB/año
Limpieza recomendada cada año:
sql
DELETE FROM audit_log WHERE fecha < DATE_SUB(NOW(), INTERVAL 2 YEAR);
🎨 Tailwind CSS
Versión: v4.3.3 compilada localmente (no CDN).
Binario: /home/pinatasb/tailwind-build/tailwindcss-linux-x64
Config: /home/pinatasb/tailwind-build/src/input.css
Salida: /home/pinatasb/public_html/css/tailwind.css
Recompilar cuando:
•	Agregas una clase de Tailwind que no existía antes.
•	Cambias input.css.
bash
/home/pinatasb/tailwind-build/build.sh
Verificar que el CSS está actualizado
bash
ls -lh /home/pinatasb/public_html/css/tailwind.css
# Debe pesar ~65 KB y tener fecha reciente
Añadir clases dinámicas (JS)
Si usas clases generadas en JS (ej. classList.add('bg-red-500')), Tailwind no las detecta al escanear. Para forzarlas, añádelas como comentario en algún PHP:
php
<?php /* Clases dinámicas: bg-red-500 bg-green-500 text-white */ ?>
💾 Backups
Frecuencia recomendada
Tipo	Frecuencia	Método
Base de datos	Diario	JetBackup o phpMyAdmin
Archivos PHP	Semanal	Descarga manual o Git
Imágenes	Semanal	Descarga manual
Config servidor	Mensual	Export cPanel
Verificar un backup
1.	Descomprimir.
2.	Abrir con editor de texto.
3.	Verificar que empiece con -- phpMyAdmin SQL Dump.
4.	Verificar que tenga INSERT INTO con datos.
Restaurar un backup
1.	Hacer backup del estado actual primero.
2.	phpMyAdmin → pinatasb_web → Importar.
3.	Seleccionar el .sql.
4.	Ejecutar.
⚠️ Cuidado: restaurar sobrescribe los datos actuales.
🔧 Troubleshooting
Error 500 en el admin
1.	Revisar ~/logs/error_log:
bash
tail -30 ~/logs/error_log
2.	Buscar "Fatal error" o "Parse error".
3.	Si menciona una función no definida → agregar la función.
4.	Si es un error de sintaxis → revisar el archivo.
El sitio carga lento
1.	Verificar peso del CSS: ls -lh css/tailwind.css
2.	Verificar si las imágenes pesan mucho.
3.	Revisar consultas lentas en el admin.
Login bloqueado
Por rate limiting:
•	Esperar 5 minutos, o
•	Borrar cookies del navegador, o
•	Limpiar tabla:
sql
DELETE FROM login_intentos WHERE ip = 'IP_ESPECIFICA';
Los estilos no se ven
1.	Verificar que el CDN fue reemplazado:
bash
grep -c "cdn.tailwindcss.com" *.php
# Debe ser 0
2.	Verificar que el CSS local existe:
bash
ls -lh css/tailwind.css
3.	Recompilar Tailwind:
bash
/home/pinatasb/tailwind-build/build.sh
Producto/venta no aparece en listado
Probablemente tiene deleted_at con valor (soft delete). Para restaurarlo:
sql
UPDATE productos SET deleted_at = NULL WHERE id = X;
________________________________________
📌 Contactos y datos clave
Elemento	Valor
Dominio	pinatasbolita.com
Base de datos	pinatasb_web
Usuario MySQL	pinatasb_pinatasb
Hosting	cPanel (Proveedor: por definir)
Panel cPanel	Por definir URL
📜 Changelog
v2.0 (Septiembre 2026)
Seguridad:
•	Credenciales hardcodeadas eliminadas de 20+ archivos
•	Contraseña MySQL rotada
•	Rate limiting por IP + email en base de datos
•	Anti timing attack en login
•	CSRF en todos los endpoints
Estructura:
•	Migración a venta_id (FK real con CASCADE) en ventas_detalle
•	Unificación de administradores y armadores en usuarios
•	Eliminación de produccion_stock_critico (unificada)
•	8 archivos legacy eliminados
Auditoría:
•	Fase 1: created_at y updated_at en 10 tablas
•	Fase 2: Soft delete (deleted_at) en 7 tablas maestras
•	Fase 3: Tabla audit_log con usuario, IP y JSON antes/después
•	Visor de auditoría con filtros y export CSV
Rendimiento:
•	Tailwind CSS compilado localmente (250x más rápido que CDN)
•	Índices optimizados
•	FK con ON DELETE CASCADE
UI/UX:
•	Reporte de producción con cards por armador
•	Buscador en panel de tareas
•	Buscador en Formato Flash
•	Reportes con logo
•	Montos sin decimales innecesarios
•	Historial de ventas optimizado
v1.0 (Agosto 2026)
•	Sistema original
🎯 Roadmap (Pendientes)
•	□ 
Botón "Ver eliminados" + restaurar en el admin
•	□ 
Paginación en el historial de ventas
•	□ 
Exportar reportes a CSV
•	□ 
Optimización de imágenes del catálogo (WebP)
•	□ 
Rediseño de más reportes con el patrón de cards
•	□ 
Botón "Restaurar" para soft-deleted en el admin
•	□ 
Notificaciones por correo en cambios críticos
•	□ 
Dashboard con gráficos de ventas
Documento vivo — Actualizar al agregar nuevas funcionalidades o cambiar configuraciones.
text

---

## 📋 Cómo usarlo

### Paso 1 — Crea el archivo
En el File Manager de cPanel:
1. Ve a `public_html/`.
2. Clic en **+ File** → nómbralo `README.md`.
3. Pega todo el contenido de arriba.
4. Guarda.
### Paso 2 — Verifícalo
```bash
ls -lh /home/pinatasb/public_html/README.md
wc -l /home/pinatasb/public_html/README.md
Esperado: ~350-400 líneas, ~12-15 KB.
Paso 3 — (Opcional) Versiona con Git
Si algún día quieres Git en el proyecto:
bash
cd /home/pinatasb/public_html/
git init
git add README.md
git commit -m "Documentación inicial del sistema"
💡 Consejos para mantener el README
1.	Actualízalo cuando cambies algo importante. Sobre todo la sección de Changelog.
2.	No pongas contraseñas reales. Siempre ******** o una referencia a conexion.php.
3.	Marca claramente lo que es "roadmap" vs "hecho".
4.	Añade la fecha de actualización al inicio cada vez que lo edites.

