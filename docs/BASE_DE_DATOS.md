# Base de Datos — Piñatas Bolita
_Última actualización: 23 oct 2026 (Sesión 24)_
_Documento complementario a `PROYECTO.md` y `MAPA.md`. Describe el esquema de la BD `pinatasb_web`._

## 1. Información general

- **Base de datos:** `pinatasb_web`
- **Usuario MySQL:** `pinatasb_MundoB` (rotado 10 oct 2026)
- **Host:** `localhost` (configurado en `~/config/.env`)
- **Motor:** InnoDB, charset `utf8mb4` (la mayoría de tablas) o `latin1` (algunas legacy)
- **Collation:** `utf8mb4_unicode_ci` o `utf8mb4_general_ci`

## 2. Tablas maestras

| Tabla | Propósito | Columnas clave | Soft delete |
|:---|:---|:---|:---|
| `administradores` | Login legacy (v1) | `usuario`, `password` (bcrypt) | No |
| `usuarios` | Usuarios del admin v2 | `nombre`, `email`, `password` (bcrypt), `rol`, `empleado_id`, `activo` | Sí (`deleted_at`) |
| `clientes` | Clientes (distribuidores/menudeo) | `nombre_negocio`, `telefono`, `email`, `tipo_cliente` | Sí |
| `empleados` | Empleados de producción | `nombre`, `apellido_paterno`, `salario`, `dias_trabajo_default`, `posicion_actual`, `tipo_jornada` | Sí |
| `productos` | Catálogo de piñatas | `nombre`, `precio` (300), `precio_mayoreo` (270), `precio_distribuidor` (290), `cantidad_disponible`, `visible`, `bajo_pedido` | Sí |
| `proveedores` | Proveedores de materiales | `nombre`, `contacto`, `telefono`, `activo` | Sí |
| `distribuidores` | Distribuidores (catálogo público) | `nombre`, `direccion`, `logo`, `whatsapp`, `botones_json`, `activo`, `orden` | Sí |
| `categorias` | Categorías de productos | `slug`, `nombre_categoria` | Sí |
| `categorias_materiales` | Categorías de materiales | `nombre` | Sí |
| `inventario_materiales` | Materiales de producción | `nombre_material`, `nivel_stock`, `comprar`, `urgente`, `precio_ultimo`, `unidad` | Sí |

## 3. Tablas transaccionales

| Tabla | Propósito | Relaciones | Soft delete |
|:---|:---|:---|:---|
| `ventas` | Ventas | FK `cliente_id` → `clientes` | No |
| `ventas_detalle` | Detalle de ventas | FK `venta_id` → `ventas` (CASCADE), FK `producto_id` → `productos` | No |
| `pagos_recibidos` | Pagos de clientes | FK `cliente_id` → `clientes`, FK `venta_id` → `ventas` | Sí |
| `produccion_asignaciones` | Tareas de producción | FK `usuario_id` → `usuarios`, FK `producto_id` → `productos` | Sí |
| `material_compras` | Compras de materiales | FK `material_id` → `inventario_materiales`, FK `proveedor_id` → `proveedores` | Sí |
| `empleado_pagos` | Pagos semanales | FK `empleado_id` → `empleados` | Sí |
| `empleado_ausencias` | Ausencias de empleados | FK `empleado_id` → `empleados` | Sí |
| `gastos_operativos` | Gastos operativos | FK `categoria_id` → `gastos_operativos_categorias` | Sí |
| `gastos_operativos_categorias` | Categorías de gastos | — | Sí |

## 4. Tablas de auditoría y seguridad

| Tabla | Propósito |
|:---|:---|
| `audit_log` | Registro de INSERT, UPDATE, DELETE, SOFT_DELETE, RESTORE con JSON antes/después, IP y usuario |
| `login_intentos` | Rate limiting por IP y email |
| `folios_borrados` | Histórico de ventas eliminadas |
| `inventario_snapshots` | Foto diaria de productos activos, sin stock, críticos, piezas totales y valor del inventario |

## 5. Tablas auxiliares / congeladas

| Tabla | Propósito | Estado |
|:---|:---|:---|
| `pedidos` | Pedidos (intento de módulo) | 🧊 **Congelado** — 0 filas, no usado |
| `pedido_detalle` | Detalle de pedidos | 🧊 **Congelado** — 0 filas, no usado |
| `productos_alias` | Alias de productos (ej. "Stich C" → Stitch Calavera) | Activo |
| `proveedor_categoria` | Relación M2M proveedor ↔ categoría de material | Activo |
| `producto_categoria` | Relación M2M producto ↔ categoría | Activo |

## 6. Reglas de negocio clave

### 6.1 Precios
- `precio` (300): precio de menudeo.
- `precio_mayoreo` (270): precio para mayoreo.
- `precio_distribuidor` (290): precio para distribuidores.

### 6.2 Stock
- `cantidad_disponible`: stock actual del producto.
- `bajo_pedido`: si es 1, el producto se fabrica bajo pedido.
- `visible`: si es 0, el producto no aparece en el catálogo público.

### 6.3 Producción
- `produccion_asignaciones`: al marcar una tarea como "Completado", el stock del producto se incrementa automáticamente (campo `stock_sumado` en el audit_log).

### 6.4 Nómina
- `empleado_pagos`: calcula el salario semanal con `factor_semana` (0.50 para media semana) y `dias_trabajados`.
- `empleado_ausencias`: descuenta días según `porcentaje_pago` (0 = no paga, 100 = paga completo).

### 6.5 Auditoría
- `audit_log` captura cada cambio con `datos_antes` y `datos_despues` en JSON.
- Se usa para el módulo `auditoria.php` (solo superadmin).

## 7. Backups de la BD

- **Dump más reciente:** `~/backups/bd_bolita_20260925_214556.sql` (309 KB, 25 sep 2026).
- **Backup de rotación de password:** `~/backups/db_pre_rotacion_password_20261010_120449/` (10 oct 2026).
- **Regla:** backup antes de cualquier cambio estructural.

---

_Fin del BASE_DE_DATOS.md. Actualizar cuando cambie el esquema._
