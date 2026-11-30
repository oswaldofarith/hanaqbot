<?php
/**
 * Cliente mínimo de Google Gemini compartido por el chat y el módulo SEO.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Modelo configurado. Si el guardado ya no está en la lista de modelos
 * disponibles (p. ej. una versión retirada de una instalación anterior), se usa
 * el modelo por defecto en lugar de llamar a uno que puede no existir.
 */
function hanaqbot_gemini_modelo() {
    $modelo = (string) get_option( 'hanaqbot_modelo_ia', HANAQBOT_MODELO_DEFECTO );
    return array_key_exists( $modelo, hanaqbot_modelos_disponibles() ) ? $modelo : HANAQBOT_MODELO_DEFECTO;
}

/**
 * Llama a generateContent y devuelve el texto de la respuesta.
 *
 * @param string $system   Instrucciones del sistema.
 * @param array  $contents Turnos en formato Gemini: [ ['role'=>'user','parts'=>[['text'=>'...']]], ... ].
 * @param array  $args     Opcional: 'generationConfig' (array), 'timeout' (int, segundos).
 * @return string|WP_Error Texto generado, o WP_Error con código:
 *                         hanaqbot_sin_api_key | hanaqbot_conexion | hanaqbot_ia.
 */
function hanaqbot_gemini_generar( $system, $contents, $args = array() ) {
    $api_key = trim( (string) get_option( 'hanaqbot_api_key', '' ) );
    if ( '' === $api_key ) {
        return new WP_Error( 'hanaqbot_sin_api_key', __( 'Falta la API Key de Google Gemini (pestaña IA).', 'hanaq-bot' ) );
    }

    $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . hanaqbot_gemini_modelo() . ':generateContent';

    $body = array(
        'system_instruction' => array(
            'parts' => array( array( 'text' => (string) $system ) ),
        ),
        'contents' => $contents,
    );
    if ( ! empty( $args['generationConfig'] ) && is_array( $args['generationConfig'] ) ) {
        $body['generationConfig'] = $args['generationConfig'];
    }

    // La clave va en cabecera y no en la URL, para que no quede en logs de proxies o del servidor.
    $resp = wp_remote_post( $endpoint, array(
        'headers' => array(
            'Content-Type'   => 'application/json',
            'x-goog-api-key' => $api_key,
        ),
        'body'    => wp_json_encode( $body ),
        'timeout' => isset( $args['timeout'] ) ? (int) $args['timeout'] : 20,
    ) );

    if ( is_wp_error( $resp ) ) {
        return new WP_Error( 'hanaqbot_conexion', $resp->get_error_message() );
    }

    $data  = json_decode( wp_remote_retrieve_body( $resp ), true );
    $texto = '';
    if ( isset( $data['candidates'][0]['content']['parts'] ) && is_array( $data['candidates'][0]['content']['parts'] ) ) {
        foreach ( $data['candidates'][0]['content']['parts'] as $part ) {
            // Los modelos con "thinking" pueden devolver partes de razonamiento: se descartan.
            if ( isset( $part['text'] ) && empty( $part['thought'] ) ) {
                $texto .= $part['text'];
            }
        }
    }

    if ( '' === trim( $texto ) ) {
        $err = isset( $data['error']['message'] ) ? $data['error']['message'] : __( 'Respuesta inválida del modelo.', 'hanaq-bot' );
        return new WP_Error( 'hanaqbot_ia', $err );
    }

    return $texto;
}

/**
 * Extrae un objeto JSON de la respuesta del modelo, tolerando bloques ```json.
 *
 * @param string $texto
 * @return array|null
 */
function hanaqbot_gemini_json( $texto ) {
    $texto = trim( (string) $texto );
    $texto = preg_replace( '/^```(?:json)?\s*|\s*```$/i', '', $texto );

    $data = json_decode( $texto, true );
    if ( is_array( $data ) ) {
        return $data;
    }

    // Último recurso: el primer {...} que aparezca en el texto.
    $ini = strpos( $texto, '{' );
    $fin = strrpos( $texto, '}' );
    if ( false !== $ini && false !== $fin && $fin > $ini ) {
        $data = json_decode( substr( $texto, $ini, $fin - $ini + 1 ), true );
        if ( is_array( $data ) ) {
            return $data;
        }
    }
    return null;
}
