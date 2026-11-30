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
│   ├── gemini.php         Cliente de Gemini compartido (hanaqbot_gemini_generar / _json)
│   ├── leads.php          Tabla {prefix}hanaqbot_leads, guardado, listado, export CSV
│   ├── knowledge.php      Base de conocimiento + construcción del prompt del sistema
│   ├── fields.php         Gestor de campos de producto SIN ACF (meta box + shortcode)
│   ├── seo.php            SEO: opciones, detección de otros plugins, <head>, JSON-LD, alt, sync
│   ├── seo-analisis.php   SEO: análisis on-page y puntaje 0-100
│   ├── seo-ia.php         SEO: generación con IA, auto al publicar (WP-Cron), AJAX, lote
│   ├── seo-admin.php      SEO: caja del editor, columna del listado, pestaña "SEO"
│   ├── settings.php       Panel con pestañas (Settings API)
│   ├── frontend.php       Enqueue + wp_localize_script (contrato de datos para app.js)
│   └── rest.php           Endpoint REST del chat + parseo de leads
├── assets/
│   ├── js/app.js          Widget de chat (vanilla JS)
│   ├── js/seo-admin.js    Caja SEO del editor + lote de la pestaña SEO (vanilla JS)
│   ├── css/style.css      Estilos del widget
│   ├── css/seo-admin.css  Estilos del módulo SEO en el admin
│   ├── img/default-bot.svg Avatar por defecto
│   ├── img/hanaq-menu.svg  Símbolo de HANAQ monocromo: ícono del menú del admin
│   └── img/hanaq-logo.svg  Símbolo de HANAQ a color: título del panel de ajustes
└── CLAUDE.md
```

## Convenciones (IMPORTANTES — mantener)

- **Prefijo único:** todo lleva `hanaqbot_` / `hanaqbot-` / `--hanaq-`.
  Nada de `innova*`.
- **Opciones:** `get_option('hanaqbot_*')`, todas registradas en el grupo
  `HANAQBOT_OPTION_GROUP` (constante) en `settings.php`.
- **Meta de producto:** prefijo `HANAQBOT_META_PREFIX` (`_hanaqbot_`).
- **Meta SEO:** prefijo `HANAQBOT_SEO_PREFIX` (`_hanaqbotseo_`), distinto para que
  un campo personalizado con clave `seo_*` no choque.
- **Gemini:** toda llamada pasa por `hanaqbot_gemini_generar()` (la API Key va en
  la cabecera `x-goog-api-key`, nunca en la URL).
- **Modelos:** solo los de `hanaqbot_modelos_disponibles()` (`settings.php`):
  `gemini-4-hydrogen`, `gemini-3.8-flash` y `gemini-3.5-flash-lite`. Por defecto
  `HANAQBOT_MODELO_DEFECTO` (`gemini-3.8-flash`). `hanaqbot_gemini_modelo()` y
  `hanaqbot_sanitize_modelo()` reemplazan cualquier valor fuera de la lista
  (p. ej. un modelo retirado guardado por una versión anterior) por el defecto.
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

- **Ícono del menú:** `hanaqbot_icono_menu()` (`settings.php`) pasa
  `assets/img/hanaq-menu.svg` a `add_menu_page` como data URI en base64. WordPress
  repinta sus atributos `fill` con los colores del esquema del admin, así que el
  SVG debe conservar `fill` en cada `<path>` (sin estilos ni gradientes). Si el
  archivo falta, se usa `dashicons-format-chat`. El título del panel usa
  `hanaq-logo.svg` (mismo símbolo, con los degradados de marca copiados
  completos en el archivo, sin `xlink:href`).
- **Módulos** (arriba de la pestaña General): `hanaqbot_agente_activo` (chat) y
  `hanaqbot_seo_activo` (SEO), ambos activos por defecto. Se consultan con
  `hanaqbot_agente_activo()` (`frontend.php`) y `hanaqbot_seo_activo()`
  (`seo.php`). Asistente apagado: no se encola el widget y el endpoint REST
  responde 503 sin llamar a Gemini (por si una página en caché aún lo carga).
  SEO apagado: no hay salida en el front, ni caja/columna en el admin, ni IA
  automática, y el AJAX del SEO responde 400. Los datos guardados se conservan.
  El interruptor del SEO está SOLO en General: cada opción debe aparecer una
  única vez en el formulario único, o los valores se pisan.
- Las pestañas **General, IA, Comportamiento, Base de conocimiento, SEO** son UN
  solo formulario del Settings API (evita que guardar una pestaña borre las otras).
  Las opciones SEO se registran en `settings.php` con los sanitizadores de
  `seo-admin.php` y los defaults de `hanaqbot_seo_defaults()`; en el front se leen
  con `hanaqbot_seo_opt()` (ahí no corre `register_setting`).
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

## Módulo SEO

Pestaña **SEO** + caja **«SEO — Hanaq Bot»** en productos/páginas (y entradas u
otros tipos si se marcan). Meta por entrada: `titulo`, `descripcion`, `keyword`,
`noindex`, `puntaje`, `origen` (manual|ia), `error` (último fallo de la IA
automática), `sync` (últimos valores copiados a un plugin externo).

- **Salida en el front** (`seo.php`): título (`pre_get_document_title`), meta
  descripción, Open Graph/Twitter, `wp_robots` (noindex), exclusión del sitemap
  nativo y JSON-LD en `wp_footer` prioridad 20 (Organization, WebSite, WebPage,
  BreadcrumbList, BlogPosting). Si no hay descripción propia se usa la
  descripción corta / extracto y luego los `<p>` del contenido.
- **Producto:** NO se imprime un Product propio; se enriquece el de WooCommerce
  con el filtro `woocommerce_structured_data_product` (galería, marca, GTIN,
  condición, devoluciones, envío). WebSite y BreadcrumbList se omiten si
  WooCommerce ya los generó (`WC()->structured_data->get_data()`).
- **Otros plugins SEO:** `hanaqbot_seo_plugin_externo()` detecta Yoast, Rank Math,
  AIOSEO, SEOPress, TSF, Slim SEO, Squirrly y el SEO integrado de BeTheme
  (`mfn_opts_get('mfn-seo')`). En modo `auto` Hanaq Bot no imprime nada del
  `<head>` ni JSON-LD propio; el análisis, la IA y el enriquecimiento del producto
  siguen. `hanaqbot_seo_sincronizar()` copia título/descripción/palabra clave a
  Yoast, Rank Math, SEOPress y TSF solo si su campo está vacío o aún tiene lo
  último que copió Hanaq Bot. Se ejecuta en `wp_after_insert_post` prioridad 999:
  desde WP 6.4 la revisión se crea en ese hook y Yoast reescribe sus campos al
  guardarla; con un hook anterior se pierde lo copiado.
- **IA** (`seo-ia.php`): al publicar/actualizar sin título o meta se programa
  `hanaqbot_seo_auto_generar` en WP-Cron (escalonado) y solo se rellenan campos
  vacíos. En el editor, los botones llaman por AJAX y NO guardan (el usuario
  guarda). La propuesta de descripción se filtra con `hanaqbot_seo_ia_limpiar_html()`.
- **Análisis** (`seo-analisis.php`): una sola implementación en PHP; el JS la
  llama por AJAX con lo que hay en el editor sin guardar.
- Filtros para extender: `hanaqbot_seo_plugin_externo`, `hanaqbot_seo_contenido`
  (p. ej. otros constructores), `hanaqbot_seo_contexto`, `hanaqbot_seo_meta_tags`,
  `hanaqbot_seo_schema`.

## Pendientes / ideas futuras

- Migración opcional de datos desde instalaciones antiguas (hoy NO se hace).
- Multicanal (WhatsApp/Instagram) + app dedicada: es el upsell "HANAQ Pro"
  (pestaña Soporte), no está implementado en el core.
- Internacionalización: faltan los archivos `.pot/.po/.mo`.
- Tests y entorno local (wp-env / Local) recomendados antes de tocar producción.
- SEO: verificar con un sitio real BeTheme + WooCommerce + Yoast/Rank Math (se
  probó con WordPress 6.5 y un simulador de WooCommerce/Yoast/Gemini). Pendiente
  confirmar la clave `mfn-seo` de BeTheme y su meta `mfn-page-items-seo`.
- SEO: sitemap propio, redirecciones 301 y SEO de categorías editable (hoy usan
  la descripción de la categoría).

## Reglas al editar

- Correr `php -l` en cada archivo PHP tocado.
- No reintroducir ACF ni el módulo de Transparencia (se eliminaron a propósito).
- Mantener el plugin genérico: cualquier dato de un negocio concreto va a
  ajustes, nunca al código.
