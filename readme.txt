=== Hanaq Bot ===
Contributors: hanaq
Tags: chatbot, asistente virtual, ia, gemini, woocommerce, leads
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 3.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Asistente virtual con IA (Google Gemini) para cualquier negocio en WordPress. Base de conocimiento configurable, captación de leads y catálogo opcional de WooCommerce. No requiere ACF.

== Description ==

Hanaq Bot agrega un asistente virtual flotante a tu sitio. Es genérico: tú
ingresas la información de tu negocio (identidad, descripción, preguntas
frecuentes, enlace de contacto) y el bot responde con esos datos.

Características:

* Chatbot con IA de Google Gemini (modelo configurable).
* Base de conocimiento: descripción, personalidad, FAQ e información adicional.
* Catálogo opcional desde WooCommerce, enriquecido con campos personalizados
  propios (sin ACF).
* Captación de leads automática (se guardan y se envían por correo).
* Apertura automática del chat configurable, respuestas rápidas, colores,
  foto de perfil y textos personalizables.
* Límite de mensajes por hora para proteger tu cuota de API.
* SEO automático para productos de WooCommerce y páginas (y entradas, si lo
  activas): meta descripción a partir de la descripción del producto, título
  SEO con el nombre del negocio, Open Graph/Twitter, datos estructurados
  (negocio, página, migas de pan, artículo y producto con marca, GTIN,
  devoluciones y envío), noindex por página y texto alternativo automático.
* Caja «SEO — Hanaq Bot» en el editor: vista previa de Google, análisis con
  puntaje, generación del título y la meta descripción con IA, y propuesta de
  descripción optimizada que revisas antes de aplicar.
* Generación automática con IA al publicar (solo completa lo vacío) y proceso
  en lote para el contenido ya publicado.
* Convive con Yoast, Rank Math, All in One SEO, SEOPress y otros: los detecta,
  no duplica etiquetas y copia lo generado a sus campos cuando están vacíos.
* Se puede abrir desde cualquier botón con la clase CSS `hanaqbot-open` o el
  atributo `data-hanaqbot-open`.

== Instalación ==

1. Sube la carpeta `hanaq-bot` a `/wp-content/plugins/` (o instala el .zip desde
   Plugins > Añadir nuevo > Subir plugin).
2. Activa el plugin.
3. Ve a "Hanaq Bot" en el menú del admin y configura:
   - Pestaña General › Módulos: elige si usas el asistente, el SEO o ambos.
   - Pestaña IA: pega tu API Key de Google Gemini.
   - Pestaña General: nombre, foto, colores, saludo.
   - Pestaña Base de conocimiento: describe tu negocio y agrega FAQ.
   - Pestaña SEO: revisa dónde se aplica, el tipo de negocio y, si vendes
     productos, la marca, devoluciones y envío. Usa «Generar con IA lo que
     falta» para completar el contenido ya publicado.
4. Visita el sitio: el asistente aparece abajo a la derecha.

== Changelog ==

= 3.1.0 =
* Nuevo módulo SEO (pestaña SEO, caja en el editor, columna «SEO» en los listados).
* Interruptores en General › Módulos para activar o desactivar por separado el
  asistente virtual y el SEO automático, sin perder los ajustes ni los datos.
* El menú del admin y el título del panel de ajustes usan el logo de HANAQ.
* Modelos de IA disponibles: Gemini 4 Hydrogen, Gemini 3.8 Flash (por defecto)
  y Gemini 3.5 Flash-Lite. Si el sitio tenía guardado un modelo anterior, pasa
  automáticamente a Gemini 3.8 Flash.
* La API Key de Gemini se envía en una cabecera en lugar de en la URL.

= 3.0.0 =
* Reescritura genérica multi-negocio. Nombre "Hanaq Bot".
* Eliminado el módulo de Transparencia y la dependencia de ACF.
* Nuevo gestor de campos de producto propio.
* Base de conocimiento y prompt totalmente configurables.

== Soporte ==

Desarrollado por HANAQ — https://hanaq.ec — info@hanaq.ec
