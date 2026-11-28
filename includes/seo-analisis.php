<?php
/**
 * Módulo SEO — análisis on-page.
 *
 * hanaqbot_seo_analizar() recibe los datos de una entrada (guardados o los que
 * hay en el editor sin guardar) y devuelve un puntaje 0-100 con la lista de
 * revisiones. Lo usan la caja del editor, la columna "SEO" y la pestaña SEO.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Datos de una entrada tal como están guardados.
 *
 * @return array|null
 */
function hanaqbot_seo_datos_post( $post_id ) {
    $post = get_post( $post_id );
    if ( ! $post ) {
        return null;
    }

    $d = array(
        'post_id'          => $post->ID,
        'tipo'             => $post->post_type,
        'titulo'           => html_entity_decode( wp_strip_all_tags( $post->post_title ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
        'slug'             => $post->post_name,
        'contenido'        => hanaqbot_seo_contenido_post( $post ),
        'extracto'         => (string) $post->post_excerpt,
        'seo_titulo'       => (string) hanaqbot_seo_meta( $post->ID, 'titulo' ),
        'seo_desc'         => (string) hanaqbot_seo_meta( $post->ID, 'descripcion' ),
        'keyword'          => (string) hanaqbot_seo_meta( $post->ID, 'keyword' ),
        'noindex'          => (bool) hanaqbot_seo_meta( $post->ID, 'noindex' ),
        'imagen_destacada' => has_post_thumbnail( $post ),
        'url'              => get_permalink( $post ),
        'producto'         => null,
    );

    if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
        $product = wc_get_product( $post->ID );
        if ( $product ) {
            $d['producto'] = hanaqbot_seo_datos_producto( $product );
        }
    }

    return $d;
}

/**
 * Datos del producto que interesan al análisis y a la IA.
 */
function hanaqbot_seo_datos_producto( $product ) {
    $id   = $product->get_id();
    $cats = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'names' ) );

    $atributos = array();
    foreach ( $product->get_attributes() as $attr ) {
        if ( ! is_object( $attr ) || ! $attr->get_visible() ) {
            continue;
        }
        $valores = $attr->is_taxonomy()
            ? wc_get_product_terms( $id, $attr->get_name(), array( 'fields' => 'names' ) )
            : $attr->get_options();
        if ( ! empty( $valores ) ) {
            $atributos[ wc_attribute_label( $attr->get_name() ) ] = implode( ', ', (array) $valores );
        }
    }

    $campos = array();
    foreach ( hanaqbot_obtener_campos() as $clave => $campo ) {
        if ( empty( $campo['habilitado'] ) ) {
            continue;
        }
        $valor = get_post_meta( $id, HANAQBOT_META_PREFIX . $clave, true );
        if ( '' !== $valor && null !== $valor ) {
            $campos[ $campo['etiqueta'] ] = wp_strip_all_tags( $valor ) . ( ! empty( $campo['sufijo'] ) ? ' ' . $campo['sufijo'] : '' );
        }
    }

    return array(
        'precio'     => (string) $product->get_price(),
        'precio_txt' => '' !== (string) $product->get_price() ? html_entity_decode( wp_strip_all_tags( wc_price( $product->get_price() ) ), ENT_QUOTES, 'UTF-8' ) : '',
        'sku'        => (string) $product->get_sku(),
        'galeria'    => count( $product->get_gallery_image_ids() ),
        'marca'      => hanaqbot_seo_marca_producto( $product ),
        'categorias' => is_wp_error( $cats ) ? array() : $cats,
        'atributos'  => $atributos,
        'campos'     => $campos,
    );
}

/**
 * Título que verá Google: el SEO propio (con marca) o el de WordPress.
 */
function hanaqbot_seo_titulo_efectivo( $d ) {
    $propio = hanaqbot_seo_linea( $d['seo_titulo'] );
    if ( '' !== $propio ) {
        $sufijo = hanaqbot_seo_sufijo_marca();
        if ( '' !== $sufijo && false === stripos( $propio, hanaqbot_nombre_empresa() ) ) {
            $propio .= $sufijo;
        }
        return $propio;
    }
    return trim( $d['titulo'] . ' ' . hanaqbot_seo_separador() . ' ' . get_bloginfo( 'name' ) );
}

/**
 * Cuenta cuántas veces aparece una frase en un texto (sin tildes, sin mayúsculas,
 * respetando límites de palabra).
 */
function hanaqbot_seo_contar_frase( $texto, $frase ) {
    $frase = trim( hanaqbot_seo_normalizar( $frase ) );
    if ( '' === $frase ) {
        return 0;
    }
    $patron = '/(?<![\p{L}\p{N}])' . preg_replace( '/\s+/', '\s+', preg_quote( $frase, '/' ) ) . '(?![\p{L}\p{N}])/u';
    return (int) preg_match_all( $patron, hanaqbot_seo_normalizar( $texto ) );
}

function hanaqbot_seo_contar_palabras( $texto ) {
    return (int) preg_match_all( '/[\p{L}\p{N}]+/u', (string) $texto );
}

/**
 * Analiza una entrada.
 *
 * @param array $d Datos como los de hanaqbot_seo_datos_post().
 * @return array puntaje (0-100), nivel (bueno|mejorable|debil), checks[] (estado, texto, peso)
 */
function hanaqbot_seo_analizar( $d ) {
    $checks = array();
    $add    = function ( $estado, $texto, $peso = 1 ) use ( &$checks ) {
        $checks[] = array( 'estado' => $estado, 'texto' => $texto, 'peso' => $peso );
    };

    $es_producto = 'product' === $d['tipo'];
    $html        = (string) $d['contenido'];
    $texto       = hanaqbot_seo_texto_plano( $html );
    $palabras    = hanaqbot_seo_contar_palabras( $texto );
    $keyword     = hanaqbot_seo_linea( $d['keyword'] );
    $titulo      = hanaqbot_seo_titulo_efectivo( $d );
    $len_titulo  = mb_strlen( $titulo );
    $desc        = hanaqbot_seo_linea( $d['seo_desc'] );
    $len_desc    = mb_strlen( $desc );
    $slug        = '' !== (string) $d['slug'] ? (string) $d['slug'] : sanitize_title( $d['titulo'] );

    // --- Título SEO ---
    /* translators: %1$s título, %2$d caracteres */
    $msg_titulo = sprintf( __( '«%1$s» (%2$d caracteres).', 'hanaq-bot' ), $titulo, $len_titulo );
    if ( $len_titulo > 70 ) {
        $add( 'error', __( 'El título es muy largo y Google lo cortará; lo ideal es 30 a 60 caracteres.', 'hanaq-bot' ) . ' ' . $msg_titulo, 2 );
    } elseif ( $len_titulo > 60 ) {
        $add( 'aviso', __( 'El título pasa de 60 caracteres y puede verse cortado en Google.', 'hanaq-bot' ) . ' ' . $msg_titulo, 2 );
    } elseif ( $len_titulo < 30 ) {
        $add( 'aviso', __( 'El título es corto: aprovecha hasta 60 caracteres para describir mejor la página.', 'hanaq-bot' ) . ' ' . $msg_titulo, 2 );
    } elseif ( '' === hanaqbot_seo_linea( $d['seo_titulo'] ) ) {
        $add( 'aviso', __( 'No hay título SEO propio; se usa el de WordPress.', 'hanaq-bot' ) . ' ' . $msg_titulo, 2 );
    } else {
        $add( 'ok', __( 'El título SEO tiene buena longitud.', 'hanaq-bot' ) . ' ' . $msg_titulo, 2 );
    }

    // --- Meta descripción ---
    if ( '' === $desc ) {
        $add( 'aviso', __( 'Sin meta descripción propia: se usará un extracto automático del contenido. Una descripción escrita (o generada con IA) atrae más clics.', 'hanaq-bot' ), 2 );
    } elseif ( $len_desc < 70 ) {
        /* translators: %d caracteres */
        $add( 'error', sprintf( __( 'La meta descripción es muy corta (%d caracteres); apunta a 120-160.', 'hanaq-bot' ), $len_desc ), 2 );
    } elseif ( $len_desc < 120 ) {
        /* translators: %d caracteres */
        $add( 'aviso', sprintf( __( 'La meta descripción podría ser más completa (%d caracteres; ideal 120-160).', 'hanaq-bot' ), $len_desc ), 2 );
    } elseif ( $len_desc > 160 ) {
        /* translators: %d caracteres */
        $add( 'aviso', sprintf( __( 'La meta descripción tiene %d caracteres y Google la cortará pasados los 160.', 'hanaq-bot' ), $len_desc ), 2 );
    } else {
        /* translators: %d caracteres */
        $add( 'ok', sprintf( __( 'La meta descripción tiene buena longitud (%d caracteres).', 'hanaq-bot' ), $len_desc ), 2 );
    }

    // --- Palabra clave ---
    if ( '' === $keyword ) {
        $add( 'aviso', __( 'Define una palabra clave principal (la búsqueda con la que quieres aparecer) para evaluar la optimización.', 'hanaq-bot' ), 2 );
    } else {
        if ( hanaqbot_seo_contar_frase( $titulo, $keyword ) ) {
            $pos = strpos( hanaqbot_seo_normalizar( $titulo ), hanaqbot_seo_normalizar( $keyword ) );
            if ( false !== $pos && $pos <= strlen( $titulo ) / 2 ) {
                $add( 'ok', __( 'La palabra clave está al inicio del título.', 'hanaq-bot' ), 2 );
            } else {
                $add( 'aviso', __( 'La palabra clave está en el título, pero rinde más si va al inicio.', 'hanaq-bot' ), 2 );
            }
        } else {
            $add( 'error', __( 'La palabra clave no aparece en el título SEO.', 'hanaq-bot' ), 2 );
        }

        $desc_eval = '' !== $desc ? $desc : hanaqbot_seo_recortar( hanaqbot_seo_texto_plano( '' !== trim( $d['extracto'] ) ? $d['extracto'] : $html ) );
        if ( hanaqbot_seo_contar_frase( $desc_eval, $keyword ) ) {
            $add( 'ok', __( 'La palabra clave aparece en la meta descripción.', 'hanaq-bot' ) );
        } else {
            $add( 'aviso', __( 'Incluye la palabra clave en la meta descripción (Google la resalta en negrita).', 'hanaq-bot' ) );
        }

        if ( false !== strpos( $slug, sanitize_title( $keyword ) ) ) {
            $add( 'ok', __( 'La palabra clave está en la URL.', 'hanaq-bot' ) );
        } else {
            /* translators: %s slug */
            $add( 'aviso', sprintf( __( 'La URL (%s) no contiene la palabra clave.', 'hanaq-bot' ), $slug ) );
        }

        if ( $palabras > 0 ) {
            $inicio = implode( ' ', array_slice( preg_split( '/\s+/u', $texto ), 0, 100 ) );
            if ( hanaqbot_seo_contar_frase( $inicio, $keyword ) ) {
                $add( 'ok', __( 'La palabra clave aparece al comienzo del contenido.', 'hanaq-bot' ) );
            } else {
                $add( 'aviso', __( 'Menciona la palabra clave en el primer párrafo.', 'hanaq-bot' ) );
            }

            $veces    = hanaqbot_seo_contar_frase( $texto, $keyword );
            $densidad = $veces * hanaqbot_seo_contar_palabras( $keyword ) / $palabras * 100;
            $dens_txt = number_format_i18n( $densidad, 1 );
            if ( 0 === $veces ) {
                $add( 'error', __( 'La palabra clave no aparece en el contenido.', 'hanaq-bot' ), 2 );
            } elseif ( $densidad > 3 ) {
                /* translators: %1$d veces, %2$s densidad */
                $add( 'aviso', sprintf( __( 'La palabra clave aparece %1$d veces (%2$s %%): puede parecer relleno. Usa sinónimos.', 'hanaq-bot' ), $veces, $dens_txt ), 1 );
            } elseif ( $densidad < 0.5 && $palabras > 150 ) {
                /* translators: %1$d veces, %2$s densidad */
                $add( 'aviso', sprintf( __( 'La palabra clave aparece poco (%1$d veces, %2$s %%). Menciónala un par de veces más de forma natural.', 'hanaq-bot' ), $veces, $dens_txt ), 1 );
            } else {
                /* translators: %1$d veces, %2$s densidad */
                $add( 'ok', sprintf( __( 'Uso natural de la palabra clave (%1$d veces, %2$s %%).', 'hanaq-bot' ), $veces, $dens_txt ), 1 );
            }

            if ( preg_match_all( '/<h[2-3]\b[^>]*>(.*?)<\/h[2-3]>/is', $html, $m ) ) {
                $en_subtitulo = false;
                foreach ( $m[1] as $h ) {
                    if ( hanaqbot_seo_contar_frase( wp_strip_all_tags( $h ), $keyword ) ) {
                        $en_subtitulo = true;
                        break;
                    }
                }
                if ( $en_subtitulo ) {
                    $add( 'ok', __( 'La palabra clave aparece en un subtítulo.', 'hanaq-bot' ), 0.5 );
                } else {
                    $add( 'aviso', __( 'Usa la palabra clave (o una variante) en algún subtítulo H2/H3.', 'hanaq-bot' ), 0.5 );
                }
            }
        }
    }

    // --- Cantidad de texto ---
    $min_ok    = $es_producto ? 150 : 300;
    $min_error = $es_producto ? 50 : 150;
    if ( $palabras < $min_error ) {
        /* translators: %1$d palabras, %2$d mínimo */
        $add( 'error', sprintf( _n( 'Hay muy poco texto (%1$d palabra). Google necesita contenido para entender la página: apunta a %2$d o más.', 'Hay muy poco texto (%1$d palabras). Google necesita contenido para entender la página: apunta a %2$d o más.', $palabras, 'hanaq-bot' ), $palabras, $min_ok ), 2 );
    } elseif ( $palabras < $min_ok ) {
        /* translators: %1$d palabras, %2$d mínimo */
        $add( 'aviso', sprintf( __( 'El contenido es breve (%1$d palabras); se recomienda %2$d o más.', 'hanaq-bot' ), $palabras, $min_ok ), 2 );
    } else {
        /* translators: %d palabras */
        $add( 'ok', sprintf( __( 'Buena cantidad de texto (%d palabras).', 'hanaq-bot' ), $palabras ), 2 );
    }

    // --- Estructura ---
    if ( preg_match( '/<h1\b/i', $html ) ) {
        $add( 'aviso', __( 'El contenido incluye un H1; el tema ya muestra el título como H1. Usa H2 y H3 dentro del texto.', 'hanaq-bot' ) );
    }
    if ( $palabras >= 250 ) {
        if ( preg_match( '/<h[2-4]\b/i', $html ) ) {
            $add( 'ok', __( 'El texto está organizado con subtítulos.', 'hanaq-bot' ) );
        } else {
            $add( 'aviso', __( 'Divide el texto con subtítulos (H2/H3): facilita la lectura y ayuda a Google.', 'hanaq-bot' ) );
        }
    }

    if ( $palabras >= 50 ) {
        $oraciones = array_filter( preg_split( '/[.!?¡¿…]+/u', $texto ), function ( $o ) {
            return hanaqbot_seo_contar_palabras( $o ) > 0;
        } );
        $promedio = count( $oraciones ) ? $palabras / count( $oraciones ) : 0;
        if ( $promedio > 25 ) {
            /* translators: %d palabras */
            $add( 'aviso', sprintf( __( 'Las oraciones son largas (%d palabras en promedio). Frases más cortas se leen mejor en el celular.', 'hanaq-bot' ), round( $promedio ) ), 0.5 );
        } else {
            $add( 'ok', __( 'Oraciones de largo cómodo para leer.', 'hanaq-bot' ), 0.5 );
        }
    }

    // --- Enlaces internos ---
    $host    = wp_parse_url( home_url(), PHP_URL_HOST );
    $internos = 0;
    if ( preg_match_all( '/<a\s[^>]*href=(["\'])(.*?)\1/i', $html, $m ) ) {
        foreach ( $m[2] as $href ) {
            $h = wp_parse_url( $href, PHP_URL_HOST );
            if ( ( '/' === substr( $href, 0, 1 ) && '//' !== substr( $href, 0, 2 ) ) || ( $h && $h === $host ) ) {
                $internos++;
            }
        }
    }
    if ( $internos > 0 ) {
        /* translators: %d enlaces */
        $add( 'ok', sprintf( _n( 'Tiene %d enlace interno.', 'Tiene %d enlaces internos.', $internos, 'hanaq-bot' ), $internos ) );
    } else {
        $add( 'aviso', $es_producto
            ? __( 'Agrega un enlace interno (a la categoría o a un producto relacionado).', 'hanaq-bot' )
            : __( 'Agrega al menos un enlace interno a otra página o producto del sitio.', 'hanaq-bot' ) );
    }

    // --- Imágenes ---
    if ( ! $d['imagen_destacada'] ) {
        if ( $es_producto ) {
            $add( 'error', __( 'El producto no tiene imagen principal: Google la exige para mostrarlo como resultado enriquecido.', 'hanaq-bot' ), 2 );
        } else {
            $add( 'aviso', __( 'Sin imagen destacada: al compartir en redes se usará la imagen por defecto.', 'hanaq-bot' ) );
        }
    } else {
        $add( 'ok', $es_producto ? __( 'Tiene imagen principal.', 'hanaq-bot' ) : __( 'Tiene imagen destacada.', 'hanaq-bot' ), $es_producto ? 2 : 1 );
    }

    if ( preg_match_all( '/<img\b[^>]*>/i', $html, $m ) ) {
        $sin_alt = 0;
        foreach ( $m[0] as $img ) {
            if ( ! preg_match( '/\salt\s*=\s*(["\'])\s*\S.*?\1/i', $img ) ) {
                $sin_alt++;
            }
        }
        if ( $sin_alt ) {
            $auto = (int) hanaqbot_seo_opt( 'hanaqbot_seo_alt_auto' )
                ? ' ' . __( 'Hanaq Bot les pone uno automático, pero uno escrito a mano describe mejor la imagen.', 'hanaq-bot' )
                : '';
            /* translators: %d imágenes */
            $add( 'aviso', sprintf( _n( '%d imagen del contenido no tiene texto alternativo.', '%d imágenes del contenido no tienen texto alternativo.', $sin_alt, 'hanaq-bot' ), $sin_alt ) . $auto );
        } else {
            $add( 'ok', __( 'Todas las imágenes del contenido tienen texto alternativo.', 'hanaq-bot' ) );
        }
    }

    // --- Producto ---
    if ( $es_producto ) {
        if ( '' === trim( hanaqbot_seo_texto_plano( $d['extracto'] ) ) ) {
            $add( 'aviso', __( 'Agrega una descripción corta: se muestra junto al precio y se usa como meta descripción automática.', 'hanaq-bot' ) );
        }
        $p = is_array( $d['producto'] ) ? $d['producto'] : array();
        if ( isset( $p['precio'] ) ) {
            if ( '' === $p['precio'] ) {
                $add( 'error', __( 'El producto no tiene precio: Google no puede mostrarlo con precio ni disponibilidad.', 'hanaq-bot' ), 2 );
            }
            if ( '' === $p['sku'] ) {
                $add( 'aviso', __( 'Agrega un SKU (código del producto) para los datos estructurados.', 'hanaq-bot' ), 0.5 );
            }
            if ( '' === $p['marca'] ) {
                $add( 'aviso', __( 'No hay marca para este producto. Configura de dónde sale en Hanaq Bot › SEO.', 'hanaq-bot' ), 0.5 );
            }
            if ( 0 === (int) $p['galeria'] ) {
                $add( 'aviso', __( 'Agrega más fotos a la galería: Google recomienda varias imágenes del producto.', 'hanaq-bot' ), 0.5 );
            }
        }
    }

    // --- URL ---
    if ( strlen( $slug ) > 75 ) {
        $add( 'aviso', __( 'La URL es muy larga; acórtala a las palabras importantes.', 'hanaq-bot' ), 0.5 );
    }

    // --- Indexación (informativo, no suma ni resta) ---
    if ( ! empty( $d['noindex'] ) ) {
        $add( 'aviso', __( 'Está marcada como «noindex»: Google no la mostrará en los resultados.', 'hanaq-bot' ), 0 );
    }

    // --- Puntaje ---
    $valor = array( 'ok' => 1, 'aviso' => 0.5, 'error' => 0 );
    $total = 0;
    $suma  = 0;
    foreach ( $checks as $c ) {
        $total += $c['peso'];
        $suma  += $c['peso'] * $valor[ $c['estado'] ];
    }
    $puntaje = $total > 0 ? (int) round( $suma / $total * 100 ) : 0;

    $orden = array( 'error' => 0, 'aviso' => 1, 'ok' => 2 );
    usort( $checks, function ( $a, $b ) use ( $orden ) {
        return $orden[ $a['estado'] ] - $orden[ $b['estado'] ];
    } );

    return array(
        'puntaje' => $puntaje,
        'nivel'   => hanaqbot_seo_nivel( $puntaje ),
        'checks'  => $checks,
    );
}

function hanaqbot_seo_nivel( $puntaje ) {
    if ( $puntaje >= 80 ) {
        return 'bueno';
    }
    return $puntaje >= 50 ? 'mejorable' : 'debil';
}

/**
 * Recalcula y guarda el puntaje SEO de una entrada.
 */
function hanaqbot_seo_actualizar_puntaje( $post_id ) {
    $d = hanaqbot_seo_datos_post( $post_id );
    if ( ! $d ) {
        return 0;
    }
    $r = hanaqbot_seo_analizar( $d );
    update_post_meta( $post_id, HANAQBOT_SEO_PREFIX . 'puntaje', $r['puntaje'] );
    return $r['puntaje'];
}
