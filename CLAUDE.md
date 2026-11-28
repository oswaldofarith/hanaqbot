# Hanaq Bot — Guía para Claude Code

Contexto del proyecto para continuar el desarrollo en Claude Code.

## Qué es

Plugin de WordPress que agrega un asistente virtual (chatbot con IA de Google
Gemini) a **cualquier** negocio. Es **genérico**: toda la información del negocio
se ingresa desde el panel de ajustes, no está escrita en el código.

- **Autor / agencia:** HANAQ (https://hanaq.ec)
- **Stack objetivo:** WordPress + BeTheme + WooCommerce
- **No requiere ACF.**
- Reconstruido desde una versión anterior ("Innovabot", atada a venta de
  posgrados). **No debe quedar ninguna referencia a Innova ni a ese rubro.**

## Arquitectura

```
hanaq-bot/
├── hanaq-bot.php          Bootstrap: constantes, includes, activación (tabla leads)
├── includes/
│   ├── leads.php          Tabla {prefix}hanaqbot_leads, guardado, listado, export CSV
│   ├── knowledge.php      Base de conocimiento + construcción del prompt del sistema
│   ├── fields.php         Gestor de campos de producto SIN ACF (meta box + shortcode)
│   ├── settings.php       Panel con pestañas (Settings API)
│   ├── frontend.php       Enqueue + wp_localize_script (contrato de datos para app.js)
│   └── rest.php           Endpoint REST + llamada a Gemini + parseo de leads
├── assets/
│   ├── js/app.js          Widget de chat (vanilla JS)
│   ├── css/style.css      Estilos del widget
│   └── img/default-bot.svg Avatar por defecto
└── CLAUDE.md
```

## Convenciones (IMPORTANTES — mantener)

- **Prefijo único:** todo lleva `hanaqbot_` / `hanaqbot-` / `--hanaq-`.
  Nada de `innova*`.
- **Opciones:** `get_option('hanaqbot_*')`, todas registradas en el grupo
  `HANAQBOT_OPTION_GROUP` (constante) en `settings.php`.
- **Meta de producto:** prefijo `HANAQBOT_META_PREFIX` (`_hanaqbot_`).
- **REST namespace:** constante `HANAQBOT_REST_NS` (`hanaqbot/v1`).
- **Capacidad admin:** constante `HANAQBOT_CAP` (`manage_options`).
- **Idioma del código y la UI:** español. Text domain `hanaq-bot`.
- **Seguridad:** `esc_*` en salida, `sanitize_*` en entrada, `wp_nonce_field` /
  `check_admin_referer` en formularios admin, `wp_verify_nonce` en la meta box.

## Contrato front-end ↔ back-end

`frontend.php` inyecta `hanaqbotData` con estas claves que `app.js` consume:
`apiUrl, nonce, botName, botPhoto, greeting, greetingContextual, estadoTexto,
microcopia, quickReplies, currentProduct, autoAbrir, autoAbrirSegundos`.

`app.js` hace POST a `apiUrl` con `{ mensaje, historial, contexto_pagina }` y
espera `{ respuesta (HTML), respuesta_raw, status }`. Códigos 429 (rate limit)
y 403 (sesión) se manejan en el cliente.

## Detalles del panel

- Las pestañas **General, IA, Comportamiento, Base de conocimiento** son UN solo
  formulario del Settings API (evita que guardar una pestaña borre las otras).
- **Campos** y **Leads** se guardan/exportan por `admin-post.php` con sus
  propios nonces.
- Checkbox `hanaqbot_auto_abrir`: usa `<input type="hidden" value="0">` antes del
  checkbox para persistir el estado desmarcado.

## Captación de leads

La IA, cuando el usuario entrega sus datos, añade al final
`[LEAD]Nombre: X, Correo: Y, Tel: Z[/LEAD]`. `rest.php` lo detecta, lo quita del
texto visible, guarda el lead en la BD y lo envía por correo.

## Campos de producto (reemplazo de ACF)

El negocio define campos en la pestaña **Campos** (clave, etiqueta, tipo, sufijo).
Se guardan en la opción `hanaqbot_campos`. Se renderizan como meta box nativa en
el producto y se imprimen con `[hanaq_campo campo="clave"]`. El bot los inyecta
en el catálogo.

## Pendientes / ideas futuras

- Migración opcional de datos desde instalaciones antiguas (hoy NO se hace).
- Multicanal (WhatsApp/Instagram) + app dedicada: es el upsell "HANAQ Pro"
  (pestaña Soporte), no está implementado en el core.
- Internacionalización: faltan los archivos `.pot/.po/.mo`.
- Tests y entorno local (wp-env / Local) recomendados antes de tocar producción.

## Reglas al editar

- Correr `php -l` en cada archivo PHP tocado.
- No reintroducir ACF ni el módulo de Transparencia (se eliminaron a propósito).
- Mantener el plugin genérico: cualquier dato de un negocio concreto va a
  ajustes, nunca al código.
