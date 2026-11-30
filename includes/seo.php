<?php
/**
 * Módulo SEO — núcleo.
 *
 * - Opciones del módulo y valores por defecto.
 * - Detección de otros plugins SEO para no duplicar etiquetas.
 * - Título, meta descripción, robots, Open Graph y Twitter Card en el <head>.
 * - Datos estructurados JSON-LD (Organization, WebSite, WebPage, BlogPosting,
 *   BreadcrumbList) y enriquecimiento del Product que ya imprime WooCommerce.
 * - Texto alternativo automático para imágenes sin alt.
 * - Sincronización de título/descripción con Yoast, Rank Math, SEOPress o
 *   The SEO Framework cuando alguno de ellos está activo.
 *
 * Los textos por página se guardan como post meta con el prefijo
 * HANAQBOT_SEO_PREFIX (titulo, descripcion, keyword, noindex, puntaje, ...).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ========================================================================
// OPCIONES
// ========================================================================

/**
 * Valores por defecto de todas las opciones del módulo.
 */
function hanaqbot_seo_defaults() {
    return array(
        'hanaqbot_seo_activo'             => 1,
        'hanaqbot_seo_tipos'              => array( 'product', 'page' ),
        'hanaqbot_seo_salida'             => 'auto',
        'hanaqbot_seo_titulo_marca'       => 1,
        'hanaqbot_seo_separador'          => '–',
        'hanaqbot_seo_og'                 => 1,
        'hanaqbot_seo_imagen_defecto'     => '',
        'hanaqbot_seo_twitter'            => '',
        'hanaqbot_seo_schema'             => 1,
        'hanaqbot_seo_org_tipo'           => 'Organization',
        'hanaqbot_seo_logo'               => '',
        'hanaqbot_seo_perfiles'           => '',
        'hanaqbot_seo_telefono'           => '',
        'hanaqbot_seo_direccion'          => '',
        'hanaqbot_seo_ciudad'             => '',
        'hanaqbot_seo_region'             => '',
        'hanaqbot_seo_cp'                 => '',
        'hanaqbot_seo_pais'               => '',
        'hanaqbot_seo_marca'              => '',
        'hanaqbot_seo_marca_defecto'      => '',
        'hanaqbot_seo_campo_gtin'         => '',
        'hanaqbot_seo_condicion'          => '',
        'hanaqbot_seo_devolucion_dias'    => '',
        'hanaqbot_seo_envio_costo'        => '',
        'hanaqbot_seo_envio_preparacion'  => '',
        'hanaqbot_seo_envio_transito_min' => '',
        'hanaqbot_seo_envio_transito_max' => '',
        'hanaqbot_seo_alt_auto'           => 1,
        'hanaqbot_seo_ia_auto'            => 1,
        'hanaqbot_seo_sync'               => 1,
    );
}

/**
 * get_option() con el default del módulo (en el front no corre register_setting).
 */
function hanaqbot_seo_opt( $nombre ) {
    $defaults = hanaqbot_seo_defaults();
    return get_option( $nombre, isset( $defaults[ $nombre ] ) ? $defaults[ $nombre ] : '' );
}

function hanaqbot_seo_activo() {
    return (bool) (int) hanaqbot_seo_opt( 'hanaqbot_seo_activo' );
}

/**
 * Tipos de contenido que el módulo puede atender: producto, página, entrada y
 * los tipos públicos registrados por el tema o por otros plugins.
 *
 * @return array slug => etiqueta
 */
function hanaqbot_seo_tipos_disponibles() {
    $out = array();
    foreach ( array( 'product', 'page', 'post' ) as $slug ) {
        $obj = get_post_type_object( $slug );
        if ( $obj ) {
            $out[ $slug ] = $obj->labels->name;
        }
    }
    foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $slug => $obj ) {
        if ( 'attachment' === $slug || isset( $out[ $slug ] ) ) {
            continue;
        }
        $out[ $slug ] = $obj->labels->name;
    }
    return $out;
}

/**
 * Tipos de contenido habilitados en ajustes (solo los que existen).
 */
function hanaqbot_seo_tipos() {
    $tipos = hanaqbot_seo_opt( 'hanaqbot_seo_tipos' );
    if ( ! is_array( $tipos ) ) {
        return array();
    }
    return array_values( array_filter( $tipos, 'post_type_exists' ) );
}

function hanaqbot_seo_es_tipo( $post ) {
    $tipo = get_post_type( $post );
    return $tipo && in_array( $tipo, hanaqbot_seo_tipos(), true );
}

function hanaqbot_seo_separador() {
    $sep = (string) hanaqbot_seo_opt( 'hanaqbot_seo_separador' );
    return in_array( $sep, hanaqbot_seo_separadores(), true ) ? $sep : '–';
}

function hanaqbot_seo_separadores() {
    return array( '–', '|', '-', '·', '•' );
}

/**
 * Sufijo de marca para los títulos SEO propios, ej. " – Mi Negocio".
 */
function hanaqbot_seo_sufijo_marca() {
    if ( ! (int) hanaqbot_seo_opt( 'hanaqbot_seo_titulo_marca' ) ) {
        return '';
    }
    $empresa = hanaqbot_nombre_empresa();
    return '' !== $empresa ? ' ' . hanaqbot_seo_separador() . ' ' . $empresa : '';
}

/**
 * Lee un valor SEO de una entrada.
 *
 * @param int    $post_id
 * @param string $campo titulo | descripcion | keyword | noindex | puntaje | origen | error
 */
function hanaqbot_seo_meta( $post_id, $campo ) {
    $valor = get_post_meta( $post_id, HANAQBOT_SEO_PREFIX . $campo, true );
    return is_string( $valor ) ? trim( $valor ) : $valor;
}

// ========================================================================
// DETECCIÓN DE OTROS PLUGINS SEO
// ========================================================================

/**
 * Devuelve el plugin SEO activo, si hay uno.
 *
 * @return array|null array( 'slug' => ..., 'nombre' => ... )
 */
function hanaqbot_seo_plugin_externo() {
    $det = null;

    if ( defined( 'WPSEO_VERSION' ) ) {
        $det = array( 'slug' => 'yoast', 'nombre' => 'Yoast SEO' );
    } elseif ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ) ) {
        $det = array( 'slug' => 'rankmath', 'nombre' => 'Rank Math' );
    } elseif ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
        $det = array( 'slug' => 'aioseo', 'nombre' => 'All in One SEO' );
    } elseif ( defined( 'SEOPRESS_VERSION' ) ) {
        $det = array( 'slug' => 'seopress', 'nombre' => 'SEOPress' );
    } elseif ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
        $det = array( 'slug' => 'tsf', 'nombre' => 'The SEO Framework' );
    } elseif ( defined( 'SLIM_SEO_VER' ) ) {
        $det = array( 'slug' => 'slimseo', 'nombre' => 'Slim SEO' );
    } elseif ( defined( 'SQ_VERSION' ) ) {
        $det = array( 'slug' => 'squirrly', 'nombre' => 'Squirrly SEO' );
    } elseif ( function_exists( 'mfn_opts_get' ) && mfn_opts_get( 'mfn-seo' ) ) {
        // BeTheme: Opciones del tema > SEO > "Use built-in SEO fields".
        $det = array( 'slug' => 'betheme', 'nombre' => __( 'SEO integrado de BeTheme', 'hanaq-bot' ) );
    }

    return apply_filters( 'hanaqbot_seo_plugin_externo', $det );
}

/**
 * ¿Debe Hanaq Bot imprimir título, meta, Open Graph y JSON-LD?
 * En modo "auto" se hace a un lado si detecta otro plugin SEO.
 */
function hanaqbot_seo_salida_activa() {
    if ( ! hanaqbot_seo_activo() ) {
        return false;
    }
    if ( 'forzar' === hanaqbot_seo_opt( 'hanaqbot_seo_salida' ) ) {
        return true;
    }
    return null === hanaqbot_seo_plugin_externo();
}

/**
 * Meta keys de los plugins con los que se sincroniza título/descripción/palabra clave.
 */
function hanaqbot_seo_campos_externos( $slug ) {
    $mapa = array(
        'yoast'    => array( 'titulo' => '_yoast_wpseo_title', 'descripcion' => '_yoast_wpseo_metadesc', 'keyword' => '_yoast_wpseo_focuskw' ),
        'rankmath' => array( 'titulo' => 'rank_math_title', 'descripcion' => 'rank_math_description', 'keyword' => 'rank_math_focus_keyword' ),
        'seopress' => array( 'titulo' => '_seopress_titles_title', 'descripcion' => '_seopress_titles_desc', 'keyword' => '_seopress_analysis_target_kw' ),
        'tsf'      => array( 'titulo' => '_genesis_title', 'descripcion' => '_genesis_description' ),
    );
    return isset( $mapa[ $slug ] ) ? $mapa[ $slug ] : array();
}

/**
 * Copia título/descripción/palabra clave al plugin SEO activo.
 *
 * Solo escribe un campo externo si está vacío o si aún contiene el último
 * valor que copió Hanaq Bot: nunca pisa lo que alguien editó en ese plugin.
 */
function hanaqbot_seo_sincronizar( $post_id ) {
    if ( ! hanaqbot_seo_activo() || ! (int) hanaqbot_seo_opt( 'hanaqbot_seo_sync' ) ) {
        return;
    }
    $externo = hanaqbot_seo_plugin_externo();
    if ( ! $externo ) {
        return;
    }
    $campos = hanaqbot_seo_campos_externos( $externo['slug'] );
    if ( empty( $campos ) ) {
        return;
    }

    $previos = get_post_meta( $post_id, HANAQBOT_SEO_PREFIX . 'sync', true );
    $previos = is_array( $previos ) ? $previos : array();

    $valores = array(
        'titulo'      => hanaqbot_seo_titulo_documento( $post_id ),
        'descripcion' => hanaqbot_seo_meta( $post_id, 'descripcion' ),
        'keyword'     => hanaqbot_seo_meta( $post_id, 'keyword' ),
    );

    foreach ( $campos as $campo => $meta_key ) {
        $nuevo = isset( $valores[ $campo ] ) ? (string) $valores[ $campo ] : '';
        if ( '' === $nuevo ) {
            continue;
        }
        $actual = trim( (string) get_post_meta( $post_id, $meta_key, true ) );
        $previo = isset( $previos[ $meta_key ] ) ? (string) $previos[ $meta_key ] : null;
        if ( '' === $actual || $actual === $previo ) {
            update_post_meta( $post_id, $meta_key, $nuevo );
            $previos[ $meta_key ] = $nuevo;
        }
    }
    update_post_meta( $post_id, HANAQBOT_SEO_PREFIX . 'sync', $previos );
}

/**
 * Guarda título/descripción/palabra clave de una entrada.
 *
 * @param int    $post_id
 * @param array  $valores     titulo, descripcion, keyword (los que no vengan no se tocan).
 * @param string $origen      'manual' | 'ia'
 * @param bool   $sincronizar Copiar al plugin SEO externo ahora mismo.
 */
function hanaqbot_seo_guardar_valores( $post_id, $valores, $origen = 'manual', $sincronizar = true ) {
    $cambio = false;
    foreach ( array( 'titulo', 'descripcion', 'keyword' ) as $campo ) {
        if ( ! array_key_exists( $campo, $valores ) ) {
            continue;
        }
        $valor = hanaqbot_seo_linea( $valores[ $campo ] );
        if ( $valor === (string) hanaqbot_seo_meta( $post_id, $campo ) ) {
            continue;
        }
        $cambio = true;
        if ( '' === $valor ) {
            delete_post_meta( $post_id, HANAQBOT_SEO_PREFIX . $campo );
        } else {
            update_post_meta( $post_id, HANAQBOT_SEO_PREFIX . $campo, $valor );
        }
    }
    if ( $cambio ) {
        update_post_meta( $post_id, HANAQBOT_SEO_PREFIX . 'origen', 'ia' === $origen ? 'ia' : 'manual' );
    }
    if ( $sincronizar ) {
        hanaqbot_seo_sincronizar( $post_id );
    }
}

// ========================================================================
// UTILIDADES DE TEXTO
// ========================================================================

/**
 * Una sola línea de texto plano (para títulos y descripciones).
 */
function hanaqbot_seo_linea( $texto ) {
    $texto = wp_strip_all_tags( (string) $texto );
    $texto = preg_replace( '/[\s\x{00A0}]+/u', ' ', $texto );
    return trim( (string) $texto );
}

/**
 * Convierte HTML (con bloques y shortcodes) en texto plano legible.
 * De los shortcodes se quitan las etiquetas pero se conserva el texto interior.
 */
function hanaqbot_seo_texto_plano( $html ) {
    $html = (string) $html;
    $html = preg_replace( '/<!--.*?-->/s', ' ', $html );
    $html = preg_replace( '/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $html );
    $html = preg_replace( '/\[\/?[A-Za-z][\w\-]*[^\]]*\]/', ' ', $html );
    $html = preg_replace( '/<\/?(p|div|br|li|ul|ol|h[1-6]|tr|td|th|section|article|blockquote|figure|figcaption)\b[^>]*>/i', ' ', $html );
    $texto = wp_strip_all_tags( $html );
    $texto = html_entity_decode( $texto, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    $texto = preg_replace( '/[\s\x{00A0}]+/u', ' ', $texto );
    return trim( (string) $texto );
}

/**
 * Recorta un texto en un límite de palabra.
 *
 * @param string $texto
 * @param int    $max     Caracteres máximos (incluida la elipsis).
 * @param bool   $elipsis Añadir "…" si se recorta.
 */
function hanaqbot_seo_recortar( $texto, $max = 160, $elipsis = true ) {
    $texto = trim( (string) $texto );
    if ( mb_strlen( $texto ) <= $max ) {
        return $texto;
    }
    $corte = mb_substr( $texto, 0, $elipsis ? $max - 1 : $max );
    // El espacio es un byte ASCII: cortar ahí nunca parte un carácter multibyte.
    $esp = strrpos( $corte, ' ' );
    if ( false !== $esp && $esp > strlen( $corte ) * 0.6 ) {
        $corte = substr( $corte, 0, $esp );
    }
    $corte = rtrim( $corte, " ,;:.-–—|" );
    // Que no termine en una palabra que pide continuación ("… para laptop de").
    $colgantes = '/\s+(de|del|la|las|el|los|lo|un|una|unos|unas|y|e|o|u|con|para|por|en|a|al|sin|que|su|sus|of|the|and|for|with|to|in|an|or|on|at|by)$/iu';
    for ( $i = 0; $i < 3 && preg_match( $colgantes, $corte ); $i++ ) {
        $corte = rtrim( preg_replace( $colgantes, '', $corte ), " ,;:.-–—|" );
    }
    return $elipsis ? $corte . '…' : $corte;
}

/**
 * Texto en minúsculas y sin tildes, para comparar palabras clave.
 */
function hanaqbot_seo_normalizar( $texto ) {
    return strtolower( remove_accents( (string) $texto ) );
}

/**
 * Título de una entrada como texto plano (sin entidades HTML ni el prefijo
 * «Protegido:» que get_the_title() añade a las entradas con contraseña).
 */
function hanaqbot_seo_titulo_plano( $post ) {
    return html_entity_decode( wp_strip_all_tags( (string) get_post_field( 'post_title', $post ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * Texto de los párrafos (<p>) de un HTML; vacío si no tiene párrafos.
 * Para las descripciones automáticas: deja fuera subtítulos, listas y menús.
 */
function hanaqbot_seo_texto_parrafos( $html ) {
    if ( ! preg_match_all( '/<p\b[^>]*>(.*?)<\/p>/is', (string) $html, $m ) ) {
        return '';
    }
    return trim( hanaqbot_seo_texto_plano( implode( ' ', $m[1] ) ) );
}

// ========================================================================
// DATOS DE CADA ENTRADA
// ========================================================================

/**
 * Contenido de una entrada para análisis y descripciones.
 *
 * BeTheme (Muffin Builder) guarda lo armado con su constructor fuera de
 * post_content; si existe su copia en texto para SEO se añade.
 * Otros constructores pueden engancharse con el filtro hanaqbot_seo_contenido.
 */
function hanaqbot_seo_contenido_post( $post ) {
    $post = get_post( $post );
    if ( ! $post ) {
        return '';
    }
    $contenido = (string) $post->post_content;

    $builder = get_post_meta( $post->ID, 'mfn-page-items-seo', true );
    if ( is_string( $builder ) && '' !== trim( $builder ) ) {
        $contenido .= "\n" . $builder;
    }

    return (string) apply_filters( 'hanaqbot_seo_contenido', $contenido, $post );
}

/**
 * Meta descripción automática (sin la escrita a mano): descripción corta /
 * extracto y, si no hay, el inicio del contenido.
 */
function hanaqbot_seo_descripcion_auto( $post_id, $max = 160 ) {
    $post = get_post( $post_id );
    if ( ! $post || '' !== $post->post_password ) {
        return '';
    }
    $texto = hanaqbot_seo_texto_plano( $post->post_excerpt );
    if ( '' === $texto ) {
        $contenido = hanaqbot_seo_contenido_post( $post );
        $texto     = hanaqbot_seo_texto_parrafos( $contenido );
        if ( '' === $texto ) {
            $texto = hanaqbot_seo_texto_plano( $contenido );
        }
    }
    return '' === $texto ? '' : hanaqbot_seo_recortar( $texto, $max );
}

/**
 * Meta descripción efectiva: la propia o, si no hay, la automática.
 */
function hanaqbot_seo_descripcion_post( $post_id ) {
    $propia = (string) hanaqbot_seo_meta( $post_id, 'descripcion' );
    return '' !== $propia ? $propia : hanaqbot_seo_descripcion_auto( $post_id );
}

/**
 * Título del documento cuando la entrada tiene título SEO propio
 * (con el sufijo de marca si corresponde). Vacío si no tiene.
 */
function hanaqbot_seo_titulo_documento( $post_id ) {
    $titulo = (string) hanaqbot_seo_meta( $post_id, 'titulo' );
    if ( '' === $titulo ) {
        return '';
    }
    $sufijo  = hanaqbot_seo_sufijo_marca();
    $empresa = hanaqbot_nombre_empresa();
    if ( '' !== $sufijo && false === stripos( $titulo, $empresa ) ) {
        $titulo .= $sufijo;
    }
    return $titulo;
}

/**
 * Datos de una imagen a partir de un adjunto o de una URL.
 *
 * @return array|null url, ancho, alto, alt
 */
function hanaqbot_seo_datos_imagen( $adjunto_id = 0, $url = '' ) {
    if ( ! $adjunto_id && '' !== $url ) {
        $adjunto_id = attachment_url_to_postid( $url );
    }
    if ( $adjunto_id ) {
        $src = wp_get_attachment_image_src( $adjunto_id, 'full' );
        if ( $src ) {
            return array(
                'url'   => $src[0],
                'ancho' => (int) $src[1],
                'alto'  => (int) $src[2],
                'alt'   => trim( (string) get_post_meta( $adjunto_id, '_wp_attachment_image_alt', true ) ),
            );
        }
    }
    if ( '' !== $url ) {
        return array( 'url' => $url, 'ancho' => 0, 'alto' => 0, 'alt' => '' );
    }
    return null;
}

/**
 * Imagen para compartir una entrada: destacada o la imagen por defecto.
 */
function hanaqbot_seo_imagen( $post_id = 0 ) {
    if ( $post_id && has_post_thumbnail( $post_id ) ) {
        $img = hanaqbot_seo_datos_imagen( get_post_thumbnail_id( $post_id ) );
        if ( $img ) {
            return $img;
        }
    }
    $defecto = (string) hanaqbot_seo_opt( 'hanaqbot_seo_imagen_defecto' );
    return '' !== $defecto ? hanaqbot_seo_datos_imagen( 0, $defecto ) : null;
}

/**
 * Logo del negocio: el de ajustes, el logo del tema o el icono del sitio.
 */
function hanaqbot_seo_logo() {
    $logo = (string) hanaqbot_seo_opt( 'hanaqbot_seo_logo' );
    if ( '' !== $logo ) {
        return hanaqbot_seo_datos_imagen( 0, $logo );
    }
    $custom = (int) get_theme_mod( 'custom_logo' );
    if ( $custom ) {
        $img = hanaqbot_seo_datos_imagen( $custom );
        if ( $img ) {
            return $img;
        }
    }
    $icono = get_site_icon_url( 512 );
    return $icono ? hanaqbot_seo_datos_imagen( 0, $icono ) : null;
}

// ========================================================================
// PRODUCTO: MARCA, GTIN, OFERTA
// ========================================================================

/**
 * Fuentes posibles para la marca del producto (para el selector de ajustes).
 *
 * @return array valor => etiqueta
 */
function hanaqbot_seo_fuentes_marca() {
    $out = array( '' => __( '— No declarar / usar solo la marca por defecto —', 'hanaq-bot' ) );
    if ( taxonomy_exists( 'product_brand' ) ) {
        $out['tax:product_brand'] = __( 'Marcas de WooCommerce', 'hanaq-bot' );
    }
    if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
        foreach ( wc_get_attribute_taxonomies() as $attr ) {
            /* translators: %s nombre del atributo */
            $out[ 'atributo:pa_' . $attr->attribute_name ] = sprintf( __( 'Atributo: %s', 'hanaq-bot' ), $attr->attribute_label );
        }
    }
    foreach ( hanaqbot_obtener_campos() as $clave => $campo ) {
        /* translators: %s etiqueta del campo */
        $out[ 'campo:' . $clave ] = sprintf( __( 'Campo Hanaq Bot: %s', 'hanaq-bot' ), $campo['etiqueta'] );
    }
    return $out;
}

/**
 * Marca de un producto según la fuente configurada.
 */
function hanaqbot_seo_marca_producto( $product ) {
    $id     = $product->get_id();
    $fuente = (string) hanaqbot_seo_opt( 'hanaqbot_seo_marca' );
    $marca  = '';

    if ( 0 === strpos( $fuente, 'tax:' ) ) {
        $terms = wp_get_post_terms( $id, substr( $fuente, 4 ), array( 'fields' => 'names' ) );
        if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
            $marca = $terms[0];
        }
    } elseif ( 0 === strpos( $fuente, 'atributo:' ) ) {
        $marca = (string) $product->get_attribute( substr( $fuente, 9 ) );
        $marca = trim( (string) strtok( $marca, ',' ) );
    } elseif ( 0 === strpos( $fuente, 'campo:' ) ) {
        $marca = (string) get_post_meta( $id, HANAQBOT_META_PREFIX . substr( $fuente, 6 ), true );
    }

    $marca = trim( wp_strip_all_tags( $marca ) );
    if ( '' === $marca ) {
        $marca = trim( (string) hanaqbot_seo_opt( 'hanaqbot_seo_marca_defecto' ) );
    }
    return $marca;
}

/**
 * GTIN/EAN/UPC del producto: el nativo de WooCommerce (9.2+) o el campo configurado.
 */
function hanaqbot_seo_gtin_producto( $product ) {
    $gtin = '';
    if ( method_exists( $product, 'get_global_unique_id' ) ) {
        $gtin = (string) $product->get_global_unique_id();
    }
    $campo = (string) hanaqbot_seo_opt( 'hanaqbot_seo_campo_gtin' );
    if ( '' === $gtin && '' !== $campo ) {
        $gtin = (string) get_post_meta( $product->get_id(), HANAQBOT_META_PREFIX . $campo, true );
    }
    $gtin = preg_replace( '/\D/', '', $gtin );
    return in_array( strlen( $gtin ), array( 8, 12, 13, 14 ), true ) ? $gtin : '';
}

/**
 * Propiedades extra para cada Offer: condición, devoluciones y envío.
 * Solo se declara lo que el negocio configuró; nada se supone.
 */
function hanaqbot_seo_extras_oferta() {
    $extras = array();
    $pais   = (string) hanaqbot_seo_opt( 'hanaqbot_seo_pais' );

    $condicion = (string) hanaqbot_seo_opt( 'hanaqbot_seo_condicion' );
    if ( in_array( $condicion, array( 'NewCondition', 'UsedCondition', 'RefurbishedCondition' ), true ) ) {
        $extras['itemCondition'] = 'https://schema.org/' . $condicion;
    }

    $dias = (string) hanaqbot_seo_opt( 'hanaqbot_seo_devolucion_dias' );
    if ( '' !== $pais && '' !== $dias ) {
        $politica = array(
            '@type'             => 'MerchantReturnPolicy',
            'applicableCountry' => $pais,
        );
        if ( 0 === (int) $dias ) {
            $politica['returnPolicyCategory'] = 'https://schema.org/MerchantReturnNotPermitted';
        } else {
            $politica['returnPolicyCategory'] = 'https://schema.org/MerchantReturnFiniteReturnWindow';
            $politica['merchantReturnDays']   = (int) $dias;
        }
        $extras['hasMerchantReturnPolicy'] = $politica;
    }

    $costo = (string) hanaqbot_seo_opt( 'hanaqbot_seo_envio_costo' );
    if ( '' !== $pais && '' !== $costo && function_exists( 'get_woocommerce_currency' ) ) {
        $envio = array(
            '@type'               => 'OfferShippingDetails',
            'shippingRate'        => array(
                '@type'    => 'MonetaryAmount',
                'value'    => (float) $costo,
                'currency' => get_woocommerce_currency(),
            ),
            'shippingDestination' => array(
                '@type'          => 'DefinedRegion',
                'addressCountry' => $pais,
            ),
        );
        $prep = (string) hanaqbot_seo_opt( 'hanaqbot_seo_envio_preparacion' );
        $tmin = (string) hanaqbot_seo_opt( 'hanaqbot_seo_envio_transito_min' );
        $tmax = (string) hanaqbot_seo_opt( 'hanaqbot_seo_envio_transito_max' );
        if ( '' !== $prep && '' !== $tmin && '' !== $tmax ) {
            $envio['deliveryTime'] = array(
                '@type'        => 'ShippingDeliveryTime',
                'handlingTime' => array( '@type' => 'QuantitativeValue', 'minValue' => 0, 'maxValue' => (int) $prep, 'unitCode' => 'DAY' ),
                'transitTime'  => array( '@type' => 'QuantitativeValue', 'minValue' => (int) $tmin, 'maxValue' => max( (int) $tmin, (int) $tmax ), 'unitCode' => 'DAY' ),
            );
        }
        $extras['shippingDetails'] = $envio;
    }

    return $extras;
}

// ========================================================================
// CONTEXTO DE LA PÁGINA ACTUAL (FRONT)
// ========================================================================

/**
 * Datos SEO de la página que se está mostrando, o null si el módulo no la atiende.
 *
 * @return array|null tipo, post_id, post_type, og_type, titulo, titulo_documento,
 *                    descripcion, url, imagen, esquema, termino
 */
function hanaqbot_seo_contexto() {
    static $cache = array();
    $clave = get_queried_object_id() . '|' . ( is_singular() ? 's' : 'a' );
    if ( array_key_exists( $clave, $cache ) ) {
        return $cache[ $clave ];
    }

    $ctx   = null;
    $tipos = hanaqbot_seo_tipos();

    if ( is_singular() ) {
        $post = get_queried_object();
        if ( $post instanceof WP_Post && hanaqbot_seo_es_tipo( $post ) ) {
            $ctx = hanaqbot_seo_contexto_post( $post );
        }
    } elseif ( function_exists( 'is_shop' ) && is_shop() ) {
        $shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
        if ( $shop_id > 0 && in_array( 'product', $tipos, true ) && get_post( $shop_id ) ) {
            $ctx            = hanaqbot_seo_contexto_post( get_post( $shop_id ) );
            $ctx['og_type'] = 'website';
            $ctx['esquema'] = 'CollectionPage';
        }
    } elseif ( is_front_page() && is_home() ) {
        $desc = get_bloginfo( 'description' );
        if ( '' === trim( $desc ) ) {
            $desc = hanaqbot_seo_recortar( hanaqbot_seo_texto_plano( get_option( 'hanaqbot_descripcion', '' ) ) );
        }
        $ctx = array(
            'tipo'             => 'inicio',
            'post_id'          => 0,
            'post_type'        => '',
            'og_type'          => 'website',
            'titulo'           => get_bloginfo( 'name' ),
            'titulo_documento' => '',
            'descripcion'      => $desc,
            'url'              => home_url( '/' ),
            'imagen'           => hanaqbot_seo_imagen( 0 ),
            'esquema'          => 'WebPage',
        );
    } elseif ( is_category() || is_tag() || is_tax( array( 'product_cat', 'product_tag' ) ) ) {
        $term     = get_queried_object();
        $relacion = in_array( $term->taxonomy, array( 'product_cat', 'product_tag' ), true ) ? 'product' : 'post';
        if ( in_array( $relacion, $tipos, true ) ) {
            $imagen = null;
            $thumb  = (int) get_term_meta( $term->term_id, 'thumbnail_id', true ); // imagen de categoría de WooCommerce
            if ( $thumb ) {
                $imagen = hanaqbot_seo_datos_imagen( $thumb );
            }
            $link = get_term_link( $term );
            $ctx  = array(
                'tipo'             => 'termino',
                'post_id'          => 0,
                'post_type'        => $relacion,
                'og_type'          => 'website',
                'titulo'           => $term->name,
                'titulo_documento' => '',
                'descripcion'      => hanaqbot_seo_recortar( hanaqbot_seo_texto_plano( $term->description ) ),
                'url'              => is_wp_error( $link ) ? '' : $link,
                'imagen'           => $imagen ? $imagen : hanaqbot_seo_imagen( 0 ),
                'esquema'          => 'CollectionPage',
                'termino'          => $term,
            );
        }
    }

    $cache[ $clave ] = apply_filters( 'hanaqbot_seo_contexto', $ctx );
    return $cache[ $clave ];
}

function hanaqbot_seo_contexto_post( $post ) {
    $id     = $post->ID;
    $propio = (string) hanaqbot_seo_meta( $id, 'titulo' );
    $url    = wp_get_canonical_url( $id );

    $og_type = 'website';
    if ( 'product' === $post->post_type ) {
        $og_type = 'product';
    } elseif ( 'post' === $post->post_type ) {
        $og_type = 'article';
    }

    $titulo = $propio;
    if ( '' === $titulo ) {
        // En la portada, "Inicio" no dice nada al compartir: se usa el nombre del negocio.
        $titulo = (int) get_option( 'page_on_front' ) === $id ? hanaqbot_nombre_empresa() : hanaqbot_seo_titulo_plano( $post );
    }

    return array(
        'tipo'             => 'post',
        'post_id'          => $id,
        'post_type'        => $post->post_type,
        'og_type'          => $og_type,
        'titulo'           => $titulo,
        'titulo_documento' => hanaqbot_seo_titulo_documento( $id ),
        'descripcion'      => hanaqbot_seo_descripcion_post( $id ),
        'url'              => $url ? $url : get_permalink( $id ),
        'imagen'           => hanaqbot_seo_imagen( $id ),
        'esquema'          => 'WebPage',
    );
}

// ========================================================================
// SALIDA EN EL <head>
// ========================================================================

add_filter( 'pre_get_document_title', 'hanaqbot_seo_filtrar_titulo', 20 );
function hanaqbot_seo_filtrar_titulo( $titulo ) {
    if ( ! hanaqbot_seo_salida_activa() ) {
        return $titulo;
    }
    $ctx = hanaqbot_seo_contexto();
    if ( $ctx && '' !== $ctx['titulo_documento'] ) {
        return $ctx['titulo_documento'];
    }
    return $titulo;
}

add_filter( 'document_title_separator', 'hanaqbot_seo_filtrar_separador', 20 );
function hanaqbot_seo_filtrar_separador( $sep ) {
    return hanaqbot_seo_salida_activa() ? hanaqbot_seo_separador() : $sep;
}

add_filter( 'wp_robots', 'hanaqbot_seo_filtrar_robots', 20 );
function hanaqbot_seo_filtrar_robots( $robots ) {
    if ( ! hanaqbot_seo_salida_activa() || ! is_singular() ) {
        return $robots;
    }
    $post = get_queried_object();
    if ( $post instanceof WP_Post && hanaqbot_seo_es_tipo( $post ) && hanaqbot_seo_meta( $post->ID, 'noindex' ) ) {
        $robots['noindex'] = true;
        $robots['follow']  = true;
        unset( $robots['index'], $robots['max-image-preview'] );
    }
    return $robots;
}

/**
 * Excluye del sitemap nativo de WordPress lo marcado como noindex.
 */
add_filter( 'wp_sitemaps_posts_query_args', 'hanaqbot_seo_filtrar_sitemap', 20, 2 );
function hanaqbot_seo_filtrar_sitemap( $args, $post_type ) {
    if ( ! hanaqbot_seo_salida_activa() || ! in_array( $post_type, hanaqbot_seo_tipos(), true ) ) {
        return $args;
    }
    $excluir = array(
        'key'     => HANAQBOT_SEO_PREFIX . 'noindex',
        'compare' => 'NOT EXISTS',
    );
    $args['meta_query'] = empty( $args['meta_query'] )
        ? array( $excluir )
        : array( 'relation' => 'AND', $args['meta_query'], $excluir );
    return $args;
}

add_action( 'wp_head', 'hanaqbot_seo_imprimir_meta', 1 );
function hanaqbot_seo_imprimir_meta() {
    if ( ! hanaqbot_seo_salida_activa() ) {
        return;
    }
    $ctx = hanaqbot_seo_contexto();
    if ( ! $ctx ) {
        return;
    }

    $tags = array();
    if ( '' !== $ctx['descripcion'] ) {
        $tags[] = array( 'name', 'description', $ctx['descripcion'] );
    }

    if ( (int) hanaqbot_seo_opt( 'hanaqbot_seo_og' ) ) {
        $tags[] = array( 'property', 'og:locale', get_locale() );
        $tags[] = array( 'property', 'og:type', $ctx['og_type'] );
        $tags[] = array( 'property', 'og:title', $ctx['titulo'] );
        if ( '' !== $ctx['descripcion'] ) {
            $tags[] = array( 'property', 'og:description', $ctx['descripcion'] );
        }
        if ( '' !== $ctx['url'] ) {
            $tags[] = array( 'property', 'og:url', $ctx['url'] );
        }
        $tags[] = array( 'property', 'og:site_name', hanaqbot_nombre_empresa() );

        $img = $ctx['imagen'];
        if ( $img ) {
            $tags[] = array( 'property', 'og:image', $img['url'] );
            if ( $img['ancho'] && $img['alto'] ) {
                $tags[] = array( 'property', 'og:image:width', $img['ancho'] );
                $tags[] = array( 'property', 'og:image:height', $img['alto'] );
            }
            $tags[] = array( 'property', 'og:image:alt', '' !== $img['alt'] ? $img['alt'] : $ctx['titulo'] );
        }

        if ( 'article' === $ctx['og_type'] && $ctx['post_id'] ) {
            $tags[] = array( 'property', 'article:published_time', get_post_time( 'c', true, $ctx['post_id'] ) );
            $tags[] = array( 'property', 'article:modified_time', get_post_modified_time( 'c', true, $ctx['post_id'] ) );
        }

        if ( 'product' === $ctx['og_type'] && function_exists( 'wc_get_product' ) ) {
            $product = wc_get_product( $ctx['post_id'] );
            if ( $product && '' !== (string) $product->get_price() ) {
                $tags[] = array( 'property', 'product:price:amount', wc_format_decimal( $product->get_price(), wc_get_price_decimals() ) );
                $tags[] = array( 'property', 'product:price:currency', get_woocommerce_currency() );
            }
            if ( $product ) {
                $estados = array( 'instock' => 'in stock', 'outofstock' => 'out of stock', 'onbackorder' => 'preorder' );
                $estado  = $product->get_stock_status();
                if ( isset( $estados[ $estado ] ) ) {
                    $tags[] = array( 'property', 'product:availability', $estados[ $estado ] );
                }
            }
        }

        $tags[] = array( 'name', 'twitter:card', $img ? 'summary_large_image' : 'summary' );
        $tags[] = array( 'name', 'twitter:title', $ctx['titulo'] );
        if ( '' !== $ctx['descripcion'] ) {
            $tags[] = array( 'name', 'twitter:description', $ctx['descripcion'] );
        }
        if ( $img ) {
            $tags[] = array( 'name', 'twitter:image', $img['url'] );
        }
        $twitter = (string) hanaqbot_seo_opt( 'hanaqbot_seo_twitter' );
        if ( '' !== $twitter ) {
            $tags[] = array( 'name', 'twitter:site', '@' . $twitter );
        }
    }

    $tags = apply_filters( 'hanaqbot_seo_meta_tags', $tags, $ctx );
    if ( empty( $tags ) ) {
        return;
    }

    echo "\n<!-- Hanaq Bot SEO -->\n";
    foreach ( $tags as $tag ) {
        $valor = in_array( $tag[1], array( 'og:url', 'og:image', 'twitter:image' ), true ) ? esc_url( $tag[2] ) : esc_attr( $tag[2] );
        printf( '<meta %s="%s" content="%s">' . "\n", esc_attr( $tag[0] ), esc_attr( $tag[1] ), $valor ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado arriba.
    }
    echo "<!-- / Hanaq Bot SEO -->\n";
}

// ========================================================================
// DATOS ESTRUCTURADOS (JSON-LD)
// ========================================================================

/**
 * @types que WooCommerce ya preparó para esta página (para no duplicarlos).
 */
function hanaqbot_seo_tipos_schema_wc() {
    if ( ! function_exists( 'WC' ) || ! isset( WC()->structured_data ) || ! method_exists( WC()->structured_data, 'get_data' ) ) {
        return array();
    }
    $tipos = array();
    foreach ( (array) WC()->structured_data->get_data() as $item ) {
        if ( is_array( $item ) && isset( $item['@type'] ) && is_string( $item['@type'] ) ) {
            $tipos[] = $item['@type'];
        }
    }
    return array_unique( $tipos );
}

function hanaqbot_seo_schema_organizacion() {
    $home  = home_url( '/' );
    $tipos = array( 'Organization', 'OnlineStore', 'LocalBusiness', 'Store' );
    $tipo  = (string) hanaqbot_seo_opt( 'hanaqbot_seo_org_tipo' );

    $org = array(
        '@type' => in_array( $tipo, $tipos, true ) ? $tipo : 'Organization',
        '@id'   => $home . '#organization',
        'name'  => hanaqbot_nombre_empresa(),
        'url'   => $home,
    );

    $logo = hanaqbot_seo_logo();
    if ( $logo ) {
        $org['logo'] = array_filter( array(
            '@type'  => 'ImageObject',
            'url'    => $logo['url'],
            'width'  => $logo['ancho'],
            'height' => $logo['alto'],
        ) );
        $org['image'] = $logo['url'];
    }

    $perfiles = array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) hanaqbot_seo_opt( 'hanaqbot_seo_perfiles' ) ) ) ) );
    if ( ! empty( $perfiles ) ) {
        $org['sameAs'] = $perfiles;
    }

    $telefono = (string) hanaqbot_seo_opt( 'hanaqbot_seo_telefono' );
    if ( '' !== $telefono ) {
        $org['telephone'] = $telefono;
    }

    $direccion = array_filter( array(
        'streetAddress'   => (string) hanaqbot_seo_opt( 'hanaqbot_seo_direccion' ),
        'addressLocality' => (string) hanaqbot_seo_opt( 'hanaqbot_seo_ciudad' ),
        'addressRegion'   => (string) hanaqbot_seo_opt( 'hanaqbot_seo_region' ),
        'postalCode'      => (string) hanaqbot_seo_opt( 'hanaqbot_seo_cp' ),
        'addressCountry'  => (string) hanaqbot_seo_opt( 'hanaqbot_seo_pais' ),
    ) );
    if ( ! empty( $direccion['streetAddress'] ) || ! empty( $direccion['addressLocality'] ) ) {
        $org['address'] = array( '@type' => 'PostalAddress' ) + $direccion;
    }

    return $org;
}

/**
 * Migas de pan de la página actual.
 *
 * @return array lista de array( nombre, url )
 */
function hanaqbot_seo_migas( $ctx ) {
    $migas = array( array( __( 'Inicio', 'hanaq-bot' ), home_url( '/' ) ) );

    if ( 'termino' === $ctx['tipo'] ) {
        $term = $ctx['termino'];
        foreach ( array_reverse( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $anc_id ) {
            $anc  = get_term( $anc_id, $term->taxonomy );
            $link = get_term_link( $anc );
            if ( $anc && ! is_wp_error( $anc ) && ! is_wp_error( $link ) ) {
                $migas[] = array( $anc->name, $link );
            }
        }
        $migas[] = array( $term->name, $ctx['url'] );
        return $migas;
    }

    if ( 'post' !== $ctx['tipo'] ) {
        return array();
    }

    $post = get_post( $ctx['post_id'] );
    if ( (int) get_option( 'page_on_front' ) === $post->ID ) {
        return array();
    }

    if ( 'page' === $post->post_type ) {
        foreach ( array_reverse( get_post_ancestors( $post ) ) as $anc_id ) {
            $migas[] = array( hanaqbot_seo_titulo_plano( $anc_id ), get_permalink( $anc_id ) );
        }
    } else {
        $taxonomia = '';
        if ( 'product' === $post->post_type ) {
            $shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
            if ( $shop_id > 0 && (int) get_option( 'page_on_front' ) !== $shop_id ) {
                $migas[] = array( hanaqbot_seo_titulo_plano( $shop_id ), get_permalink( $shop_id ) );
            }
            $taxonomia = 'product_cat';
        } elseif ( 'post' === $post->post_type ) {
            $taxonomia = 'category';
        } else {
            $link = get_post_type_archive_link( $post->post_type );
            $obj  = get_post_type_object( $post->post_type );
            if ( $link && $obj ) {
                $migas[] = array( $obj->labels->name, $link );
            }
        }

        if ( '' !== $taxonomia ) {
            // La categoría más profunda da la ruta más específica.
            $mejor = null;
            $prof  = -1;
            $terms = get_the_terms( $post, $taxonomia );
            if ( is_array( $terms ) ) {
                foreach ( $terms as $t ) {
                    $n = count( get_ancestors( $t->term_id, $taxonomia, 'taxonomy' ) );
                    if ( $n > $prof ) {
                        $prof  = $n;
                        $mejor = $t;
                    }
                }
            }
            if ( $mejor ) {
                $ids = array_reverse( get_ancestors( $mejor->term_id, $taxonomia, 'taxonomy' ) );
                $ids[] = $mejor->term_id;
                foreach ( $ids as $tid ) {
                    $t    = get_term( $tid, $taxonomia );
                    $link = get_term_link( $t );
                    if ( $t && ! is_wp_error( $t ) && ! is_wp_error( $link ) ) {
                        $migas[] = array( $t->name, $link );
                    }
                }
            }
        }
    }

    $migas[] = array( hanaqbot_seo_titulo_plano( $post ), $ctx['url'] );
    return $migas;
}

/**
 * Arma el @graph de la página actual.
 */
function hanaqbot_seo_schema_grafo( $ctx ) {
    $home    = home_url( '/' );
    $site_id = $home . '#website';
    $org_id  = $home . '#organization';
    $wc      = hanaqbot_seo_tipos_schema_wc();
    $idioma  = get_bloginfo( 'language' );

    $grafo   = array( hanaqbot_seo_schema_organizacion() );
    if ( ! in_array( 'WebSite', $wc, true ) ) {
        $grafo[] = array(
            '@type'      => 'WebSite',
            '@id'        => $site_id,
            'url'        => $home,
            'name'       => get_bloginfo( 'name' ),
            'publisher'  => array( '@id' => $org_id ),
            'inLanguage' => $idioma,
        );
    }

    if ( ! $ctx || '' === $ctx['url'] ) {
        return $grafo;
    }

    $page_id = $ctx['url'] . '#webpage';
    $pagina  = array(
        '@type'      => $ctx['esquema'],
        '@id'        => $page_id,
        'url'        => $ctx['url'],
        'name'       => '' !== $ctx['titulo_documento'] ? $ctx['titulo_documento'] : $ctx['titulo'],
        'isPartOf'   => array( '@id' => $site_id ),
        'inLanguage' => $idioma,
    );
    if ( '' !== $ctx['descripcion'] ) {
        $pagina['description'] = $ctx['descripcion'];
    }
    if ( $ctx['imagen'] ) {
        $pagina['primaryImageOfPage'] = array( '@type' => 'ImageObject', 'url' => $ctx['imagen']['url'] );
    }
    if ( $ctx['post_id'] ) {
        $pagina['datePublished'] = get_post_time( 'c', true, $ctx['post_id'] );
        $pagina['dateModified']  = get_post_modified_time( 'c', true, $ctx['post_id'] );
    }
    if ( 'product' === $ctx['post_type'] && 'post' === $ctx['tipo'] && in_array( 'Product', $wc, true ) ) {
        // @id con el que WooCommerce identifica su Product.
        $pagina['mainEntity'] = array( '@id' => get_permalink( $ctx['post_id'] ) . '#product' );
    }

    $migas = hanaqbot_seo_migas( $ctx );
    if ( count( $migas ) > 1 && ! in_array( 'BreadcrumbList', $wc, true ) ) {
        $items = array();
        foreach ( $migas as $i => $miga ) {
            $items[] = array(
                '@type'    => 'ListItem',
                'position' => $i + 1,
                'name'     => $miga[0],
                'item'     => $miga[1],
            );
        }
        $grafo[] = array(
            '@type'           => 'BreadcrumbList',
            '@id'             => $ctx['url'] . '#breadcrumb',
            'itemListElement' => $items,
        );
        $pagina['breadcrumb'] = array( '@id' => $ctx['url'] . '#breadcrumb' );
    }

    $grafo[] = $pagina;

    if ( 'post' === $ctx['post_type'] && 'post' === $ctx['tipo'] ) {
        $post    = get_post( $ctx['post_id'] );
        $articulo = array(
            '@type'            => 'BlogPosting',
            '@id'              => $ctx['url'] . '#article',
            'headline'         => hanaqbot_seo_recortar( hanaqbot_seo_titulo_plano( $post ), 110, false ),
            'datePublished'    => get_post_time( 'c', true, $post ),
            'dateModified'     => get_post_modified_time( 'c', true, $post ),
            'mainEntityOfPage' => array( '@id' => $page_id ),
            'isPartOf'         => array( '@id' => $page_id ),
            'publisher'        => array( '@id' => $org_id ),
            'inLanguage'       => $idioma,
            'author'           => array(
                '@type' => 'Person',
                'name'  => get_the_author_meta( 'display_name', $post->post_author ),
                'url'   => get_author_posts_url( $post->post_author ),
            ),
        );
        if ( '' !== $ctx['descripcion'] ) {
            $articulo['description'] = $ctx['descripcion'];
        }
        if ( $ctx['imagen'] ) {
            $articulo['image'] = $ctx['imagen']['url'];
        }
        $grafo[] = $articulo;
    }

    return $grafo;
}

// Al pie (después de WooCommerce, prioridad 10) para saber qué ya imprimió.
add_action( 'wp_footer', 'hanaqbot_seo_imprimir_schema', 20 );
function hanaqbot_seo_imprimir_schema() {
    if ( ! hanaqbot_seo_salida_activa() || ! (int) hanaqbot_seo_opt( 'hanaqbot_seo_schema' ) ) {
        return;
    }
    $ctx = hanaqbot_seo_contexto();
    if ( ! $ctx && ! is_front_page() ) {
        return;
    }
    if ( $ctx && $ctx['post_id'] && '' !== get_post_field( 'post_password', $ctx['post_id'] ) ) {
        return;
    }

    $grafo = apply_filters( 'hanaqbot_seo_schema', hanaqbot_seo_schema_grafo( $ctx ), $ctx );
    if ( empty( $grafo ) ) {
        return;
    }

    $json = wp_json_encode(
        array( '@context' => 'https://schema.org', '@graph' => array_values( $grafo ) ),
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
    );
    echo '<script type="application/ld+json" class="hanaqbot-seo-schema">' . $json . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON con JSON_HEX_TAG.
}

/**
 * Enriquece el Product que imprime WooCommerce (no se imprime uno propio para
 * no duplicarlo): galería de imágenes, marca, GTIN, condición, devoluciones y envío.
 */
add_filter( 'woocommerce_structured_data_product', 'hanaqbot_seo_enriquecer_producto', 20, 2 );
function hanaqbot_seo_enriquecer_producto( $markup, $product ) {
    if ( ! hanaqbot_seo_activo() || ! (int) hanaqbot_seo_opt( 'hanaqbot_seo_schema' ) || ! is_object( $product ) || ! is_array( $markup ) ) {
        return $markup;
    }
    $id = $product->get_id();

    if ( empty( $markup['description'] ) ) {
        $desc = hanaqbot_seo_descripcion_post( $id );
        if ( '' !== $desc ) {
            $markup['description'] = $desc;
        }
    }

    $imagenes = array();
    foreach ( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) as $img_id ) {
        $url = $img_id ? wp_get_attachment_url( $img_id ) : '';
        if ( $url ) {
            $imagenes[] = $url;
        }
    }
    $imagenes = array_values( array_unique( $imagenes ) );
    if ( count( $imagenes ) > 1 ) {
        $markup['image'] = $imagenes;
    } elseif ( empty( $markup['image'] ) && ! empty( $imagenes ) ) {
        $markup['image'] = $imagenes[0];
    }

    if ( empty( $markup['brand'] ) ) {
        $marca = hanaqbot_seo_marca_producto( $product );
        if ( '' !== $marca ) {
            $markup['brand'] = array( '@type' => 'Brand', 'name' => $marca );
        }
    }

    if ( empty( $markup['gtin'] ) && empty( $markup['gtin8'] ) && empty( $markup['gtin12'] ) && empty( $markup['gtin13'] ) && empty( $markup['gtin14'] ) ) {
        $gtin = hanaqbot_seo_gtin_producto( $product );
        if ( '' !== $gtin ) {
            $markup['gtin'] = $gtin;
        }
    }

    if ( ! empty( $markup['offers'] ) && is_array( $markup['offers'] ) ) {
        $extras = hanaqbot_seo_extras_oferta();
        if ( ! empty( $extras ) ) {
            foreach ( $markup['offers'] as $i => $oferta ) {
                if ( is_array( $oferta ) ) {
                    // Lo que ya trae WooCommerce tiene prioridad.
                    $markup['offers'][ $i ] = $oferta + $extras;
                }
            }
        }
    }

    return $markup;
}

// ========================================================================
// TEXTO ALTERNATIVO AUTOMÁTICO
// ========================================================================

function hanaqbot_seo_alt_activo() {
    return ! is_admin() && hanaqbot_seo_activo() && (int) hanaqbot_seo_opt( 'hanaqbot_seo_alt_auto' );
}

/**
 * Título de un adjunto solo si describe algo (no "IMG_2034" ni "DSC-001").
 */
function hanaqbot_seo_titulo_adjunto_limpio( $titulo ) {
    $titulo = trim( preg_replace( '/[\-_]+/', ' ', (string) $titulo ) );
    $sin    = preg_replace( '/\b(img|image|imagen|dsc|dscn|dcim|pxl|photo|foto|screenshot|captura|whatsapp|wa|scaled|copia|copy|final|\d+x\d+)\b/i', '', $titulo );
    $sin    = preg_replace( '/[\d\s\.\(\)]+/', '', (string) $sin );
    return strlen( (string) $sin ) >= 3 ? $titulo : '';
}

/**
 * Propone un alt para un adjunto según dónde se muestra.
 */
function hanaqbot_seo_alt_sugerido( $adjunto ) {
    $adjunto = get_post( $adjunto );
    if ( ! $adjunto ) {
        return '';
    }

    // 1) El producto/página del loop actual si la imagen es suya.
    global $post;
    if ( $post instanceof WP_Post && hanaqbot_seo_es_tipo( $post ) ) {
        if ( (int) get_post_thumbnail_id( $post ) === $adjunto->ID ) {
            return hanaqbot_seo_titulo_plano( $post );
        }
        if ( 'product' === $post->post_type ) {
            $galeria = array_map( 'intval', explode( ',', (string) get_post_meta( $post->ID, '_product_image_gallery', true ) ) );
            if ( in_array( $adjunto->ID, $galeria, true ) ) {
                return hanaqbot_seo_titulo_plano( $post );
            }
        }
    }

    // 2) La entrada a la que se subió.
    if ( $adjunto->post_parent ) {
        $padre = get_post( $adjunto->post_parent );
        if ( $padre && 'publish' === $padre->post_status && hanaqbot_seo_es_tipo( $padre ) ) {
            return hanaqbot_seo_titulo_plano( $padre );
        }
    }

    // 3) El título del adjunto, si es descriptivo.
    return hanaqbot_seo_titulo_adjunto_limpio( $adjunto->post_title );
}

add_filter( 'wp_get_attachment_image_attributes', 'hanaqbot_seo_alt_imagen', 20, 2 );
function hanaqbot_seo_alt_imagen( $attr, $adjunto ) {
    if ( ! hanaqbot_seo_alt_activo() || ( isset( $attr['alt'] ) && '' !== trim( $attr['alt'] ) ) ) {
        return $attr;
    }
    $alt = hanaqbot_seo_alt_sugerido( $adjunto );
    if ( '' !== $alt ) {
        $attr['alt'] = $alt;
    }
    return $attr;
}

add_filter( 'wp_content_img_tag', 'hanaqbot_seo_alt_contenido', 20, 3 );
function hanaqbot_seo_alt_contenido( $img, $context, $adjunto_id ) {
    if ( ! hanaqbot_seo_alt_activo() ) {
        return $img;
    }
    $alt_vacio = (bool) preg_match( '/\salt\s*=\s*(["\'])\s*\1/i', $img );
    if ( ! $alt_vacio && preg_match( '/\salt\s*=/i', $img ) ) {
        return $img; // ya tiene alt
    }

    $alt = '';
    if ( $adjunto_id ) {
        $alt = trim( (string) get_post_meta( $adjunto_id, '_wp_attachment_image_alt', true ) );
        if ( '' === $alt ) {
            $alt = hanaqbot_seo_alt_sugerido( $adjunto_id );
        }
    }
    if ( '' === $alt ) {
        global $post;
        if ( $post instanceof WP_Post && hanaqbot_seo_es_tipo( $post ) ) {
            $alt = hanaqbot_seo_titulo_plano( $post );
        }
    }
    if ( '' === $alt ) {
        return $img;
    }

    if ( $alt_vacio ) {
        return preg_replace( '/\salt\s*=\s*(["\'])\s*\1/i', ' alt="' . esc_attr( $alt ) . '"', $img, 1 );
    }
    return preg_replace( '/^<img\b/i', '<img alt="' . esc_attr( $alt ) . '"', $img, 1 );
}
