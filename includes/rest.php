<?php
/**
 * Endpoint REST y conexión con Google Gemini.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'rest_api_init', 'hanaqbot_registrar_rest' );
function hanaqbot_registrar_rest() {
    register_rest_route( HANAQBOT_REST_NS, '/query', array(
        'methods'             => 'POST',
        'callback'            => 'hanaqbot_process_query',
        'permission_callback' => '__return_true',
    ) );
}

/**
 * Identificador de rate-limit basado en IP (hash, sin guardar la IP en claro).
 */
function hanaqbot_rate_key() {
    $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '0.0.0.0';
    return 'hanaqbot_rl_' . md5( $ip );
}

/**
 * Procesa una consulta del chat.
 */
function hanaqbot_process_query( WP_REST_Request $request ) {

    // --- Asistente apagado: no se gasta cuota aunque alguien llame directo al endpoint
    //     (o una página en caché todavía cargue el widget). ---
    if ( ! hanaqbot_agente_activo() ) {
        return new WP_REST_Response(
            array(
                'respuesta' => 'El asistente no está disponible en este momento.',
                'status'    => 'error',
            ),
            503
        );
    }

    // --- Rate limiting por IP/hora ---
    $limite = (int) get_option( 'hanaqbot_rate_limit', 30 );
    if ( $limite > 0 ) {
        $key   = hanaqbot_rate_key();
        $count = (int) get_transient( $key );
        if ( $count >= $limite ) {
            return new WP_REST_Response(
                array(
                    'respuesta' => 'Has alcanzado el límite de mensajes por hora. Intenta más tarde o contáctanos por correo.',
                    'status'    => 'error',
                ),
                429
            );
        }
        set_transient( $key, $count + 1, HOUR_IN_SECONDS );
    }

    // --- Lectura del cuerpo (JSON crudo para no alterar el historial) ---
    $raw    = $request->get_body();
    $params = json_decode( $raw, true );
    if ( ! is_array( $params ) ) {
        $params = array();
    }

    $mensaje   = isset( $params['mensaje'] ) ? sanitize_text_field( $params['mensaje'] ) : '';
    $historial = isset( $params['historial'] ) && is_array( $params['historial'] ) ? $params['historial'] : array();
    $contexto  = isset( $params['contexto_pagina'] ) && is_array( $params['contexto_pagina'] ) ? $params['contexto_pagina'] : null;

    if ( '' === $mensaje ) {
        return new WP_Error( 'no_message', 'Mensaje vacío', array( 'status' => 400 ) );
    }

    if ( '' === trim( (string) get_option( 'hanaqbot_api_key', '' ) ) ) {
        return array(
            'respuesta' => '⚠️ El asistente aún no está configurado (falta la API Key).',
            'status'    => 'error',
        );
    }

    // --- Prompt del sistema ---
    $system_instruction = hanaqbot_build_system_prompt( $contexto );

    // --- Reconstrucción del historial para Gemini ---
    $contents = array();
    if ( ! empty( $historial ) ) {
        $recorte = array_slice( $historial, -12 ); // máximo 12 turnos
        foreach ( $recorte as $msg ) {
            if ( isset( $msg['role'], $msg['parts'] ) && is_array( $msg['parts'] ) ) {
                $parts = array();
                foreach ( $msg['parts'] as $p ) {
                    if ( isset( $p['text'] ) ) {
                        $parts[] = array( 'text' => (string) $p['text'] );
                    }
                }
                if ( ! empty( $parts ) ) {
                    $contents[] = array(
                        'role'  => ( 'model' === $msg['role'] ) ? 'model' : 'user',
                        'parts' => $parts,
                    );
                }
            }
        }
    }
    if ( empty( $contents ) ) {
        $contents[] = array(
            'role'  => 'user',
            'parts' => array( array( 'text' => $mensaje ) ),
        );
    }

    // --- Llamada a Gemini ---
    $respuesta_ia = hanaqbot_gemini_generar( $system_instruction, $contents, array( 'timeout' => 20 ) );

    if ( is_wp_error( $respuesta_ia ) ) {
        if ( 'hanaqbot_conexion' === $respuesta_ia->get_error_code() ) {
            return array(
                'respuesta' => 'Error de conexión con el servidor de IA. Intenta de nuevo.',
                'status'    => 'error',
            );
        }
        return array(
            'respuesta' => '⚠️ Error de IA: ' . esc_html( $respuesta_ia->get_error_message() ),
            'status'    => 'error',
        );
    }

    // --- Detección y guardado de leads ---
    if ( preg_match( '/\[LEAD\](.*?)\[\/LEAD\]/is', $respuesta_ia, $m ) ) {
        hanaqbot_procesar_lead( $m[1], $contexto );
        $respuesta_ia = str_replace( $m[0], '', $respuesta_ia );
    }

    return array(
        'respuesta'     => wp_kses_post( wpautop( trim( $respuesta_ia ) ) ),
        'respuesta_raw' => $respuesta_ia,
        'status'        => 'success',
    );
}

/**
 * Parsea el contenido de la etiqueta [LEAD], lo guarda y lo envía por correo.
 *
 * @param string     $contenido  "Nombre: X, Correo: Y, Tel: Z"
 * @param array|null $contexto   Contexto de la página.
 */
function hanaqbot_procesar_lead( $contenido, $contexto = null ) {
    $nombre = $correo = $tel = '';

    if ( preg_match( '/Nombre:\s*(.*?)(,|$)/i', $contenido, $x ) ) {
        $nombre = trim( $x[1] );
    }
    if ( preg_match( '/(Correo|Email|Mail):\s*(.*?)(,|$)/i', $contenido, $x ) ) {
        $correo = trim( $x[2] );
    }
    if ( preg_match( '/(Tel|Teléfono|Telefono|Celular|WhatsApp):\s*(.*?)(,|$)/i', $contenido, $x ) ) {
        $tel = trim( $x[2] );
    }

    $origen = ( is_array( $contexto ) && ! empty( $contexto['url'] ) ) ? $contexto['url'] : '';

    // Guardar en la base de datos.
    hanaqbot_guardar_lead( array(
        'nombre'     => $nombre,
        'email'      => $correo,
        'telefono'   => $tel,
        'mensaje'    => trim( $contenido ),
        'origen_url' => $origen,
    ) );

    // Enviar por correo.
    $destino  = get_option( 'hanaqbot_email_ventas', get_option( 'admin_email' ) );
    $bot_name = get_option( 'hanaqbot_nombre', 'Asistente' );
    $empresa  = hanaqbot_nombre_empresa();

    $cuerpo  = "Nuevo contacto captado por el asistente {$bot_name} de {$empresa}:\n\n";
    $cuerpo .= "Nombre: {$nombre}\n";
    $cuerpo .= "Correo: {$correo}\n";
    $cuerpo .= "Teléfono: {$tel}\n";
    if ( $origen ) {
        $cuerpo .= "Página: {$origen}\n";
    }
    $cuerpo .= "\nContáctalo a la brevedad.";

    wp_mail( $destino, '🚀 Nuevo lead — ' . $empresa, $cuerpo );
}
