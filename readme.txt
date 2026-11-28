=== Hanaq Bot ===
Contributors: hanaq
Tags: chatbot, asistente virtual, ia, gemini, woocommerce, leads
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 3.0.0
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
* Se puede abrir desde cualquier botón con la clase CSS `hanaqbot-open` o el
  atributo `data-hanaqbot-open`.

== Instalación ==

1. Sube la carpeta `hanaq-bot` a `/wp-content/plugins/` (o instala el .zip desde
   Plugins > Añadir nuevo > Subir plugin).
2. Activa el plugin.
3. Ve a "Hanaq Bot" en el menú del admin y configura:
   - Pestaña IA: pega tu API Key de Google Gemini.
   - Pestaña General: nombre, foto, colores, saludo.
   - Pestaña Base de conocimiento: describe tu negocio y agrega FAQ.
4. Visita el sitio: el asistente aparece abajo a la derecha.

== Changelog ==

= 3.0.0 =
* Reescritura genérica multi-negocio. Nombre "Hanaq Bot".
* Eliminado el módulo de Transparencia y la dependencia de ACF.
* Nuevo gestor de campos de producto propio.
* Base de conocimiento y prompt totalmente configurables.

== Soporte ==

Desarrollado por HANAQ — https://hanaq.ec — info@hanaq.ec
