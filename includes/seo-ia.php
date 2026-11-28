<?php
/**
 * Módulo SEO — generación con IA (Google Gemini).
 *
 * - Título SEO, meta descripción y palabra clave a partir del contenido.
 * - Propuesta de descripción optimizada (el usuario la revisa y decide aplicarla).
 * - Generación automática al publicar, solo para los campos vacíos (WP-Cron,
 *   para no frenar el guardado).
 * - Procesamiento en lote desde la pestaña SEO.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Describe la entrada en texto para el modelo.
 */
function hanaqbot_seo_ia_describir( $d, $max_contenido = 6000 ) {
    $tipos = array(
        'product' => 'Producto de una tienda en línea',
        'page'    => 'Página del sitio web',
        'post'    => 'Artículo del blog',
    );
    $tipo = isset( $tipos[ $d['tipo'] ] ) ? $tipos[ $d['tipo'] ] : 'Contenido del sitio web';

    $t  = "Tipo de contenido: {$tipo}\n";
    $t .= 'Negocio: ' . hanaqbot_nombre_empresa() . "\n";
    $desc_negocio = trim( (string) get_option( 'hanaqbot_descripcion', '' ) );
    if ( '' !== $desc_negocio ) {
        $t .= 'A qué se dedica el negocio: ' . hanaqbot_seo_recortar( $desc_negocio, 400 ) . "\n";
    }
    $t .= 'Nombre / título actual: ' . $d['titulo'] . "\n";
    if ( ! empty( $d['url'] ) ) {
        $t .= 'URL: ' . $d['url'] . "\n";
    }

    if ( is_array( $d['producto'] ) ) {
        $p = $d['producto'];
        if ( ! empty( $p['categorias'] ) ) {
            $t .= 'Categorías: ' . implode( ', ', $p['categorias'] ) . "\n";
        }
        if ( '' !== $p['precio_txt'] ) {
            $t .= 'Precio: ' . $p['precio_txt'] . "\n";
        }
        if ( '' !== $p['marca'] ) {
            $t .= 'Marca: ' . $p['marca'] . "\n";
        }
        foreach ( array_merge( $p['atributos'], $p['campos'] ) as $etiqueta => $valor ) {
            $t .= $etiqueta . ': ' . $valor . "\n";
        }
    }

    $corta = hanaqbot_seo_texto_plano( $d['extracto'] );
    if ( '' !== $corta ) {
        $t .= ( 'product' === $d['tipo'] ? 'Descripción corta: ' : 'Extracto: ' ) . hanaqbot_seo_recortar( $corta, 1000 ) . "\n";
    }

    $contenido = hanaqbot_seo_texto_plano( $d['contenido'] );
    if ( '' !== $contenido ) {
        $t .= "Contenido:\n" . hanaqbot_seo_recortar( $contenido, $max_contenido ) . "\n";
    }

    $kw = hanaqbot_seo_linea( $d['keyword'] );
    if ( '' !== $kw ) {
        $t .= "Palabra clave elegida por el usuario: {$kw}\n";
    }
    return $t;
}

/**
 * Genera palabra clave, título SEO y meta descripción.
 *
 * @param array $d Datos de la entrada (hanaqbot_seo_datos_post, opcionalmente con cambios sin guardar).
 * @return array|WP_Error palabra_clave, titulo, descripcion
 */
function hanaqbot_seo_ia_generar_meta( $d ) {
    $sufijo     = hanaqbot_seo_sufijo_marca();
    $max_titulo = max( 35, 60 - mb_strlen( $sufijo ) );

    $s  = "Eres especialista en SEO y en redacción para buscadores de sitios de negocios y tiendas en línea.\n";
    $s .= "Escribe el título SEO y la meta descripción de UNA página siguiendo las buenas prácticas de Google.\n\n";
    $s .= "Reglas:\n";
    $s .= "- Escribe en el mismo idioma del contenido.\n";
    $s .= "- Usa SOLO información presente en los datos. No inventes precios, descuentos, envíos gratis, garantías, cifras, plazos ni características.\n";
    $s .= "- palabra_clave: la búsqueda principal (2 a 4 palabras) con la que una persona encontraría esta página. Si el usuario eligió una, úsala tal cual.\n";
    $s .= "- titulo: máximo {$max_titulo} caracteres. La palabra clave al inicio, de forma natural, y lo que hace atractiva la página.";
    $s .= '' !== $sufijo ? " NO incluyas el nombre del negocio: se añade automáticamente.\n" : "\n";
    $s .= "- descripcion: entre 140 y 155 caracteres, una o dos frases completas. Incluye la palabra clave una vez, el beneficio principal o lo que diferencia la oferta, y cierra con un llamado a la acción breve acorde al tipo de página.\n";
    $s .= "- Sin comillas, sin emojis, sin MAYÚSCULAS sostenidas, sin signos de exclamación repetidos. No repitas el título dentro de la descripción.\n";
    $s .= 'Responde ÚNICAMENTE con JSON: {"palabra_clave": "...", "titulo": "...", "descripcion": "..."}';

    $texto = hanaqbot_gemini_generar(
        $s,
        array( array( 'role' => 'user', 'parts' => array( array( 'text' => hanaqbot_seo_ia_describir( $d ) ) ) ) ),
        array(
            'timeout'          => 40,
            'generationConfig' => array(
                'temperature'      => 0.4,
                'responseMimeType' => 'application/json',
                'responseSchema'   => array(
                    'type'       => 'OBJECT',
                    'properties' => array(
                        'palabra_clave' => array( 'type' => 'STRING' ),
                        'titulo'        => array( 'type' => 'STRING' ),
                        'descripcion'   => array( 'type' => 'STRING' ),
                    ),
                    'required'   => array( 'palabra_clave', 'titulo', 'descripcion' ),
                ),
            ),
        )
    );
    if ( is_wp_error( $texto ) ) {
        return $texto;
    }

    $json = hanaqbot_gemini_json( $texto );
    if ( ! $json || empty( $json['titulo'] ) || empty( $json['descripcion'] ) ) {
        return new WP_Error( 'hanaqbot_ia', __( 'La IA no devolvió un título y una descripción válidos. Intenta de nuevo.', 'hanaq-bot' ) );
    }

    $limpiar = function ( $s ) {
        return trim( hanaqbot_seo_linea( $s ), " \"'«»“”" );
    };

    $keyword = '' !== hanaqbot_seo_linea( $d['keyword'] ) ? hanaqbot_seo_linea( $d['keyword'] ) : $limpiar( isset( $json['palabra_clave'] ) ? $json['palabra_clave'] : '' );

    return array(
        'palabra_clave' => mb_substr( $keyword, 0, 80 ),
        'titulo'        => hanaqbot_seo_recortar( $limpiar( $json['titulo'] ), $max_titulo, false ),
        'descripcion'   => hanaqbot_seo_recortar( $limpiar( $json['descripcion'] ), 160 ),
    );
}

/**
 * HTML permitido en las descripciones propuestas por la IA.
 */
function hanaqbot_seo_ia_html_permitido() {
    return array(
        'p'      => array(),
        'h2'     => array(),
        'h3'     => array(),
        'h4'     => array(),
        'ul'     => array(),
        'ol'     => array(),
        'li'     => array(),
        'strong' => array(),
        'em'     => array(),
        'b'      => array(),
        'i'      => array(),
        'br'     => array(),
        'a'      => array( 'href' => true, 'title' => true, 'target' => true, 'rel' => true ),
    );
}

/**
 * Propone una versión optimizada de la descripción (y la descripción corta en productos).
 * No guarda nada: el usuario revisa la propuesta y decide aplicarla.
 *
 * @return array|WP_Error descripcion_html, descripcion_corta_html, palabra_clave, notas
 */
function hanaqbot_seo_ia_reescribir( $d ) {
    // Sin comentarios de bloques (el resultado vuelve como HTML simple).
    $original = trim( preg_replace( '/<!--.*?-->/s', '', (string) $d['contenido'] ) );
    if ( strlen( $original ) > 20000 ) {
        return new WP_Error( 'hanaqbot_largo', __( 'El contenido es demasiado largo para reescribirlo de una sola vez. Optimízalo por secciones.', 'hanaq-bot' ) );
    }
    $es_producto = 'product' === $d['tipo'];
    $palabras    = hanaqbot_seo_contar_palabras( hanaqbot_seo_texto_plano( $original ) );
    if ( $palabras < 100 ) {
        $rango = $es_producto ? '150 a 300' : '300 a 500';
    } else {
        $rango = max( 150, (int) round( $palabras * 0.9 ) ) . ' a ' . min( 1200, (int) round( $palabras * 1.3 ) + 50 );
    }

    $s  = "Eres redactor SEO experto en fichas de producto y páginas de negocios. Mejora el texto existente con buenas prácticas de SEO on-page y de conversión, SIN inventar información.\n\n";
    $s .= "Reglas:\n";
    $s .= "- Mismo idioma del original.\n";
    $s .= "- Conserva TODOS los datos factuales del original (medidas, materiales, especificaciones, condiciones, precios, enlaces). No agregues características, cifras, garantías, certificaciones, testimonios ni promesas que no estén en los datos.\n";
    $s .= "- Estructura: un párrafo inicial de 1 a 3 frases que diga qué es y para quién, con la palabra clave en la primera frase; después subtítulos <h2>/<h3> descriptivos (la palabra clave o una variante en al menos uno); listas <ul><li> para características o beneficios cuando aplique; párrafos cortos de máximo 3 o 4 frases.\n";
    $s .= "- Usa la palabra clave de forma natural (alrededor del 1 %) y sinónimos o variantes. Nada de relleno ni repeticiones forzadas.\n";
    $s .= "- HTML limpio: solo <p>, <h2>, <h3>, <ul>, <ol>, <li>, <strong>, <em>, <a>, <br>. Sin <h1>, sin estilos, sin clases, sin Markdown.\n";
    $s .= "- Conserva los enlaces existentes con el mismo href y cualquier shortcode entre corchetes [así] exactamente igual.\n";
    $s .= "- descripcion_html: entre {$rango} palabras.\n";
    if ( $es_producto ) {
        $s .= "- descripcion_corta_html: lo esencial para decidir la compra, en 1 a 3 frases o 3 a 5 viñetas <ul><li> (máximo 50 palabras).\n";
    }
    $s .= "- notas: 1 o 2 frases (en el idioma del contenido) sobre qué mejoraste.\n";
    $s .= 'Responde ÚNICAMENTE con JSON: {"palabra_clave": "...", "descripcion_html": "..."' . ( $es_producto ? ', "descripcion_corta_html": "..."' : '' ) . ', "notas": "..."}';

    $entrada  = hanaqbot_seo_ia_describir( $d, 1500 );
    $entrada .= "\nHTML ORIGINAL A MEJORAR:\n" . ( '' !== $original ? $original : '(vacío: redacta una descripción a partir de los datos anteriores, sin inventar)' ) . "\n";
    if ( $es_producto && '' !== trim( (string) $d['extracto'] ) ) {
        $entrada .= "\nDESCRIPCIÓN CORTA ORIGINAL:\n" . $d['extracto'] . "\n";
    }

    $props = array(
        'palabra_clave'    => array( 'type' => 'STRING' ),
        'descripcion_html' => array( 'type' => 'STRING' ),
        'notas'            => array( 'type' => 'STRING' ),
    );
    $req = array( 'palabra_clave', 'descripcion_html', 'notas' );
    if ( $es_producto ) {
        $props['descripcion_corta_html'] = array( 'type' => 'STRING' );
        $req[] = 'descripcion_corta_html';
    }

    $texto = hanaqbot_gemini_generar(
        $s,
        array( array( 'role' => 'user', 'parts' => array( array( 'text' => $entrada ) ) ) ),
        array(
            'timeout'          => 90,
            'generationConfig' => array(
                'temperature'      => 0.5,
                'responseMimeType' => 'application/json',
                'responseSchema'   => array( 'type' => 'OBJECT', 'properties' => $props, 'required' => $req ),
            ),
        )
    );
    if ( is_wp_error( $texto ) ) {
        return $texto;
    }

    $json = hanaqbot_gemini_json( $texto );
    if ( ! $json || empty( $json['descripcion_html'] ) ) {
        return new WP_Error( 'hanaqbot_ia', __( 'La IA no devolvió una descripción válida. Intenta de nuevo.', 'hanaq-bot' ) );
    }

    return array(
        'palabra_clave'          => hanaqbot_seo_linea( isset( $json['palabra_clave'] ) ? $json['palabra_clave'] : '' ),
        'descripcion_html'       => hanaqbot_seo_ia_limpiar_html( $json['descripcion_html'] ),
        'descripcion_corta_html' => $es_producto && ! empty( $json['descripcion_corta_html'] ) ? hanaqbot_seo_ia_limpiar_html( $json['descripcion_corta_html'] ) : '',
        'notas'                  => hanaqbot_seo_linea( isset( $json['notas'] ) ? $json['notas'] : '' ),
    );
}

/**
 * Deja solo HTML de texto: quita bloques <script>/<style> completos (wp_kses
 * conservaría su contenido como texto) y baja los <h1> a <h2>.
 */
function hanaqbot_seo_ia_limpiar_html( $html ) {
    $html = preg_replace( '/<(script|style|iframe|object|embed|noscript|template)\b[^>]*>.*?<\/\1\s*>/is', '', (string) $html );
    $html = preg_replace( '/<(\/?)h1\b[^>]*>/i', '<$1h2>', $html );
    return trim( wp_kses( $html, hanaqbot_seo_ia_html_permitido() ) );
}

/**
 * ¿Le falta título o meta descripción a la entrada?
 */
function hanaqbot_seo_falta_meta( $post_id ) {
    return '' === (string) hanaqbot_seo_meta( $post_id, 'titulo' ) || '' === (string) hanaqbot_seo_meta( $post_id, 'descripcion' );
}

/**
 * Genera con IA y guarda. Con $solo_vacios no toca lo que ya tiene valor.
 *
 * @return array|WP_Error Valores guardados.
 */
function hanaqbot_seo_generar_y_guardar( $post_id, $solo_vacios = true ) {
    $d = hanaqbot_seo_datos_post( $post_id );
    if ( ! $d ) {
        return new WP_Error( 'hanaqbot_no_existe', __( 'El contenido no existe.', 'hanaq-bot' ) );
    }

    $gen = hanaqbot_seo_ia_generar_meta( $d );
    if ( is_wp_error( $gen ) ) {
        update_post_meta( $post_id, HANAQBOT_SEO_PREFIX . 'error', $gen->get_error_message() );
        return $gen;
    }

    $nuevos = array(
        'keyword'     => $gen['palabra_clave'],
        'titulo'      => $gen['titulo'],
        'descripcion' => $gen['descripcion'],
    );
    if ( $solo_vacios ) {
        foreach ( $nuevos as $campo => $valor ) {
            if ( '' !== (string) hanaqbot_seo_meta( $post_id, $campo ) ) {
                unset( $nuevos[ $campo ] );
            }
        }
    }

    hanaqbot_seo_guardar_valores( $post_id, $nuevos, 'ia', true );
    delete_post_meta( $post_id, HANAQBOT_SEO_PREFIX . 'error' );
    hanaqbot_seo_actualizar_puntaje( $post_id );
    return $nuevos;
}

// ========================================================================
// GENERACIÓN AUTOMÁTICA AL PUBLICAR
// ========================================================================

function hanaqbot_seo_ia_disponible() {
    return '' !== trim( (string) get_option( 'hanaqbot_api_key', '' ) );
}

/**
 * Tras guardar una entrada publicada sin título o meta, programa la generación.
 * Va en WP-Cron (unos segundos después) para no hacer esperar al editor y para
 * que, en el editor de bloques, ya se hayan guardado los campos de la caja SEO.
 */
add_action( 'save_post', 'hanaqbot_seo_programar_auto', 99, 2 );
function hanaqbot_seo_programar_auto( $post_id, $post ) {
    if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
        return;
    }
    if ( 'publish' !== $post->post_status || '' !== $post->post_password || ! hanaqbot_seo_es_tipo( $post ) ) {
        return;
    }
    if ( ! hanaqbot_seo_activo() || ! (int) hanaqbot_seo_opt( 'hanaqbot_seo_ia_auto' ) || ! hanaqbot_seo_ia_disponible() ) {
        return;
    }
    if ( ! hanaqbot_seo_falta_meta( $post_id ) ) {
        return;
    }

    $args = array( (int) $post_id );
    if ( wp_next_scheduled( 'hanaqbot_seo_auto_generar', $args ) ) {
        return;
    }
    // Escalonar: en importaciones masivas no disparar decenas de llamadas a la vez.
    $ultimo = (int) get_transient( 'hanaqbot_seo_ultimo_programado' );
    $cuando = max( time() + 20, $ultimo + 8 );
    set_transient( 'hanaqbot_seo_ultimo_programado', $cuando, HOUR_IN_SECONDS );
    wp_schedule_single_event( $cuando, 'hanaqbot_seo_auto_generar', $args );
}

add_action( 'hanaqbot_seo_auto_generar', 'hanaqbot_seo_ejecutar_auto' );
function hanaqbot_seo_ejecutar_auto( $post_id ) {
    $post = get_post( $post_id );
    if ( ! $post || 'publish' !== $post->post_status || '' !== $post->post_password || ! hanaqbot_seo_es_tipo( $post ) ) {
        return;
    }
    if ( ! hanaqbot_seo_activo() || ! (int) hanaqbot_seo_opt( 'hanaqbot_seo_ia_auto' ) || ! hanaqbot_seo_falta_meta( $post_id ) ) {
        return;
    }
    hanaqbot_seo_generar_y_guardar( $post_id, true );
}

// ========================================================================
// AJAX: EDITOR
// ========================================================================

/**
 * Valida la petición AJAX del editor y arma los datos con lo que hay en
 * pantalla (aunque no esté guardado).
 */
/**
 * Corta la petición AJAX si el módulo SEO está apagado (General › Módulos).
 */
function hanaqbot_seo_ajax_exigir_activo() {
    if ( ! hanaqbot_seo_activo() ) {
        wp_send_json_error( array( 'mensaje' => __( 'El SEO automático está desactivado (Hanaq Bot › General › Módulos).', 'hanaq-bot' ) ), 400 );
    }
}

function hanaqbot_seo_ajax_datos() {
    check_ajax_referer( 'hanaqbot_seo', 'nonce' );
    hanaqbot_seo_ajax_exigir_activo();
    $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
    if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( array( 'mensaje' => __( 'No tienes permiso para editar este contenido.', 'hanaq-bot' ) ), 403 );
    }
    $d = hanaqbot_seo_datos_post( $post_id );
    if ( ! $d || ! hanaqbot_seo_es_tipo( $post_id ) ) {
        wp_send_json_error( array( 'mensaje' => __( 'Este tipo de contenido no tiene el SEO activado.', 'hanaq-bot' ) ), 400 );
    }

    // Lo que hay en el editor manda sobre lo guardado.
    $texto = array( 'titulo' => 'titulo', 'slug' => 'slug', 'seo_titulo' => 'seo_titulo', 'seo_desc' => 'seo_desc', 'keyword' => 'keyword' );
    foreach ( $texto as $campo => $clave ) {
        if ( isset( $_POST[ $clave ] ) ) {
            $d[ $campo ] = 'slug' === $campo
                ? sanitize_title( wp_unslash( $_POST[ $clave ] ) )
                : sanitize_text_field( wp_unslash( $_POST[ $clave ] ) );
        }
    }
    foreach ( array( 'contenido', 'extracto' ) as $clave ) {
        if ( isset( $_POST[ $clave ] ) ) {
            $d[ $clave ] = wp_kses_post( wp_unslash( $_POST[ $clave ] ) );
        }
    }
    if ( isset( $_POST['noindex'] ) ) {
        $d['noindex'] = '1' === $_POST['noindex'];
    }
    return $d;
}

add_action( 'wp_ajax_hanaqbot_seo_generar', 'hanaqbot_seo_ajax_generar' );
function hanaqbot_seo_ajax_generar() {
    $d = hanaqbot_seo_ajax_datos();
    @set_time_limit( 90 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
    $r = hanaqbot_seo_ia_generar_meta( $d );
    if ( is_wp_error( $r ) ) {
        wp_send_json_error( array( 'mensaje' => $r->get_error_message() ) );
    }
    wp_send_json_success( $r );
}

add_action( 'wp_ajax_hanaqbot_seo_reescribir', 'hanaqbot_seo_ajax_reescribir' );
function hanaqbot_seo_ajax_reescribir() {
    $d = hanaqbot_seo_ajax_datos();
    @set_time_limit( 150 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
    $r = hanaqbot_seo_ia_reescribir( $d );
    if ( is_wp_error( $r ) ) {
        wp_send_json_error( array( 'mensaje' => $r->get_error_message() ) );
    }
    wp_send_json_success( $r );
}

add_action( 'wp_ajax_hanaqbot_seo_analizar', 'hanaqbot_seo_ajax_analizar' );
function hanaqbot_seo_ajax_analizar() {
    $d = hanaqbot_seo_ajax_datos();
    wp_send_json_success( hanaqbot_seo_analizar( $d ) );
}

// ========================================================================
// AJAX: LOTE (pestaña SEO)
// ========================================================================

/**
 * Consulta de lo publicado que no tiene título o meta descripción.
 */
function hanaqbot_seo_query_pendientes( $tipos, $limite = -1 ) {
    return new WP_Query( array(
        'post_type'              => $tipos,
        'post_status'            => 'publish',
        'has_password'           => false,
        'posts_per_page'         => $limite,
        'fields'                 => 'ids',
        'orderby'                => 'ID',
        'order'                  => 'ASC',
        'no_found_rows'          => -1 === $limite,
        'update_post_term_cache' => false,
        'meta_query'             => array(
            'relation' => 'OR',
            array( 'key' => HANAQBOT_SEO_PREFIX . 'titulo', 'compare' => 'NOT EXISTS' ),
            array( 'key' => HANAQBOT_SEO_PREFIX . 'descripcion', 'compare' => 'NOT EXISTS' ),
        ),
    ) );
}

/**
 * Cantidad pendiente por tipo de contenido.
 *
 * @return array tipo => int
 */
function hanaqbot_seo_contar_pendientes() {
    $out = array();
    foreach ( hanaqbot_seo_tipos() as $tipo ) {
        $q            = hanaqbot_seo_query_pendientes( array( $tipo ), 1 );
        $out[ $tipo ] = (int) $q->found_posts;
    }
    return $out;
}

add_action( 'wp_ajax_hanaqbot_seo_pendientes', 'hanaqbot_seo_ajax_pendientes' );
function hanaqbot_seo_ajax_pendientes() {
    check_ajax_referer( 'hanaqbot_seo', 'nonce' );
    hanaqbot_seo_ajax_exigir_activo();
    if ( ! current_user_can( HANAQBOT_CAP ) ) {
        wp_send_json_error( array( 'mensaje' => __( 'Sin permisos.', 'hanaq-bot' ) ), 403 );
    }
    $tipos = hanaqbot_seo_tipos();
    if ( empty( $tipos ) ) {
        wp_send_json_success( array( 'ids' => array() ) );
    }
    $q = hanaqbot_seo_query_pendientes( $tipos, 1000 );
    wp_send_json_success( array( 'ids' => array_map( 'intval', $q->posts ) ) );
}

add_action( 'wp_ajax_hanaqbot_seo_lote', 'hanaqbot_seo_ajax_lote' );
function hanaqbot_seo_ajax_lote() {
    check_ajax_referer( 'hanaqbot_seo', 'nonce' );
    hanaqbot_seo_ajax_exigir_activo();
    $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
    if ( ! current_user_can( HANAQBOT_CAP ) || ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( array( 'mensaje' => __( 'Sin permisos.', 'hanaq-bot' ) ), 403 );
    }
    if ( ! hanaqbot_seo_es_tipo( $post_id ) ) {
        wp_send_json_error( array( 'mensaje' => __( 'Tipo de contenido no habilitado.', 'hanaq-bot' ) ) );
    }
    @set_time_limit( 90 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
    $titulo = hanaqbot_seo_titulo_plano( $post_id );
    $r      = hanaqbot_seo_generar_y_guardar( $post_id, true );
    if ( is_wp_error( $r ) ) {
        wp_send_json_error( array( 'titulo' => $titulo, 'mensaje' => $r->get_error_message() ) );
    }
    wp_send_json_success( array(
        'titulo'  => $titulo,
        'editar'  => get_edit_post_link( $post_id, 'raw' ),
        'valores' => $r,
    ) );
}
