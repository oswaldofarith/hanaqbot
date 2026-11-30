<?php
/**
 * Módulo SEO — administración.
 *
 * - Caja "SEO — Hanaq Bot" en el editor de productos/páginas/entradas.
 * - Guardado de sus campos (con nonce) y sincronización con plugins SEO externos.
 * - Columna "SEO" con el puntaje en los listados.
 * - Pestaña "SEO" del panel (forma parte del formulario único del Settings API).
 * - Carga de assets del admin.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ========================================================================
// SANITIZACIÓN DE AJUSTES
// ========================================================================

function hanaqbot_seo_sanitize_tipos( $valor ) {
    if ( ! is_array( $valor ) ) {
        return array();
    }
    $validos = array_keys( hanaqbot_seo_tipos_disponibles() );
    return array_values( array_intersect( array_map( 'sanitize_key', $valor ), $validos ) );
}

function hanaqbot_seo_sanitize_salida( $valor ) {
    return 'forzar' === $valor ? 'forzar' : 'auto';
}

function hanaqbot_seo_sanitize_separador( $valor ) {
    return in_array( $valor, hanaqbot_seo_separadores(), true ) ? $valor : '–';
}

function hanaqbot_seo_sanitize_org_tipo( $valor ) {
    return in_array( $valor, array( 'Organization', 'OnlineStore', 'LocalBusiness', 'Store' ), true ) ? $valor : 'Organization';
}

function hanaqbot_seo_sanitize_condicion( $valor ) {
    return in_array( $valor, array( 'NewCondition', 'UsedCondition', 'RefurbishedCondition' ), true ) ? $valor : '';
}

function hanaqbot_seo_sanitize_pais( $valor ) {
    $valor = strtoupper( preg_replace( '/[^a-zA-Z]/', '', (string) $valor ) );
    return 2 === strlen( $valor ) ? $valor : '';
}

function hanaqbot_seo_sanitize_twitter( $valor ) {
    $valor = ltrim( trim( (string) $valor ), '@' );
    return preg_match( '/^[A-Za-z0-9_]{1,15}$/', $valor ) ? $valor : '';
}

function hanaqbot_seo_sanitize_perfiles( $valor ) {
    $urls = array();
    foreach ( preg_split( '/\r\n|\r|\n/', (string) $valor ) as $linea ) {
        $url = esc_url_raw( trim( $linea ) );
        if ( '' !== $url ) {
            $urls[] = $url;
        }
    }
    return implode( "\n", array_unique( $urls ) );
}

function hanaqbot_seo_sanitize_marca( $valor ) {
    $valor = (string) $valor;
    return preg_match( '/^(campo|atributo|tax):[a-z0-9_\-]+$/', $valor ) ? $valor : '';
}

function hanaqbot_seo_sanitize_clave_campo( $valor ) {
    return hanaqbot_normalizar_clave( $valor );
}

/**
 * Entero ≥ 0 o vacío ("no declarar").
 */
function hanaqbot_seo_sanitize_entero_opcional( $valor ) {
    $valor = trim( (string) $valor );
    return '' === $valor ? '' : (string) absint( $valor );
}

/**
 * Decimal ≥ 0 o vacío ("no declarar").
 */
function hanaqbot_seo_sanitize_decimal_opcional( $valor ) {
    $valor = str_replace( ',', '.', trim( (string) $valor ) );
    if ( '' === $valor || ! is_numeric( $valor ) || (float) $valor < 0 ) {
        return '';
    }
    return (string) round( (float) $valor, 2 );
}

// ========================================================================
// ASSETS
// ========================================================================

add_action( 'admin_enqueue_scripts', 'hanaqbot_seo_admin_assets' );
function hanaqbot_seo_admin_assets( $hook ) {
    if ( ! hanaqbot_seo_activo() && 'toplevel_page_hanaqbot-settings' !== $hook ) {
        return;
    }
    $screen   = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    $tipo     = $screen ? $screen->post_type : '';
    $editor   = in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && hanaqbot_seo_es_tipo_slug( $tipo );
    $listado  = 'edit.php' === $hook && hanaqbot_seo_es_tipo_slug( $tipo );
    $ajustes  = 'toplevel_page_hanaqbot-settings' === $hook;

    if ( ! $editor && ! $listado && ! $ajustes ) {
        return;
    }

    wp_enqueue_style( 'hanaqbot-seo-admin', HANAQBOT_URL . 'assets/css/seo-admin.css', array(), HANAQBOT_VERSION );
    if ( $listado ) {
        return;
    }

    wp_enqueue_script( 'hanaqbot-seo-admin', HANAQBOT_URL . 'assets/js/seo-admin.js', array(), HANAQBOT_VERSION, true );

    $datos = array(
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'hanaqbot_seo' ),
        'i18n'    => array(
            'generando'        => __( 'Generando con IA…', 'hanaq-bot' ),
            'generado'         => __( 'Listo. Revisa el texto y guarda para aplicarlo.', 'hanaq-bot' ),
            'reescribiendo'    => __( 'Redactando una propuesta (puede tardar hasta un minuto)…', 'hanaq-bot' ),
            'reescrito'        => __( 'Propuesta lista. Revísala antes de aplicarla.', 'hanaq-bot' ),
            'analizando'       => __( 'Analizando…', 'hanaq-bot' ),
            'error'            => __( 'Error:', 'hanaq-bot' ),
            'errorRed'         => __( 'No se pudo conectar con el servidor.', 'hanaq-bot' ),
            'confirmarReemp'   => __( 'Se reemplazarán el título y la descripción SEO actuales. ¿Continuar?', 'hanaq-bot' ),
            'confirmarAplicar' => __( 'Se reemplazará la descripción actual en el editor por la propuesta. Podrás deshacerlo antes de guardar. ¿Continuar?', 'hanaq-bot' ),
            'confirmarBloques' => __( 'El contenido se convertirá en bloques simples (párrafos, subtítulos y listas) y se perderá el diseño actual de la página. Puedes deshacerlo con Ctrl+Z antes de guardar. ¿Continuar?', 'hanaq-bot' ),
            'aplicado'         => __( 'Propuesta aplicada al editor. Guarda para conservarla.', 'hanaq-bot' ),
            'copiado'          => __( 'HTML copiado al portapapeles.', 'hanaq-bot' ),
            'noEditor'         => __( 'No se encontró el editor: usa «Copiar HTML» y pégalo manualmente.', 'hanaq-bot' ),
            'caracteres'       => __( 'caracteres', 'hanaq-bot' ),
            'buscando'         => __( 'Buscando contenido pendiente…', 'hanaq-bot' ),
            'nadaPendiente'    => __( 'Todo el contenido publicado ya tiene título y meta descripción.', 'hanaq-bot' ),
            'procesando'       => __( 'Procesando', 'hanaq-bot' ),
            'detenido'         => __( 'Proceso detenido.', 'hanaq-bot' ),
            'terminado'        => __( 'Proceso terminado.', 'hanaq-bot' ),
            'cuota'            => __( 'Se detuvo porque la API de Gemini rechazó más solicitudes (cuota o límite). Intenta más tarde.', 'hanaq-bot' ),
            'elegirImagen'     => __( 'Elegir imagen', 'hanaq-bot' ),
            'usarImagen'       => __( 'Usar esta imagen', 'hanaq-bot' ),
        ),
    );

    if ( $editor ) {
        global $post;
        $datos['postId']     = $post ? (int) $post->ID : 0;
        $datos['esProducto'] = 'product' === $tipo;
        $datos['sufijo']     = hanaqbot_seo_sufijo_marca();
        $datos['empresa']    = hanaqbot_nombre_empresa();
        $datos['separador']  = hanaqbot_seo_separador();
        $datos['sitio']      = get_bloginfo( 'name' );
        $datos['url']        = $post ? get_permalink( $post ) : home_url( '/' );
        $datos['descAuto']   = $post ? hanaqbot_seo_descripcion_auto( $post->ID ) : '';
    }

    wp_localize_script( 'hanaqbot-seo-admin', 'hanaqbotSeo', $datos );
}

function hanaqbot_seo_es_tipo_slug( $tipo ) {
    return '' !== $tipo && in_array( $tipo, hanaqbot_seo_tipos(), true );
}

// ========================================================================
// CAJA SEO EN EL EDITOR
// ========================================================================

add_action( 'add_meta_boxes', 'hanaqbot_seo_registrar_meta_box', 10, 2 );
function hanaqbot_seo_registrar_meta_box( $post_type, $post = null ) {
    if ( ! hanaqbot_seo_activo() || ! hanaqbot_seo_es_tipo_slug( $post_type ) ) {
        return;
    }
    add_meta_box(
        'hanaqbot_seo',
        __( 'SEO — Hanaq Bot', 'hanaq-bot' ),
        'hanaqbot_seo_render_meta_box',
        $post_type,
        'normal',
        'high'
    );
}

/**
 * Lista de revisiones del análisis (también se reconstruye desde el JS).
 */
function hanaqbot_seo_render_analisis( $analisis ) {
    $etiquetas = array(
        'bueno'     => __( 'Bueno', 'hanaq-bot' ),
        'mejorable' => __( 'Mejorable', 'hanaq-bot' ),
        'debil'     => __( 'Débil', 'hanaq-bot' ),
    );
    ?>
    <div class="hanaqbot-seo-puntaje hanaqbot-seo-<?php echo esc_attr( $analisis['nivel'] ); ?>">
        <span class="hanaqbot-seo-puntaje-num"><?php echo (int) $analisis['puntaje']; ?></span>
        <span class="hanaqbot-seo-puntaje-txt"><?php echo esc_html( $etiquetas[ $analisis['nivel'] ] ); ?></span>
    </div>
    <ul class="hanaqbot-seo-checks">
        <?php foreach ( $analisis['checks'] as $c ) : ?>
            <li class="hanaqbot-seo-check hanaqbot-seo-check-<?php echo esc_attr( $c['estado'] ); ?>"><?php echo esc_html( $c['texto'] ); ?></li>
        <?php endforeach; ?>
    </ul>
    <?php
}

function hanaqbot_seo_render_meta_box( $post ) {
    wp_nonce_field( 'hanaqbot_seo_guardar', 'hanaqbot_seo_nonce' );

    $d        = hanaqbot_seo_datos_post( $post->ID );
    $analisis = hanaqbot_seo_analizar( $d );
    $externo  = hanaqbot_seo_plugin_externo();
    $salida   = hanaqbot_seo_salida_activa();
    $ia       = hanaqbot_seo_ia_disponible();
    $error    = (string) hanaqbot_seo_meta( $post->ID, 'error' );
    $sufijo   = hanaqbot_seo_sufijo_marca();
    $url_ia   = admin_url( 'admin.php?page=hanaqbot-settings&tab=ia' );
    $titulo_wp = '' !== $d['titulo'] ? $d['titulo'] . ' ' . hanaqbot_seo_separador() . ' ' . get_bloginfo( 'name' ) : '';
    ?>
    <div class="hanaqbot-seo" id="hanaqbot-seo-box">

        <?php if ( $externo ) : ?>
            <div class="hanaqbot-seo-aviso">
                <?php
                $sync = ! empty( hanaqbot_seo_campos_externos( $externo['slug'] ) ) && (int) hanaqbot_seo_opt( 'hanaqbot_seo_sync' );
                if ( $salida ) {
                    /* translators: %s nombre del plugin */
                    printf( esc_html__( 'Está activo %s, pero Hanaq Bot está configurado para imprimir sus etiquetas igualmente. Revisa que no se dupliquen.', 'hanaq-bot' ), esc_html( $externo['nombre'] ) );
                } elseif ( $sync ) {
                    /* translators: %s nombre del plugin */
                    printf( esc_html__( 'Está activo %s: él imprime las etiquetas. Lo que escribas o generes aquí se copia a sus campos cuando estén vacíos.', 'hanaq-bot' ), esc_html( $externo['nombre'] ) );
                } else {
                    /* translators: %s nombre del plugin */
                    printf( esc_html__( 'Está activo %s: él imprime las etiquetas. Usa este análisis y la IA, y copia el resultado en los campos de ese plugin.', 'hanaq-bot' ), esc_html( $externo['nombre'] ) );
                }
                ?>
            </div>
        <?php endif; ?>

        <?php if ( '' !== $error ) : ?>
            <div class="hanaqbot-seo-aviso hanaqbot-seo-aviso-error">
                <?php echo esc_html__( 'La generación automática con IA falló:', 'hanaq-bot' ) . ' ' . esc_html( $error ); ?>
            </div>
        <?php endif; ?>

        <div class="hanaqbot-seo-columnas">
            <div class="hanaqbot-seo-col-campos">

                <div class="hanaqbot-seo-serp" aria-label="<?php esc_attr_e( 'Vista previa en Google', 'hanaq-bot' ); ?>">
                    <div class="hanaqbot-seo-serp-etiqueta"><?php esc_html_e( 'Vista previa en Google', 'hanaq-bot' ); ?></div>
                    <div class="hanaqbot-seo-serp-url" id="hanaqbot-seo-serp-url"><?php echo esc_html( preg_replace( '#^https?://#', '', (string) $d['url'] ) ); ?></div>
                    <div class="hanaqbot-seo-serp-titulo" id="hanaqbot-seo-serp-titulo"><?php echo esc_html( hanaqbot_seo_titulo_efectivo( $d ) ); ?></div>
                    <div class="hanaqbot-seo-serp-desc" id="hanaqbot-seo-serp-desc"><?php echo esc_html( '' !== $d['seo_desc'] ? $d['seo_desc'] : hanaqbot_seo_descripcion_auto( $post->ID ) ); ?></div>
                </div>

                <p class="hanaqbot-seo-campo">
                    <label for="hanaqbot_seo_keyword"><strong><?php esc_html_e( 'Palabra clave principal', 'hanaq-bot' ); ?></strong></label>
                    <input type="text" id="hanaqbot_seo_keyword" name="hanaqbot_seo_keyword" class="widefat" maxlength="80" value="<?php echo esc_attr( $d['keyword'] ); ?>" placeholder="<?php esc_attr_e( 'Ej. zapatos de cuero para hombre', 'hanaq-bot' ); ?>">
                    <span class="description"><?php esc_html_e( 'La búsqueda con la que quieres que te encuentren en Google. Si la dejas vacía, la IA propone una.', 'hanaq-bot' ); ?></span>
                </p>

                <p class="hanaqbot-seo-campo">
                    <label for="hanaqbot_seo_titulo"><strong><?php esc_html_e( 'Título SEO', 'hanaq-bot' ); ?></strong></label>
                    <input type="text" id="hanaqbot_seo_titulo" name="hanaqbot_seo_titulo" class="widefat" maxlength="120" value="<?php echo esc_attr( $d['seo_titulo'] ); ?>" placeholder="<?php echo esc_attr( $d['titulo'] ); ?>">
                    <span class="hanaqbot-seo-contador" data-campo="hanaqbot_seo_titulo" data-min="30" data-max="60" data-sufijo="<?php echo esc_attr( $sufijo ); ?>"></span>
                    <?php if ( '' !== $sufijo ) : ?>
                        <span class="description">
                            <?php
                            /* translators: %s sufijo, ej. " – Mi Negocio" */
                            printf( esc_html__( 'Se añade «%s» al final automáticamente.', 'hanaq-bot' ), esc_html( trim( $sufijo ) ) );
                            ?>
                        </span>
                    <?php endif; ?>
                    <?php if ( '' !== $titulo_wp ) : ?>
                        <span class="description">
                            <?php
                            /* translators: %s título por defecto */
                            printf( esc_html__( 'Vacío = «%s».', 'hanaq-bot' ), esc_html( $titulo_wp ) );
                            ?>
                        </span>
                    <?php endif; ?>
                </p>

                <p class="hanaqbot-seo-campo">
                    <label for="hanaqbot_seo_descripcion"><strong><?php esc_html_e( 'Meta descripción', 'hanaq-bot' ); ?></strong></label>
                    <textarea id="hanaqbot_seo_descripcion" name="hanaqbot_seo_descripcion" class="widefat" rows="3" maxlength="320" placeholder="<?php esc_attr_e( 'Vacío = se usa un extracto automático del contenido.', 'hanaq-bot' ); ?>"><?php echo esc_textarea( $d['seo_desc'] ); ?></textarea>
                    <span class="hanaqbot-seo-contador" data-campo="hanaqbot_seo_descripcion" data-min="120" data-max="160"></span>
                </p>

                <?php if ( $salida ) : ?>
                    <p class="hanaqbot-seo-campo">
                        <input type="hidden" name="hanaqbot_seo_noindex_presente" value="1">
                        <label>
                            <input type="checkbox" id="hanaqbot_seo_noindex" name="hanaqbot_seo_noindex" value="1" <?php checked( $d['noindex'] ); ?>>
                            <?php esc_html_e( 'Ocultar de Google (noindex). También se quita del sitemap.', 'hanaq-bot' ); ?>
                        </label>
                    </p>
                <?php endif; ?>

                <div class="hanaqbot-seo-acciones">
                    <button type="button" class="button button-primary" id="hanaqbot-seo-generar" <?php disabled( ! $ia ); ?>>
                        <?php esc_html_e( 'Generar título y descripción con IA', 'hanaq-bot' ); ?>
                    </button>
                    <button type="button" class="button" id="hanaqbot-seo-reescribir" <?php disabled( ! $ia ); ?>>
                        <?php echo 'product' === $post->post_type ? esc_html__( 'Proponer descripción del producto optimizada', 'hanaq-bot' ) : esc_html__( 'Proponer contenido optimizado', 'hanaq-bot' ); ?>
                    </button>
                    <span class="spinner" id="hanaqbot-seo-spinner"></span>
                </div>
                <?php if ( ! $ia ) : ?>
                    <p class="description">
                        <?php esc_html_e( 'Para usar la IA, configura la API Key de Gemini en', 'hanaq-bot' ); ?>
                        <a href="<?php echo esc_url( $url_ia ); ?>"><?php esc_html_e( 'Hanaq Bot › IA', 'hanaq-bot' ); ?></a>.
                    </p>
                <?php endif; ?>
                <p class="hanaqbot-seo-estado" id="hanaqbot-seo-estado" role="status" aria-live="polite"></p>

                <div class="hanaqbot-seo-propuesta" id="hanaqbot-seo-propuesta" hidden>
                    <h4><?php esc_html_e( 'Propuesta de la IA', 'hanaq-bot' ); ?></h4>
                    <p class="hanaqbot-seo-propuesta-notas" id="hanaqbot-seo-propuesta-notas"></p>
                    <div class="hanaqbot-seo-propuesta-bloque">
                        <div class="hanaqbot-seo-propuesta-etiqueta"><?php echo 'product' === $post->post_type ? esc_html__( 'Descripción del producto', 'hanaq-bot' ) : esc_html__( 'Contenido', 'hanaq-bot' ); ?></div>
                        <div class="hanaqbot-seo-propuesta-html" id="hanaqbot-seo-propuesta-desc"></div>
                    </div>
                    <?php if ( 'product' === $post->post_type ) : ?>
                        <div class="hanaqbot-seo-propuesta-bloque" id="hanaqbot-seo-propuesta-corta-wrap">
                            <div class="hanaqbot-seo-propuesta-etiqueta"><?php esc_html_e( 'Descripción corta', 'hanaq-bot' ); ?></div>
                            <div class="hanaqbot-seo-propuesta-html" id="hanaqbot-seo-propuesta-corta"></div>
                        </div>
                    <?php endif; ?>
                    <p class="description"><?php esc_html_e( 'La IA solo debe reorganizar y mejorar lo que ya dice tu contenido. Verifica que los datos (medidas, precios, condiciones) sean correctos antes de aplicar.', 'hanaq-bot' ); ?></p>
                    <div class="hanaqbot-seo-acciones">
                        <button type="button" class="button button-primary" id="hanaqbot-seo-aplicar"><?php esc_html_e( 'Aplicar al editor', 'hanaq-bot' ); ?></button>
                        <button type="button" class="button" id="hanaqbot-seo-copiar"><?php esc_html_e( 'Copiar HTML', 'hanaq-bot' ); ?></button>
                        <button type="button" class="button-link" id="hanaqbot-seo-descartar"><?php esc_html_e( 'Descartar', 'hanaq-bot' ); ?></button>
                    </div>
                </div>
            </div>

            <div class="hanaqbot-seo-col-analisis">
                <div class="hanaqbot-seo-analisis-cab">
                    <strong><?php esc_html_e( 'Análisis SEO', 'hanaq-bot' ); ?></strong>
                    <button type="button" class="button button-small" id="hanaqbot-seo-reanalizar"><?php esc_html_e( 'Reanalizar', 'hanaq-bot' ); ?></button>
                </div>
                <div id="hanaqbot-seo-analisis"><?php hanaqbot_seo_render_analisis( $analisis ); ?></div>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Guarda los campos de la caja SEO.
 */
add_action( 'save_post', 'hanaqbot_seo_guardar_meta_box', 10, 2 );
function hanaqbot_seo_guardar_meta_box( $post_id, $post ) {
    if ( ! isset( $_POST['hanaqbot_seo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hanaqbot_seo_nonce'] ) ), 'hanaqbot_seo_guardar' ) ) {
        return;
    }
    if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
        return;
    }
    if ( ! current_user_can( 'edit_post', $post_id ) || ! hanaqbot_seo_es_tipo( $post ) ) {
        return;
    }

    $valores = array();
    foreach ( array( 'keyword', 'titulo', 'descripcion' ) as $campo ) {
        if ( isset( $_POST[ 'hanaqbot_seo_' . $campo ] ) ) {
            $valores[ $campo ] = sanitize_text_field( wp_unslash( $_POST[ 'hanaqbot_seo_' . $campo ] ) );
        }
    }
    // La sincronización se hace en wp_after_insert_post (más abajo), después de
    // que el plugin SEO externo guarde sus propios campos y no los pise.
    hanaqbot_seo_guardar_valores( $post_id, $valores, 'manual', false );

    if ( isset( $_POST['hanaqbot_seo_noindex_presente'] ) ) {
        if ( ! empty( $_POST['hanaqbot_seo_noindex'] ) ) {
            update_post_meta( $post_id, HANAQBOT_SEO_PREFIX . 'noindex', '1' );
        } else {
            delete_post_meta( $post_id, HANAQBOT_SEO_PREFIX . 'noindex' );
        }
    }
}

/**
 * Al final de cada guardado: sincroniza con el plugin SEO externo y recalcula el puntaje.
 *
 * Va en wp_after_insert_post y tarde: desde WP 6.4 la revisión se crea en ese
 * hook (prioridad 9) y, al guardarla, plugins como Yoast vuelven a escribir sus
 * campos en la entrada principal con lo que venía en el formulario (a veces vacío).
 */
add_action( 'wp_after_insert_post', 'hanaqbot_seo_despues_de_guardar', 999, 2 );
function hanaqbot_seo_despues_de_guardar( $post_id, $post ) {
    if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'auto-draft' === $post->post_status ) {
        return;
    }
    if ( ! hanaqbot_seo_activo() || ! hanaqbot_seo_es_tipo( $post ) ) {
        return;
    }
    hanaqbot_seo_sincronizar( $post_id );
    hanaqbot_seo_actualizar_puntaje( $post_id );
}

// ========================================================================
// COLUMNA "SEO" EN LOS LISTADOS
// ========================================================================

add_action( 'admin_init', 'hanaqbot_seo_registrar_columnas' );
function hanaqbot_seo_registrar_columnas() {
    if ( ! hanaqbot_seo_activo() ) {
        return;
    }
    foreach ( hanaqbot_seo_tipos() as $tipo ) {
        add_filter( "manage_{$tipo}_posts_columns", 'hanaqbot_seo_columna', 20 );
        add_action( "manage_{$tipo}_posts_custom_column", 'hanaqbot_seo_columna_valor', 10, 2 );
    }
}

function hanaqbot_seo_columna( $columnas ) {
    $columnas['hanaqbot_seo'] = __( 'SEO', 'hanaq-bot' );
    return $columnas;
}

function hanaqbot_seo_columna_valor( $columna, $post_id ) {
    if ( 'hanaqbot_seo' !== $columna ) {
        return;
    }
    $puntaje = hanaqbot_seo_meta( $post_id, 'puntaje' );
    if ( '' === $puntaje || null === $puntaje ) {
        $puntaje = hanaqbot_seo_actualizar_puntaje( $post_id );
    }
    $puntaje = (int) $puntaje;
    $nivel   = hanaqbot_seo_nivel( $puntaje );

    /* translators: %d puntaje */
    $titulo = sprintf( __( 'Puntaje SEO: %d/100', 'hanaq-bot' ), $puntaje );
    echo '<span class="hanaqbot-seo-col hanaqbot-seo-' . esc_attr( $nivel ) . '" title="' . esc_attr( $titulo ) . '">' . (int) $puntaje . '</span>';
    if ( hanaqbot_seo_falta_meta( $post_id ) ) {
        echo '<br><span class="hanaqbot-seo-col-falta">' . esc_html__( 'sin meta', 'hanaq-bot' ) . '</span>';
    }
}

// ========================================================================
// PESTAÑA "SEO" DEL PANEL
// ========================================================================

function hanaqbot_render_tab_seo() {
    $o          = 'hanaqbot_seo_opt';
    $externo    = hanaqbot_seo_plugin_externo();
    $tipos_on   = hanaqbot_seo_tipos();
    $sep_actual = hanaqbot_seo_separador();
    $campos     = hanaqbot_obtener_campos();
    $hay_wc     = function_exists( 'WC' );
    ?>
    <h2><?php esc_html_e( 'SEO automático', 'hanaq-bot' ); ?></h2>
    <p class="description" style="max-width:780px;">
        <?php esc_html_e( 'Hanaq Bot genera las etiquetas que Google y las redes sociales leen (título, meta descripción, Open Graph y datos estructurados) a partir de la descripción de cada producto y página. En cada uno encontrarás una caja «SEO — Hanaq Bot» con análisis y generación con IA.', 'hanaq-bot' ); ?>
    </p>

    <?php if ( $externo ) : ?>
        <div class="notice notice-warning inline" style="margin:12px 0;">
            <p>
                <?php
                /* translators: %s nombre del plugin */
                printf( esc_html__( 'Se detectó %s.', 'hanaq-bot' ), '<strong>' . esc_html( $externo['nombre'] ) . '</strong>' );
                echo ' ';
                if ( 'forzar' === hanaqbot_seo_opt( 'hanaqbot_seo_salida' ) ) {
                    esc_html_e( 'Elegiste imprimir las etiquetas de todas formas: revisa el código fuente de tus páginas para que no haya meta descripciones duplicadas.', 'hanaq-bot' );
                } else {
                    esc_html_e( 'Para no duplicar etiquetas, Hanaq Bot no imprime título, meta, Open Graph ni JSON-LD propios. Sigue disponible el análisis, la IA y el enriquecimiento del producto de WooCommerce.', 'hanaq-bot' );
                    if ( ! empty( hanaqbot_seo_campos_externos( $externo['slug'] ) ) ) {
                        echo ' ';
                        esc_html_e( 'Lo que generes se copia a los campos de ese plugin cuando estén vacíos.', 'hanaq-bot' );
                    }
                }
                if ( 'betheme' === $externo['slug'] ) {
                    echo ' ';
                    esc_html_e( 'Si prefieres que Hanaq Bot se encargue, desactiva «Use built-in SEO fields» en las opciones de BeTheme (SEO).', 'hanaq-bot' );
                }
                ?>
            </p>
        </div>
    <?php endif; ?>

    <table class="form-table">
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Módulo SEO', 'hanaq-bot' ); ?></th>
            <td>
                <?php // El interruptor vive en General › Módulos: un mismo campo dos veces en el formulario único se pisaría. ?>
                <?php if ( hanaqbot_seo_activo() ) : ?>
                    <span style="color:#00a32a;font-weight:600;">●</span> <?php esc_html_e( 'Activo', 'hanaq-bot' ); ?>
                <?php else : ?>
                    <span style="color:#8c8f94;">●</span> <?php esc_html_e( 'Desactivado: los ajustes de abajo no se aplican hasta que lo actives.', 'hanaq-bot' ); ?>
                <?php endif; ?>
                — <a href="<?php echo esc_url( admin_url( 'admin.php?page=hanaqbot-settings&tab=general' ) ); ?>"><?php esc_html_e( 'cambiar en General › Módulos', 'hanaq-bot' ); ?></a>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Aplicar en', 'hanaq-bot' ); ?></th>
            <td>
                <?php foreach ( hanaqbot_seo_tipos_disponibles() as $slug => $label ) : ?>
                    <label style="display:inline-block;margin:0 18px 6px 0;">
                        <input type="checkbox" name="hanaqbot_seo_tipos[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $tipos_on, true ) ); ?>>
                        <?php echo esc_html( $label ); ?>
                    </label>
                <?php endforeach; ?>
                <p class="description"><?php esc_html_e( 'Las categorías y etiquetas de productos (y de entradas, si están marcadas) también reciben meta descripción a partir de su descripción.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Si hay otro plugin SEO', 'hanaq-bot' ); ?></th>
            <td>
                <select name="hanaqbot_seo_salida">
                    <option value="auto" <?php selected( $o( 'hanaqbot_seo_salida' ), 'auto' ); ?>><?php esc_html_e( 'Hacerse a un lado automáticamente (recomendado)', 'hanaq-bot' ); ?></option>
                    <option value="forzar" <?php selected( $o( 'hanaqbot_seo_salida' ), 'forzar' ); ?>><?php esc_html_e( 'Imprimir las etiquetas de Hanaq Bot de todas formas', 'hanaq-bot' ); ?></option>
                </select>
                <p class="description">
                    <?php
                    if ( $externo ) {
                        /* translators: %s nombre del plugin */
                        printf( esc_html__( 'Detectado ahora: %s.', 'hanaq-bot' ), esc_html( $externo['nombre'] ) );
                    } else {
                        esc_html_e( 'Ahora no hay otro plugin SEO activo: Hanaq Bot imprime todas las etiquetas.', 'hanaq-bot' );
                    }
                    ?>
                </p>
                <input type="hidden" name="hanaqbot_seo_sync" value="0">
                <label style="display:block;margin-top:8px;">
                    <input type="checkbox" name="hanaqbot_seo_sync" value="1" <?php checked( (int) $o( 'hanaqbot_seo_sync' ), 1 ); ?>>
                    <?php esc_html_e( 'Copiar título, descripción y palabra clave a Yoast, Rank Math, SEOPress o The SEO Framework cuando sus campos estén vacíos', 'hanaq-bot' ); ?>
                </label>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Títulos', 'hanaq-bot' ); ?></th>
            <td>
                <input type="hidden" name="hanaqbot_seo_titulo_marca" value="0">
                <label>
                    <input type="checkbox" name="hanaqbot_seo_titulo_marca" value="1" <?php checked( (int) $o( 'hanaqbot_seo_titulo_marca' ), 1 ); ?>>
                    <?php
                    /* translators: %s nombre del negocio */
                    printf( esc_html__( 'Añadir el nombre del negocio al final del título SEO («… %s»)', 'hanaq-bot' ), esc_html( $sep_actual . ' ' . hanaqbot_nombre_empresa() ) );
                    ?>
                </label>
                <p style="margin-top:8px;">
                    <?php esc_html_e( 'Separador:', 'hanaq-bot' ); ?>
                    <select name="hanaqbot_seo_separador">
                        <?php foreach ( hanaqbot_seo_separadores() as $sep ) : ?>
                            <option value="<?php echo esc_attr( $sep ); ?>" <?php selected( $sep_actual, $sep ); ?>><?php echo esc_html( $sep ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Generación con IA', 'hanaq-bot' ); ?></th>
            <td>
                <input type="hidden" name="hanaqbot_seo_ia_auto" value="0">
                <label>
                    <input type="checkbox" name="hanaqbot_seo_ia_auto" value="1" <?php checked( (int) $o( 'hanaqbot_seo_ia_auto' ), 1 ); ?>>
                    <?php esc_html_e( 'Al publicar o actualizar, generar con IA el título y la meta descripción que falten', 'hanaq-bot' ); ?>
                </label>
                <p class="description"><?php esc_html_e( 'Usa la API Key de la pestaña IA. Nunca sobrescribe lo que escribiste a mano. Cada generación es una llamada a la API de Gemini.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Redes sociales', 'hanaq-bot' ); ?></th>
            <td>
                <input type="hidden" name="hanaqbot_seo_og" value="0">
                <label>
                    <input type="checkbox" name="hanaqbot_seo_og" value="1" <?php checked( (int) $o( 'hanaqbot_seo_og' ), 1 ); ?>>
                    <?php esc_html_e( 'Etiquetas Open Graph y Twitter/X (vista previa al compartir en WhatsApp, Facebook, X, LinkedIn)', 'hanaq-bot' ); ?>
                </label>
                <p style="margin-top:10px;">
                    <label for="hanaqbot_seo_imagen_defecto"><?php esc_html_e( 'Imagen por defecto al compartir (si la página no tiene imagen destacada):', 'hanaq-bot' ); ?></label><br>
                    <input type="text" name="hanaqbot_seo_imagen_defecto" id="hanaqbot_seo_imagen_defecto" value="<?php echo esc_attr( $o( 'hanaqbot_seo_imagen_defecto' ) ); ?>" class="regular-text" placeholder="https://">
                    <button type="button" class="button" data-hanaqbot-media="hanaqbot_seo_imagen_defecto"><?php esc_html_e( 'Biblioteca', 'hanaq-bot' ); ?></button>
                    <span class="description"><?php esc_html_e( 'Recomendado: 1200 × 630 px.', 'hanaq-bot' ); ?></span>
                </p>
                <p>
                    <label for="hanaqbot_seo_twitter"><?php esc_html_e( 'Usuario de X/Twitter (opcional):', 'hanaq-bot' ); ?></label><br>
                    <input type="text" name="hanaqbot_seo_twitter" id="hanaqbot_seo_twitter" value="<?php echo esc_attr( $o( 'hanaqbot_seo_twitter' ) ); ?>" class="regular-text" placeholder="@minegocio">
                </p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Imágenes', 'hanaq-bot' ); ?></th>
            <td>
                <input type="hidden" name="hanaqbot_seo_alt_auto" value="0">
                <label>
                    <input type="checkbox" name="hanaqbot_seo_alt_auto" value="1" <?php checked( (int) $o( 'hanaqbot_seo_alt_auto' ), 1 ); ?>>
                    <?php esc_html_e( 'Poner texto alternativo automático a las imágenes que no lo tengan (nombre del producto o de la página)', 'hanaq-bot' ); ?>
                </label>
            </td>
        </tr>
    </table>

    <h3><?php esc_html_e( 'Datos estructurados (Google)', 'hanaq-bot' ); ?></h3>
    <table class="form-table">
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'JSON-LD', 'hanaq-bot' ); ?></th>
            <td>
                <input type="hidden" name="hanaqbot_seo_schema" value="0">
                <label>
                    <input type="checkbox" name="hanaqbot_seo_schema" value="1" <?php checked( (int) $o( 'hanaqbot_seo_schema' ), 1 ); ?>>
                    <?php esc_html_e( 'Publicar datos estructurados: negocio, sitio web, página, migas de pan y artículo; y completar el producto que genera WooCommerce', 'hanaq-bot' ); ?>
                </label>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Tipo de negocio', 'hanaq-bot' ); ?></th>
            <td>
                <select name="hanaqbot_seo_org_tipo">
                    <?php
                    $org_tipos = array(
                        'Organization'  => __( 'Organización / empresa', 'hanaq-bot' ),
                        'OnlineStore'   => __( 'Tienda en línea', 'hanaq-bot' ),
                        'LocalBusiness' => __( 'Negocio local (con dirección física)', 'hanaq-bot' ),
                        'Store'         => __( 'Tienda física', 'hanaq-bot' ),
                    );
                    foreach ( $org_tipos as $val => $label ) :
                        ?>
                        <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $o( 'hanaqbot_seo_org_tipo' ), $val ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="description">
                    <?php
                    /* translators: %s nombre del negocio */
                    printf( esc_html__( 'Nombre que se publica: %s (pestaña General).', 'hanaq-bot' ), '<strong>' . esc_html( hanaqbot_nombre_empresa() ) . '</strong>' );
                    ?>
                </p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><label for="hanaqbot_seo_logo"><?php esc_html_e( 'Logo', 'hanaq-bot' ); ?></label></th>
            <td>
                <input type="text" name="hanaqbot_seo_logo" id="hanaqbot_seo_logo" value="<?php echo esc_attr( $o( 'hanaqbot_seo_logo' ) ); ?>" class="regular-text" placeholder="https://">
                <button type="button" class="button" data-hanaqbot-media="hanaqbot_seo_logo"><?php esc_html_e( 'Biblioteca', 'hanaq-bot' ); ?></button>
                <p class="description"><?php esc_html_e( 'Vacío = logo del tema o icono del sitio. Cuadrado o rectangular, mínimo 112 × 112 px.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><label for="hanaqbot_seo_perfiles"><?php esc_html_e( 'Perfiles en redes', 'hanaq-bot' ); ?></label></th>
            <td>
                <textarea name="hanaqbot_seo_perfiles" id="hanaqbot_seo_perfiles" rows="3" class="large-text" placeholder="https://www.facebook.com/minegocio&#10;https://www.instagram.com/minegocio"><?php echo esc_textarea( $o( 'hanaqbot_seo_perfiles' ) ); ?></textarea>
                <p class="description"><?php esc_html_e( 'Una URL por línea. Ayuda a Google a relacionar tus redes con tu negocio.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Contacto y dirección', 'hanaq-bot' ); ?></th>
            <td class="hanaqbot-seo-rejilla">
                <label><?php esc_html_e( 'Teléfono', 'hanaq-bot' ); ?><br><input type="text" name="hanaqbot_seo_telefono" value="<?php echo esc_attr( $o( 'hanaqbot_seo_telefono' ) ); ?>" placeholder="+593 99 999 9999"></label>
                <label><?php esc_html_e( 'Dirección', 'hanaq-bot' ); ?><br><input type="text" name="hanaqbot_seo_direccion" value="<?php echo esc_attr( $o( 'hanaqbot_seo_direccion' ) ); ?>"></label>
                <label><?php esc_html_e( 'Ciudad', 'hanaq-bot' ); ?><br><input type="text" name="hanaqbot_seo_ciudad" value="<?php echo esc_attr( $o( 'hanaqbot_seo_ciudad' ) ); ?>"></label>
                <label><?php esc_html_e( 'Provincia / región', 'hanaq-bot' ); ?><br><input type="text" name="hanaqbot_seo_region" value="<?php echo esc_attr( $o( 'hanaqbot_seo_region' ) ); ?>"></label>
                <label><?php esc_html_e( 'Código postal', 'hanaq-bot' ); ?><br><input type="text" name="hanaqbot_seo_cp" value="<?php echo esc_attr( $o( 'hanaqbot_seo_cp' ) ); ?>"></label>
                <label><?php esc_html_e( 'País (código de 2 letras)', 'hanaq-bot' ); ?><br><input type="text" name="hanaqbot_seo_pais" value="<?php echo esc_attr( $o( 'hanaqbot_seo_pais' ) ); ?>" maxlength="2" placeholder="EC" style="width:70px;text-transform:uppercase;"></label>
                <p class="description" style="flex-basis:100%;"><?php esc_html_e( 'Opcional. Déjalo vacío si no quieres publicar una dirección. El país también se usa para envíos y devoluciones.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>

        <?php if ( $hay_wc ) : ?>
            <tr valign="top">
                <th scope="row"><?php esc_html_e( 'Marca de los productos', 'hanaq-bot' ); ?></th>
                <td>
                    <select name="hanaqbot_seo_marca">
                        <?php foreach ( hanaqbot_seo_fuentes_marca() as $val => $label ) : ?>
                            <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $o( 'hanaqbot_seo_marca' ), $val ); ?>><?php echo esc_html( $label ); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p style="margin-top:8px;">
                        <label><?php esc_html_e( 'Marca por defecto (si el producto no tiene una):', 'hanaq-bot' ); ?><br>
                        <input type="text" name="hanaqbot_seo_marca_defecto" value="<?php echo esc_attr( $o( 'hanaqbot_seo_marca_defecto' ) ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Ej. el nombre de tu negocio si fabricas lo que vendes', 'hanaq-bot' ); ?>"></label>
                    </p>
                </td>
            </tr>
            <tr valign="top">
                <th scope="row"><?php esc_html_e( 'Código de barras (GTIN/EAN)', 'hanaq-bot' ); ?></th>
                <td>
                    <select name="hanaqbot_seo_campo_gtin">
                        <option value=""><?php esc_html_e( '— Solo el campo GTIN nativo de WooCommerce —', 'hanaq-bot' ); ?></option>
                        <?php foreach ( $campos as $clave => $campo ) : ?>
                            <option value="<?php echo esc_attr( $clave ); ?>" <?php selected( $o( 'hanaqbot_seo_campo_gtin' ), $clave ); ?>>
                                <?php
                                /* translators: %s etiqueta del campo */
                                printf( esc_html__( 'Campo Hanaq Bot: %s', 'hanaq-bot' ), esc_html( $campo['etiqueta'] ) );
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
            <tr valign="top">
                <th scope="row"><?php esc_html_e( 'Condición', 'hanaq-bot' ); ?></th>
                <td>
                    <select name="hanaqbot_seo_condicion">
                        <option value="" <?php selected( $o( 'hanaqbot_seo_condicion' ), '' ); ?>><?php esc_html_e( '— No declarar —', 'hanaq-bot' ); ?></option>
                        <option value="NewCondition" <?php selected( $o( 'hanaqbot_seo_condicion' ), 'NewCondition' ); ?>><?php esc_html_e( 'Nuevo', 'hanaq-bot' ); ?></option>
                        <option value="UsedCondition" <?php selected( $o( 'hanaqbot_seo_condicion' ), 'UsedCondition' ); ?>><?php esc_html_e( 'Usado', 'hanaq-bot' ); ?></option>
                        <option value="RefurbishedCondition" <?php selected( $o( 'hanaqbot_seo_condicion' ), 'RefurbishedCondition' ); ?>><?php esc_html_e( 'Reacondicionado', 'hanaq-bot' ); ?></option>
                    </select>
                </td>
            </tr>
            <tr valign="top">
                <th scope="row"><?php esc_html_e( 'Devoluciones', 'hanaq-bot' ); ?></th>
                <td>
                    <input type="number" min="0" max="365" name="hanaqbot_seo_devolucion_dias" value="<?php echo esc_attr( $o( 'hanaqbot_seo_devolucion_dias' ) ); ?>" style="width:90px;"> <?php esc_html_e( 'días para devolver', 'hanaq-bot' ); ?>
                    <p class="description"><?php esc_html_e( 'Vacío = no declarar; 0 = no se aceptan devoluciones. Requiere el país. Google lo muestra en los resultados de productos.', 'hanaq-bot' ); ?></p>
                </td>
            </tr>
            <tr valign="top">
                <th scope="row"><?php esc_html_e( 'Envío', 'hanaq-bot' ); ?></th>
                <td class="hanaqbot-seo-rejilla">
                    <label>
                        <?php
                        /* translators: %s moneda */
                        printf( esc_html__( 'Costo de envío (%s)', 'hanaq-bot' ), esc_html( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '' ) );
                        ?>
                        <br><input type="text" inputmode="decimal" name="hanaqbot_seo_envio_costo" value="<?php echo esc_attr( $o( 'hanaqbot_seo_envio_costo' ) ); ?>" style="width:90px;" placeholder="0">
                    </label>
                    <label><?php esc_html_e( 'Días de preparación (máx.)', 'hanaq-bot' ); ?><br><input type="number" min="0" max="60" name="hanaqbot_seo_envio_preparacion" value="<?php echo esc_attr( $o( 'hanaqbot_seo_envio_preparacion' ) ); ?>" style="width:90px;"></label>
                    <label><?php esc_html_e( 'Días de entrega (mín.)', 'hanaq-bot' ); ?><br><input type="number" min="0" max="90" name="hanaqbot_seo_envio_transito_min" value="<?php echo esc_attr( $o( 'hanaqbot_seo_envio_transito_min' ) ); ?>" style="width:90px;"></label>
                    <label><?php esc_html_e( 'Días de entrega (máx.)', 'hanaq-bot' ); ?><br><input type="number" min="0" max="90" name="hanaqbot_seo_envio_transito_max" value="<?php echo esc_attr( $o( 'hanaqbot_seo_envio_transito_max' ) ); ?>" style="width:90px;"></label>
                    <p class="description" style="flex-basis:100%;"><?php esc_html_e( 'Vacío = no declarar. 0 = envío gratis. Usa la tarifa estándar hacia el país configurado.', 'hanaq-bot' ); ?></p>
                </td>
            </tr>
        <?php endif; ?>
    </table>

    <h3><?php esc_html_e( 'Contenido ya publicado', 'hanaq-bot' ); ?></h3>
    <div class="hanaqbot-seo-lote" id="hanaqbot-seo-lote">
        <?php
        $pendientes = hanaqbot_seo_contar_pendientes();
        $total      = array_sum( $pendientes );
        $disponibles = hanaqbot_seo_tipos_disponibles();
        if ( $total > 0 ) {
            $partes = array();
            foreach ( $pendientes as $tipo => $n ) {
                if ( $n > 0 ) {
                    $partes[] = $n . ' ' . ( isset( $disponibles[ $tipo ] ) ? $disponibles[ $tipo ] : $tipo );
                }
            }
            echo '<p>' . esc_html__( 'Sin título o meta descripción SEO:', 'hanaq-bot' ) . ' <strong>' . esc_html( implode( ' · ', $partes ) ) . '</strong>.</p>';
        } else {
            echo '<p>' . esc_html__( 'Todo el contenido publicado ya tiene título y meta descripción SEO.', 'hanaq-bot' ) . '</p>';
        }
        ?>
        <p class="description"><?php esc_html_e( 'Genera con IA lo que falta, uno por uno. Solo completa campos vacíos. Puedes cerrar la página para detenerlo; lo ya procesado queda guardado.', 'hanaq-bot' ); ?></p>
        <p>
            <button type="button" class="button button-primary" id="hanaqbot-seo-lote-iniciar" <?php disabled( ! hanaqbot_seo_activo() || ! hanaqbot_seo_ia_disponible() || 0 === $total ); ?>><?php esc_html_e( 'Generar con IA lo que falta', 'hanaq-bot' ); ?></button>
            <button type="button" class="button" id="hanaqbot-seo-lote-detener" hidden><?php esc_html_e( 'Detener', 'hanaq-bot' ); ?></button>
        </p>
        <?php if ( ! hanaqbot_seo_ia_disponible() ) : ?>
            <p class="description"><?php esc_html_e( 'Configura primero la API Key en la pestaña IA.', 'hanaq-bot' ); ?></p>
        <?php endif; ?>
        <progress id="hanaqbot-seo-lote-progreso" max="100" value="0" hidden></progress>
        <p id="hanaqbot-seo-lote-estado" role="status" aria-live="polite"></p>
        <ol id="hanaqbot-seo-lote-log" class="hanaqbot-seo-lote-log"></ol>
    </div>
    <?php
}
