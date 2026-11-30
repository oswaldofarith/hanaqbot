<?php
/**
 * Carga de assets en el frontend e inyección de la configuración al JS.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * ¿Está activo el asistente virtual (widget de chat + endpoint)?
 * Interruptor en Hanaq Bot › General › Módulos.
 */
function hanaqbot_agente_activo() {
    return (bool) (int) get_option( 'hanaqbot_agente_activo', 1 );
}

add_action( 'wp_enqueue_scripts', 'hanaqbot_enqueue_assets' );
function hanaqbot_enqueue_assets() {

    // No cargar el widget en el admin, en el editor de bloques ni si el asistente está apagado.
    if ( is_admin() || ! hanaqbot_agente_activo() ) {
        return;
    }

    wp_enqueue_style(
        'hanaqbot-style',
        HANAQBOT_URL . 'assets/css/style.css',
        array(),
        HANAQBOT_VERSION
    );

    // Colores configurables inyectados como variables CSS.
    $c_fondo = get_option( 'hanaqbot_color_primario', '#003366' );
    $c_texto = get_option( 'hanaqbot_color_texto', '#ffffff' );
    if ( '' === $c_fondo ) { $c_fondo = '#003366'; }
    if ( '' === $c_texto ) { $c_texto = '#ffffff'; }
    wp_add_inline_style(
        'hanaqbot-style',
        ":root{--hanaq-primary:{$c_fondo} !important;--hanaq-light:{$c_texto} !important;}"
    );

    wp_enqueue_script(
        'hanaqbot-script',
        HANAQBOT_URL . 'assets/js/app.js',
        array(),
        HANAQBOT_VERSION,
        true
    );

    // --- Datos para el JS ---
    $bot_name     = get_option( 'hanaqbot_nombre', 'Asistente' );
    $company_name = hanaqbot_nombre_empresa();

    $saludo_raw = get_option(
        'hanaqbot_saludo',
        '¡Hola! Soy {bot_name}, el asistente virtual de {company_name}. ¿En qué puedo ayudarte hoy?'
    );
    $saludo = str_replace(
        array( '{bot_name}', '{company_name}' ),
        array( $bot_name, $company_name ),
        $saludo_raw
    );

    $foto_db     = get_option( 'hanaqbot_foto_perfil' );
    $foto_segura = ! empty( $foto_db ) ? $foto_db : HANAQBOT_URL . 'assets/img/default-bot.svg';

    // Respuestas rápidas: una por línea → array.
    $quick_raw = (string) get_option( 'hanaqbot_quick_replies', '' );
    $quick     = array();
    if ( '' !== trim( $quick_raw ) ) {
        foreach ( preg_split( '/\r\n|\r|\n/', $quick_raw ) as $linea ) {
            $linea = trim( $linea );
            if ( '' !== $linea ) {
                $quick[] = $linea;
            }
        }
    }

    // Contexto de la página actual (producto WooCommerce).
    $current_product = null;
    $greeting_contextual = null;
    if ( function_exists( 'is_product' ) && is_product() ) {
        $producto = wc_get_product( get_the_ID() );
        if ( $producto ) {
            $precio_txt = $producto->get_price_html() ? wp_strip_all_tags( $producto->get_price_html() ) : '';
            $current_product = array(
                'nombre' => $producto->get_name(),
                'precio' => $precio_txt,
                'url'    => get_permalink( $producto->get_id() ),
            );
            $greeting_contextual = sprintf(
                /* translators: %1$s nombre del bot, %2$s nombre del producto */
                '¡Hola! Soy %1$s 😊 Veo que estás viendo <strong>%2$s</strong>. ¿Te ayudo con información, precio o disponibilidad?',
                esc_html( $bot_name ),
                esc_html( $producto->get_name() )
            );
        }
    }

    wp_localize_script( 'hanaqbot-script', 'hanaqbotData', array(
        'apiUrl'            => esc_url_raw( rest_url( HANAQBOT_REST_NS . '/query' ) ),
        'nonce'            => wp_create_nonce( 'wp_rest' ),
        'botName'          => esc_html( $bot_name ),
        'botPhoto'         => esc_url( $foto_segura ),
        'greeting'         => wp_kses_post( $saludo ),
        'greetingContextual' => $greeting_contextual ? wp_kses_post( $greeting_contextual ) : null,
        'estadoTexto'      => esc_html( get_option( 'hanaqbot_estado_texto', 'En línea' ) ),
        'microcopia'       => esc_html( get_option( 'hanaqbot_microcopia', '' ) ),
        'quickReplies'     => array_map( 'esc_html', $quick ),
        'currentProduct'   => $current_product,
        'autoAbrir'        => (int) get_option( 'hanaqbot_auto_abrir', 0 ) ? true : false,
        'autoAbrirSegundos'=> (int) get_option( 'hanaqbot_auto_abrir_segundos', 30 ),
    ) );
}
