<?php
/**
 * Plugin Name:       Hanaq Bot
 * Plugin URI:        https://hanaq.ec
 * Description:       Asistente virtual / chatbot con IA (Google Gemini) para cualquier negocio en WordPress. Base de conocimiento configurable, captación de leads y catálogo opcional de WooCommerce. No requiere ACF.
 * Version:           3.1.0
 * Author:            HANAQ
 * Author URI:        https://hanaq.ec
 * License:           GPL-2.0-or-later
 * Text Domain:       hanaq-bot
 *
 * Hanaq Bot es un plugin genérico: cada negocio ingresa su propia información
 * (identidad del bot, descripción, preguntas frecuentes, catálogo) desde el
 * panel de ajustes, sin que el código esté atado a ningún rubro en particular.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ========================================================================
// CONSTANTES GLOBALES
// ========================================================================
define( 'HANAQBOT_VERSION', '3.1.0' );
define( 'HANAQBOT_FILE', __FILE__ );
define( 'HANAQBOT_DIR', plugin_dir_path( __FILE__ ) );
define( 'HANAQBOT_URL', plugin_dir_url( __FILE__ ) );
define( 'HANAQBOT_BASENAME', plugin_basename( __FILE__ ) );

// Grupo de opciones del Settings API.
define( 'HANAQBOT_OPTION_GROUP', 'hanaqbot_opciones' );

// Namespace del endpoint REST.
define( 'HANAQBOT_REST_NS', 'hanaqbot/v1' );

// Modelo de Gemini por defecto (debe estar en hanaqbot_modelos_disponibles()).
define( 'HANAQBOT_MODELO_DEFECTO', 'gemini-3.8-flash' );

// Capacidad requerida para administrar el plugin.
if ( ! defined( 'HANAQBOT_CAP' ) ) {
    define( 'HANAQBOT_CAP', 'manage_options' );
}

// Tabla de leads (se antepone el prefijo de la instalación en tiempo de uso).
define( 'HANAQBOT_LEADS_TABLE', 'hanaqbot_leads' );

// Prefijo de las meta keys de los campos personalizados de producto.
define( 'HANAQBOT_META_PREFIX', '_hanaqbot_' );

// Prefijo de las meta keys del módulo SEO (distinto del anterior para que un
// campo personalizado con clave "seo_..." no choque con ellas).
define( 'HANAQBOT_SEO_PREFIX', '_hanaqbotseo_' );

// ========================================================================
// CARGA DE MÓDULOS
// ========================================================================
require_once HANAQBOT_DIR . 'includes/gemini.php';
require_once HANAQBOT_DIR . 'includes/leads.php';
require_once HANAQBOT_DIR . 'includes/knowledge.php';
require_once HANAQBOT_DIR . 'includes/fields.php';
require_once HANAQBOT_DIR . 'includes/seo.php';
require_once HANAQBOT_DIR . 'includes/seo-analisis.php';
require_once HANAQBOT_DIR . 'includes/seo-ia.php';
require_once HANAQBOT_DIR . 'includes/seo-admin.php';
require_once HANAQBOT_DIR . 'includes/settings.php';
require_once HANAQBOT_DIR . 'includes/frontend.php';
require_once HANAQBOT_DIR . 'includes/rest.php';

// ========================================================================
// ACTIVACIÓN / DESACTIVACIÓN
// ========================================================================
register_activation_hook( __FILE__, 'hanaqbot_on_activate' );
function hanaqbot_on_activate() {
    // Crea la tabla de leads si WooCommerce/WordPress están listos.
    hanaqbot_crear_tabla_leads();

    // Sembrar defaults sensatos solo si el plugin se instala por primera vez.
    if ( false === get_option( 'hanaqbot_nombre', false ) ) {
        add_option( 'hanaqbot_nombre', 'Asistente' );
    }
    if ( false === get_option( 'hanaqbot_saludo', false ) ) {
        add_option( 'hanaqbot_saludo', '¡Hola! Soy {bot_name}, el asistente virtual de {company_name}. ¿En qué puedo ayudarte hoy?' );
    }

    flush_rewrite_rules();
}

register_deactivation_hook( __FILE__, 'hanaqbot_on_deactivate' );
function hanaqbot_on_deactivate() {
    flush_rewrite_rules();
}

// ========================================================================
// ENLACE "AJUSTES" EN LA LISTA DE PLUGINS
// ========================================================================
add_filter( 'plugin_action_links_' . HANAQBOT_BASENAME, 'hanaqbot_enlaces_accion_plugin' );
function hanaqbot_enlaces_accion_plugin( $links ) {
    $enlace = '<a href="' . esc_url( admin_url( 'admin.php?page=hanaqbot-settings' ) ) . '">' . esc_html__( 'Ajustes', 'hanaq-bot' ) . '</a>';
    array_unshift( $links, $enlace );
    return $links;
}
