# Backlog — Piñatas Bolita

_Última actualización: 18 oct 2026_
_Fuente: `PROYECTO.md` (Sesiones 1–23)_
_Regla: al cerrar un item, marcar `[x]` + commit `[backlog] <ID> cerrado: <resumen>`_

Prioridades:
- 🔴 **CRÍTICO** — Seguridad / riesgo real. Atender primero.
- 🟠 **ALTA** — Funcional / negocio. Impacto directo en ventas.
- 🟡 **MEDIA** — Mejora continua. Suma pero no urge.
- 🟢 **BAJA** — Housekeeping / deuda técnica.

---

## 🔴 CRÍTICO — Seguridad / Riesgo real

| ID | Pendiente | Origen | Sesiones abierto | Esfuerzo | Notas |
|----|-----------|--------|:---:|:---:|-------|
| [ ] C1 | **Rotar password MySQL (exposición previa)** | Sprint 7 (S1) | 1→23 | 1 h | El `.env` ya existe en `/home/pinatasb/config/.env` con permisos 600 y fuera de `public_html`. Solo falta rotar la password que se expuso antes. |
| [ ] C2 | **Force HTTPS global en cPanel** (redirect 301) | S7 | 7→21 | 30 min | Desde cPanel o `.htaccess`. |
| [ ] C3 | **Rotar hashes bcrypt (bajo riesgo)** | S5 | 5→23 | 30 min | Revisado 18 oct: dump del 3 oct NO está expuesto, NO está en Git, NO hay evidencia de filtración. Riesgo bajo. |
| [ ] C4 | **Auditoría IA de `pagar_semana.php` y `registrar_compra.php`** | S14 | 14→21 | 2-3 h | Endpoints que mueven dinero. Nunca auditados. |

---

## 🟠 ALTA — Funcional / Negocio

| ID | Pendiente | Origen | Sesiones abierto | Esfuerzo | Notas |
|----|-----------|--------|:---:|:---:|-------|
| [ ] A1 | **Sesión 23: Control de Surtido y Producción** | S22 | 22→23 | **3-5 días** | 🔥 Clientes perdiendo 20% de ventas. 3 entregables: `imprimir_remision_pendientes.php`, match de inventario, lector con IA. |
| [ ] A2 | **Prueba impresión ticket 58mm** | S12 | 12→23 (11 sesiones) | 1 h | Pendiente zombi. Solo probar. |
| [ ] A3 | **Verificar indexación real en Search Console** (235 URLs + 2 artículos nuevos) | S18 | 18→23 | 15 min | Monitoreo. |
| [ ] A4 | **Subir sitemap actualizado a Search Console** (2 artículos S22) | S22 | 22→23 | 15 min | Consecuencia de A3. |
| [ ] A5 | **Sincronizar 8 archivos del repo** que difieren desde 4-5 oct (auditoria, clientes, configuracion, gastos_operativos, inventario, produccion, reportes, enviar.php) | S14 | 14→21 | 1-2 h | Riesgo de divergencia repo ↔ producción. |
| [ ] A6 | **Verificar cPanel: uptime 95+, enlaces rotos 100/100** | S20 | 20→23 | 10 min | Confirmar fixes del 14 oct. |
| [ ] A7 | **Verificar Search Console: schema → 0 errores** | S20 | 20→23 | 10 min | Fix CreativeWork del 14 oct. |

---

## 🟡 MEDIA — Mejora continua

| ID | Pendiente | Origen | Sesiones abierto | Esfuerzo | Notas |
|----|-----------|--------|:---:|:---:|-------|
| [ ] M1 | **2FA en login (TOTP)** | S1 | 1→23 (22 días) | 4-6 h | Pendiente más viejo después de C1. |
| [ ] M2 | **Blog: 2-3 artículos nuevos/mes** | S18 | 18→23 | continuo | Contenido fresco = SEO sostenido. |
| [ ] M3 | **Fotos reales + testimonios de clientes** | S18 | 18→23 | depende | Mejora conversión y E-E-A-T. |
| [ ] M4 | **Schema.org Review / aggregateRating** | S18 | 18→23 | 1-2 h | Complementa CreativeWork actual. |
| [ ] M5 | **Auditoría de otros módulos para "categoría en móvil"** | S21 | 21→23 | 2-3 h | Replicar fix de compras en inventario, materiales, etc. |
| [ ] M6 | **Optimización mobile adicional** (target 80+) | S18 | 18→23 | 3-5 h | Tailwind sin purgar (~100KB), catálogo JS carga 225 productos, Hero 2 blur, Google Fonts 4 pesos. |
| [ ] M7 | **Módulo Ingresos: pestaña "Saldos por cliente"** | S6 | 6→23 | 2 h | Query ya existe (`$saldos`), solo renderizar. |
| [ ] M8 | **Exportar CSV de Ingresos** | S6 | 6→23 | 1 h | Similar a `exportar_compras_csv.php`. |
| [ ] M9 | **Fix `$_SESSION['admin_id']` no existe** → `usuario_id` siempre = 1 | S6 | 6→23 | 15 min | 1 línea en `login_admin.php`. Todo se registra como Manuel. |
| [ ] M10 | **Fix `$_SESSION['admin_nombre']`** | S6 | 6→23 | 15 min | Consecuencia de M9. |
| [ ] M11 | **Conexión lazy en `conexion.php`** | S14 | 14→23 | 1 h | Marginal. |

---

## 🟢 BAJA — Housekeeping / Deuda técnica

| ID | Pendiente | Origen | Sesiones abierto | Esfuerzo | Notas |
|----|-----------|--------|:---:|:---:|-------|
| [ ] B1 | **Limpiar ~15 `.bak_*` de header.php / footer.php** | S14 | 14→23 | 15 min | Mover a `~/archive_*/`. |
| [ ] B2 | **Convención anti-`.bak_*`** (documento + hook) | S5 | 5→23 | 1 h | Sprint 6.2. El hábito persiste. |
| [ ] B3 | **Script de sync repo ↔ producción** | S5 | 5→23 | 2 h | Sprint 6.3 opcional. |
| [ ] B4 | **Limpiar `.htaccess` legacy de WP** en `~/public_html/.htaccess` | S4 | 4→23 | 1 h | No rompe nada. |
| [ ] B5 | **Cuarentena WordPress legacy** en `~/pinatasbolita.com/` (~50MB) | S5 | 5→23 | 30 min | No expuesto por HTTP. |
| [ ] B6 | **Cuarentena `.bak_*` en `~/public_html/` raíz** (7 archivos) + `.htaccess.bk` | S5 | 5→23 | 15 min | |
| [ ] B7 | **Verificar los 26 archivos legacy v1** en `public_html/` raíz | S5 | 5→23 | 1 h | ¿Alguno en uso? |
| [ ] B8 | **Verificar si `_schema2.php` sigue en uso** | S5 | 5→23 | 15 min | Ya movido en S6. Confirmar. |
| [ ] B9 | **Limpiar archivos basura en `~`** (`,`, `0,`, `=`, `←`, `2026-10-17,`, `va`, `Strict,`, etc.) | S4 recurrente | 4→hoy | 10 min | **18 oct: siguen apareciendo.** |
| [ ] B10 | **CWV reales** (esperar datos de campo) | S18 | 18→23 | esperar | 2-4 semanas de tráfico. |
| [ ] B11 | **Cloudflare Turnstile** (en lugar de CAPTCHA suma) | S5 | 5→23 | 2-3 h | Opcional, mejora anti-bot. |
| [ ] B12 | **Renombrar más archivos con espacios/acentos** si quedan | S19 | 19→23 | variable | 12 ya hechos en S19. |
| [ ] B13 | **Módulo Ingresos: adjuntar comprobantes** | S6 | 6→23 | 4-6 h | Requiere tabla `pago_adjuntos`. |
| [ ] B14 | **Notificación email al registrar pago grande** | S6 | 6→23 | 2 h | Opcional. |
| [ ] B15 | **Auditoría de otros endpoints** (verificar CSRF restantes) | S13 | 13→23 | 3 h | Baja. |
| [ ] B16 | **Mapeo completo de 235 URLs en Search Console** (rich results) | S18 | 18→23 | 1 h | Puntual. |

---

## 📈 Resumen

| Prioridad | Items abiertos | Esfuerzo total estimado |
|-----------|:--------------:|:-----------------------:|
| 🔴 CRÍTICO | 4 | ~2 semanas |
| 🟠 ALTA | 7 | 1-2 semanas (incluye Sesión 23) |
| 🟡 MEDIA | 11 | 2-3 semanas |
| 🟢 BAJA | 16 | 2-4 semanas (mucho "horas sueltas") |
| **TOTAL** | **38** | — |

**Los 3 que más duelen hoy:**
1. **C1** — Password MySQL abierto hace 22 días (riesgo real).
2. **A1** — Sesión 23 (20% de ventas perdidas → dinero).
3. **A2** — Ticket 58mm (11 sesiones zombi, solo falta probar).

---

## Historial de cierres

_(Vacío al crear el documento.)_

_Fin del backlog. Actualizar al cerrar items._
