# Piñatas Bolita — Estado del sistema

## Resumen ejecutivo · 18 de octubre de 2026

---

## 🎯 Qué es

**Piñatas Bolita** es un negocio de fabricación y venta de piñatas con dos caras técnicas:

1. **Sitio público** — catálogo de ~225 productos, blog SEO, cotización por WhatsApp, distribuidores dinámicos desde BD.
2. **Admin v2** — panel interno de gestión con 15 módulos: ventas, inventario, materiales, producción (Kanban), clientes, empleados, nómina, compras, ingresos, finanzas, reportes, distribuidores, auditoría, configuración y armadores.

Todo corre sobre **cPanel** (host `regulus`), usuario `pinatasb`, en `/home/pinatasb`.

---

## 🏗️ Stack técnico actual

| Capa | Tecnología | Estado |
|------|-----------|--------|
| Lenguaje | PHP **8.2.34** | ✅ Migrado desde 7.4 (S17, 11 oct) |
| BD | MySQL/MariaDB vía `mysqli` | ✅ Estable |
| CSS | Tailwind (build local, sin CDN) | ✅ Compilado |
| Iconos | Font Awesome 6.4 | ✅ Async (no bloquea render) |
| JS | Vanilla (CMDK, voz, carrito) | ✅ |
| Servidor | cPanel + LiteSpeed + CageFS | ✅ |
| SSL | AutoSSL | ✅ |
| Imágenes | **WebP** con fallback JPG/PNG | ✅ -46% peso total |
| Staging | `staging.pinatasbolita.com` (PHP 8.2) | ✅ Activo |
| Repo | Git en `~/repos/pinatasbolita/` | ✅ Canónico |

---

## ✅ Qué funciona hoy

### Sitio público
- Home SPA con secciones: nosotros, características, catálogo, distribuidores, contacto
- Catálogo HTML SEO de 225 productos
- 235 URLs indexables: home + catálogo + 5 categorías + 225 productos + 3 artículos + sitemap
- Blog con 5 artículos publicados (S19 + S22)
- Distribuidores dinámicos desde BD (16 activos)
- Cotización por WhatsApp con URLs codificadas
- CAPTCHA hardened + rate limit
- WebP automático (-46% peso de imágenes)
- Schema.org CreativeWork (sin errores en Search Console)

### Admin v2
- 15 módulos implementados
- 4 roles: `superadmin`, `admin`, `inventario`, `armador`
- `guard.php` centraliza sesión + rol
- `roles.php` es fuente única de verdad
- Todos los endpoints AJAX con guard propio (401 JSON)
- Producción en Kanban con asignación por armador
- Reporte de desempeño por armador (S16)
- Finanzas con comparativa, tendencia 12m, nómina, punto de equilibrio (S15)
- Distribuidores CRUD + reorden + toggle (S14)
- Auditoría de acciones
- CSRF en todos los POST

---

## 📊 Métricas actuales

| Métrica | Valor | Fecha |
|---------|-------|-------|
| **SEO (PageSpeed)** | **100/100** móvil y desktop | S19, 11 oct |
| Rendimiento desktop | 90/100 | S19 |
| Rendimiento móvil | 65/100 (objetivo 80+) | S19 |
| Accesibilidad | 88/100 | S19 |
| Prácticas recomendadas | 100/100 | S19 |
| URLs indexables | 235 | S19 |
| Productos en catálogo | 225 | S19 |
| Artículos de blog | 5 (S19 + S22) | S22, 17 oct |
| Uptime cPanel | 50/100 (falso positivo, pendiente de re-evaluar) | S21 |
| Enlaces rotos | 0 reales (21 falsos positivos corregidos) | S21 |

---

## 🚨 Estado de seguridad

### Fortalezas
- Login con CSRF + rate limit por IP en BD + `password_verify` + rehash + regenerate ID
- Cookies `httponly` + `samesite=Strict` + `secure`
- Todos los endpoints con guard de sesión
- `buscar_global.php` filtra por rol
- Schema en `/pinata/X` cambiado a CreativeWork
- URLs de WhatsApp codificadas

### Riesgos abiertos
- 🔴 **Password MySQL hardcodeada en `conexion.php`** (Sprint 7, abierto desde S1 — 22 días). Ya es env-ready (`getenv('DB_*') ?: fallback`).
- 🟠 Force HTTPS global pendiente (redirect 301)
- 🟡 2FA en login pendiente
- 🟡 Auditoría de `pagar_semana.php` y `registrar_compra.php` pendiente

---

## 📚 Documentación

| Documento | Ubicación | Propósito |
|-----------|-----------|-----------|
| `PROYECTO.md` | `~/repos/pinatasbolita/docs/` (**canónico**) | Histórico completo de Sesiones 1–23, arquitectura, reglas |
| `PROYECTO.md` | `~/docs/` | Espejo de lectura (no editar) |
| `BACKLOG.md` | `~/repos/pinatasbolita/docs/` | 38 pendientes priorizados |
| `RESUMEN.md` | `~/repos/pinatasbolita/docs/` | Este documento (1 página, estado actual) |
| `MAPA.md` | `~/repos/pinatasbolita/docs/` | Dónde vive cada cosa en el servidor |

**Regla firme:** todo cambio se hace en el canónico, luego `cp` al espejo.

---

## 🎯 Los 3 riesgos principales hoy

1. **Password MySQL expuesta hace 22 días** (C1). Solución: 1-2 h. Impacto si se explota: total.
2. **Clientes perdiendo 20% de ventas** por entregas incompletas (A1, Sesión 23). Solución: 3-5 días de desarrollo. Impacto: directo en dinero.
3. **Ticket 58mm sin probar** desde S12 (11 sesiones zombi). Solución: 1 h.

---

## 📅 Próximos pasos sugeridos

### Semana 1 (18-24 oct)
- Cerrar C1 (password MySQL + .env) — 2 h
- Cerrar A2 (ticket 58mm) — 1 h
- Cerrar A6 + A7 (verificar cPanel y Search Console) — 20 min
- Cerrar B9 (limpiar basura en `~`) — 10 min

### Semana 2-3 (25 oct - 7 nov)
- Arrancar **A1 (Sesión 23)**: Control de Surtido y Producción
- Cerrar A3 + A4 (Search Console) — 30 min
- Cerrar A5 (sincronizar 8 archivos del repo) — 2 h

### Cuando haya hueco
- M9 + M10 (`$_SESSION['admin_id']` y `admin_nombre`) — 30 min
- M1 (2FA) — 4-6 h

---

## 💡 Notas finales

- El proyecto pasó de PHP 7.4 a 8.2 sin downtime (S17).
- SEO subió de 1 URL indexable a 235 (S18-S19).
- El sitio público pasó de 147 KB a 17 KB por página (S18).
- WebP redujo imágenes 46% (S17).
- 25+ commits en una sola sesión (S19) demuestra ritmo alto.
- El backlog está consolidado por primera vez en un solo archivo (`BACKLOG.md`).

---

**Contacto técnico:** Manuel (superadmin).

_Fin del resumen ejecutivo._
