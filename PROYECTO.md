
---

## Sesión 22 — Nuevos artículos en el Blog y Optimización
**Fecha:** 17 de Octubre de 2026
**Estado:** ✅ Completado

### Logros de la sesión:
1. **Artículo 1:** "Cómo se rompen las piñatas en 50 países" (Video de YouTube).
2. **Artículo 2:** "Halloween y Día de Muertos en México" (4 videos propios + 3 imágenes).
3. **Optimización:** Conversión de imágenes a WebP con ImageMagick.
4. **Respaldos:** Archivo `.tar.gz` generado en el home y commit en Git.

### Pendientes para la próxima sesión:
- Subir el sitemap actualizado a Search Console (para indexar los 2 artículos nuevos).
- Revisar si Google ya indexó los artículos del blog.

---

## 🚨 REQUERIMIENTO CRÍTICO PARA SESIÓN 23: Control de Surtido y Producción
**Problema detectado:** Clientes perdiendo hasta 20% de ventas por entregas incompletas y falta de aviso de lo que queda pendiente.
**Objetivo:** Desarrollar herramientas internas para automatizar el cruce de inventario y la asignación a producción, sin mensajes automáticos al cliente.

### Nuevas Funcionalidades a Desarrollar:
1. **`imprimir_remision_pendientes.php`**
   - Crear un NUEVO archivo (dejar intacto `imprimir_remision.php`).
   - Misma presentación visual (diseño limpio).
   - Agregar una sección de "Pedidos Pendientes en Producción".
   - Texto exacto requerido: *"Tu pedido de las piñatas que no se surtieron está en producción y se entregará aproximadamente un máximo de 3 a 5 días hábiles."*

2. **Módulo de "Match" de Inventario (Web y Manual)**
   - Al recibir un pedido (Web o capturado manual), el sistema debe cruzar los nombres con el inventario.
   - Separar automáticamente: **"Listos para entrega"** vs **"Enviar a producción"**.
   - Homologación de nombres (ej. "Spiderman" -> "Spiderman D" de la BD).

3. **Lector de Pedidos (IA)**
   - Interfaz para subir fotos del cuaderno o pegar texto de WhatsApp.
   - El sistema interpreta la lista y la cruza con el inventario sin intervención manual.

**Fecha de inicio:** Sesión 23.

---

## 🚨 REQUERIMIENTO CRÍTICO PARA SESIÓN 23: Control de Surtido y Producción
**Problema detectado:** Clientes perdiendo hasta 20% de ventas por entregas incompletas y falta de aviso de lo que queda pendiente.
**Objetivo:** Desarrollar herramientas internas para automatizar el cruce de inventario y la asignación a producción, sin mensajes automáticos al cliente.

### Nuevas Funcionalidades a Desarrollar:
1. **`imprimir_remision_pendientes.php`**
   - Crear un NUEVO archivo (dejar intacto `imprimir_remision.php`).
   - Misma presentación visual (diseño limpio).
   - Agregar una sección de "Pedidos Pendientes en Producción".
   - Texto exacto requerido: *"Tu pedido de las piñatas que no se surtieron está en producción y se entregará aproximadamente un máximo de 3 a 5 días hábiles."*

2. **Módulo de "Match" de Inventario (Web y Manual)**
   - Al recibir un pedido (Web o capturado manual), el sistema debe cruzar los nombres con el inventario.
   - Separar automáticamente: **"Listos para entrega"** vs **"Enviar a producción"**.
   - Homologación de nombres (ej. "Spiderman" -> "Spiderman D" de la BD).

3. **Lector de Pedidos (IA)**
   - Interfaz para subir fotos del cuaderno o pegar texto de WhatsApp.
   - El sistema interpreta la lista y la cruza con el inventario sin intervención manual.

**Fecha de inicio:** Sesión 23.
