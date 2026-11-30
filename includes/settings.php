<?php
/**
 * Panel de administración con pestañas.
 *
 * Pestañas: General · IA · Comportamiento · Base de conocimiento · SEO · Campos · Leads · Soporte.
 *
 * Las pestañas de ajustes (General/IA/Comportamiento/Conocimiento/SEO) viven en un
 * ÚNICO formulario del Settings API para evitar que al guardar una pestaña se
 * borren los valores de las demás. Campos, Leads y Soporte se renderizan aparte.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ========================================================================
// MENÚ
// ========================================================================
add_action( 'admin_menu', 'hanaqbot_crear_menu' );
function hanaqbot_crear_menu() {
    add_menu_page(
        __( 'Hanaq Bot', 'hanaq-bot' ),
        __( 'Hanaq Bot', 'hanaq-bot' ),
        HANAQBOT_CAP,
        'hanaqbot-settings',
        'hanaqbot_render_panel',
        hanaqbot_icono_menu(),
        100
    );
}

/**
 * Logo de HANAQ como ícono del menú (SVG en base64).
 *
 * WordPress repinta los `fill` del SVG con el color del esquema del admin
 * (gris normal, blanco al pasar el mouse o en la página activa), así que el
 * color del archivo solo se ve si ese script no carga.
 */
function hanaqbot_icono_menu() {
    $archivo = HANAQBOT_DIR . 'assets/img/hanaq-menu.svg';
    $svg     = is_readable( $archivo ) ? file_get_contents( $archivo ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- archivo local del plugin.
    if ( ! $svg ) {
        return 'dashicons-format-chat';
    }
    return 'data:image/svg+xml;base64,' . base64_encode( trim( $svg ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- formato que exige add_menu_page.
}

// ========================================================================
// ASSETS DEL ADMIN
// ========================================================================
add_action( 'admin_enqueue_scripts', 'hanaqbot_admin_assets' );
function hanaqbot_admin_assets( $hook ) {
    if ( 'toplevel_page_hanaqbot-settings' !== $hook ) {
        return;
    }
    wp_enqueue_media();
}

// ========================================================================
// REGISTRO DE AJUSTES
// ========================================================================
add_action( 'admin_init', 'hanaqbot_registrar_ajustes' );
function hanaqbot_registrar_ajustes() {
    $g = HANAQBOT_OPTION_GROUP;

    // --- Módulos (pestaña General) ---
    register_setting( $g, 'hanaqbot_agente_activo', array( 'sanitize_callback' => 'hanaqbot_sanitize_bool', 'default' => 1 ) );
    // hanaqbot_seo_activo se registra con el resto de opciones SEO (más abajo).

    // --- General ---
    register_setting( $g, 'hanaqbot_nombre', array( 'sanitize_callback' => 'sanitize_text_field', 'default' => 'Asistente' ) );
    register_setting( $g, 'hanaqbot_empresa', array( 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ) );
    register_setting( $g, 'hanaqbot_saludo', array( 'sanitize_callback' => 'sanitize_textarea_field' ) );
    register_setting( $g, 'hanaqbot_foto_perfil', array( 'sanitize_callback' => 'esc_url_raw' ) );
    register_setting( $g, 'hanaqbot_estado_texto', array( 'sanitize_callback' => 'sanitize_text_field', 'default' => 'En línea' ) );
    register_setting( $g, 'hanaqbot_microcopia', array( 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ) );
    register_setting( $g, 'hanaqbot_color_primario', array( 'sanitize_callback' => 'hanaqbot_sanitize_hex', 'default' => '#003366' ) );
    register_setting( $g, 'hanaqbot_color_texto', array( 'sanitize_callback' => 'hanaqbot_sanitize_hex', 'default' => '#ffffff' ) );

    // --- IA ---
    register_setting( $g, 'hanaqbot_modelo_ia', array( 'sanitize_callback' => 'hanaqbot_sanitize_modelo', 'default' => HANAQBOT_MODELO_DEFECTO ) );
    register_setting( $g, 'hanaqbot_api_key', array( 'sanitize_callback' => 'sanitize_text_field' ) );

    // --- Comportamiento ---
    register_setting( $g, 'hanaqbot_auto_abrir', array( 'sanitize_callback' => 'hanaqbot_sanitize_bool', 'default' => 0 ) );
    register_setting( $g, 'hanaqbot_auto_abrir_segundos', array( 'sanitize_callback' => 'absint', 'default' => 30 ) );
    register_setting( $g, 'hanaqbot_quick_replies', array( 'sanitize_callback' => 'sanitize_textarea_field', 'default' => '' ) );
    register_setting( $g, 'hanaqbot_email_ventas', array( 'sanitize_callback' => 'sanitize_email', 'default' => get_option( 'admin_email' ) ) );
    register_setting( $g, 'hanaqbot_rate_limit', array( 'sanitize_callback' => 'absint', 'default' => 30 ) );

    // --- Base de conocimiento ---
    register_setting( $g, 'hanaqbot_descripcion', array( 'sanitize_callback' => 'sanitize_textarea_field', 'default' => '' ) );
    register_setting( $g, 'hanaqbot_personalidad', array( 'sanitize_callback' => 'sanitize_textarea_field', 'default' => '' ) );
    register_setting( $g, 'hanaqbot_instrucciones', array( 'sanitize_callback' => 'sanitize_textarea_field', 'default' => '' ) );
    register_setting( $g, 'hanaqbot_info_extra', array( 'sanitize_callback' => 'sanitize_textarea_field', 'default' => '' ) );
    register_setting( $g, 'hanaqbot_cta_url', array( 'sanitize_callback' => 'esc_url_raw', 'default' => '' ) );
    register_setting( $g, 'hanaqbot_cta_texto', array( 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ) );
    register_setting( $g, 'hanaqbot_faqs', array( 'sanitize_callback' => 'hanaqbot_sanitize_faqs', 'default' => array() ) );

    // --- SEO (sanitizadores en seo-admin.php, defaults en hanaqbot_seo_defaults()) ---
    $seo = array(
        'hanaqbot_seo_activo'             => 'hanaqbot_sanitize_bool',
        'hanaqbot_seo_tipos'              => 'hanaqbot_seo_sanitize_tipos',
        'hanaqbot_seo_salida'             => 'hanaqbot_seo_sanitize_salida',
        'hanaqbot_seo_sync'               => 'hanaqbot_sanitize_bool',
        'hanaqbot_seo_titulo_marca'       => 'hanaqbot_sanitize_bool',
        'hanaqbot_seo_separador'          => 'hanaqbot_seo_sanitize_separador',
        'hanaqbot_seo_ia_auto'            => 'hanaqbot_sanitize_bool',
        'hanaqbot_seo_og'                 => 'hanaqbot_sanitize_bool',
        'hanaqbot_seo_imagen_defecto'     => 'esc_url_raw',
        'hanaqbot_seo_twitter'            => 'hanaqbot_seo_sanitize_twitter',
        'hanaqbot_seo_alt_auto'           => 'hanaqbot_sanitize_bool',
        'hanaqbot_seo_schema'             => 'hanaqbot_sanitize_bool',
        'hanaqbot_seo_org_tipo'           => 'hanaqbot_seo_sanitize_org_tipo',
        'hanaqbot_seo_logo'               => 'esc_url_raw',
        'hanaqbot_seo_perfiles'           => 'hanaqbot_seo_sanitize_perfiles',
        'hanaqbot_seo_telefono'           => 'sanitize_text_field',
        'hanaqbot_seo_direccion'          => 'sanitize_text_field',
        'hanaqbot_seo_ciudad'             => 'sanitize_text_field',
        'hanaqbot_seo_region'             => 'sanitize_text_field',
        'hanaqbot_seo_cp'                 => 'sanitize_text_field',
        'hanaqbot_seo_pais'               => 'hanaqbot_seo_sanitize_pais',
        'hanaqbot_seo_marca'              => 'hanaqbot_seo_sanitize_marca',
        'hanaqbot_seo_marca_defecto'      => 'sanitize_text_field',
        'hanaqbot_seo_campo_gtin'         => 'hanaqbot_seo_sanitize_clave_campo',
        'hanaqbot_seo_condicion'          => 'hanaqbot_seo_sanitize_condicion',
        'hanaqbot_seo_devolucion_dias'    => 'hanaqbot_seo_sanitize_entero_opcional',
        'hanaqbot_seo_envio_costo'        => 'hanaqbot_seo_sanitize_decimal_opcional',
        'hanaqbot_seo_envio_preparacion'  => 'hanaqbot_seo_sanitize_entero_opcional',
        'hanaqbot_seo_envio_transito_min' => 'hanaqbot_seo_sanitize_entero_opcional',
        'hanaqbot_seo_envio_transito_max' => 'hanaqbot_seo_sanitize_entero_opcional',
    );
    $seo_defaults = hanaqbot_seo_defaults();
    foreach ( $seo as $opcion => $sanitizador ) {
        register_setting( $g, $opcion, array(
            'sanitize_callback' => $sanitizador,
            'default'           => $seo_defaults[ $opcion ],
        ) );
    }
}

/**
 * Sanitiza un color hexadecimal; si no es válido, lo deja pasar vacío.
 */
function hanaqbot_sanitize_hex( $valor ) {
    $valor = trim( (string) $valor );
    if ( preg_match( '/^#([a-fA-F0-9]{3}|[a-fA-F0-9]{6})$/', $valor ) ) {
        return $valor;
    }
    return '';
}

/**
 * Normaliza un checkbox a 0/1.
 */
function hanaqbot_sanitize_bool( $valor ) {
    return ! empty( $valor ) ? 1 : 0;
}

/**
 * Sanitiza el repetidor de FAQ.
 */
function hanaqbot_sanitize_faqs( $valor ) {
    if ( ! is_array( $valor ) ) {
        return array();
    }
    $out = array();
    foreach ( $valor as $faq ) {
        $p = isset( $faq['pregunta'] ) ? sanitize_text_field( $faq['pregunta'] ) : '';
        $r = isset( $faq['respuesta'] ) ? sanitize_textarea_field( $faq['respuesta'] ) : '';
        if ( '' !== trim( $p ) && '' !== trim( $r ) ) {
            $out[] = array( 'pregunta' => $p, 'respuesta' => $r );
        }
    }
    return $out;
}

/**
 * Modelos de IA disponibles (whitelist).
 */
function hanaqbot_modelos_disponibles() {
    return array(
        'gemini-4-hydrogen'     => 'Gemini 4 Hydrogen',
        'gemini-3.8-flash'      => 'Gemini 3.8 Flash (recomendado)',
        'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash-Lite',
    );
}

/**
 * Solo se aceptan modelos de la lista; cualquier otro valor pasa al modelo por defecto.
 */
function hanaqbot_sanitize_modelo( $valor ) {
    $valor = sanitize_text_field( (string) $valor );
    return array_key_exists( $valor, hanaqbot_modelos_disponibles() ) ? $valor : HANAQBOT_MODELO_DEFECTO;
}

// ========================================================================
// RENDER DEL PANEL
// ========================================================================
function hanaqbot_render_panel() {
    $tab_actual = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general';
    $tabs = array(
        'general'      => __( 'General', 'hanaq-bot' ),
        'ia'           => __( 'IA', 'hanaq-bot' ),
        'comportamiento' => __( 'Comportamiento', 'hanaq-bot' ),
        'conocimiento' => __( 'Base de conocimiento', 'hanaq-bot' ),
        'seo'          => __( 'SEO', 'hanaq-bot' ),
        'campos'       => __( 'Campos', 'hanaq-bot' ),
        'leads'        => __( 'Leads', 'hanaq-bot' ),
        'soporte'      => __( 'Soporte', 'hanaq-bot' ),
    );
    if ( ! isset( $tabs[ $tab_actual ] ) ) {
        $tab_actual = 'general';
    }

    // Pestañas que forman parte del formulario de ajustes.
    $tabs_ajustes = array( 'general', 'ia', 'comportamiento', 'conocimiento', 'seo' );
    $es_tab_ajustes = in_array( $tab_actual, $tabs_ajustes, true );
    ?>
    <div class="wrap hanaqbot-wrap">
        <h1 style="display:flex;align-items:center;gap:10px;">
            <img src="<?php echo esc_url( HANAQBOT_URL . 'assets/img/hanaq-logo.svg?ver=' . HANAQBOT_VERSION ); ?>" alt="" width="30" height="30" style="display:block;flex:0 0 auto;">
            <?php esc_html_e( 'Hanaq Bot — Asistente Virtual', 'hanaq-bot' ); ?>
        </h1>

        <h2 class="nav-tab-wrapper" style="margin-bottom:20px;">
            <?php foreach ( $tabs as $slug => $label ) : ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=hanaqbot-settings&tab=' . $slug ) ); ?>"
                   class="nav-tab <?php echo $tab_actual === $slug ? 'nav-tab-active' : ''; ?>">
                    <?php echo esc_html( $label ); ?>
                </a>
            <?php endforeach; ?>
        </h2>

        <?php hanaqbot_aviso_modulos_apagados( $tab_actual ); ?>

        <?php if ( $es_tab_ajustes ) : ?>
            <form method="post" action="options.php">
                <?php settings_fields( HANAQBOT_OPTION_GROUP ); ?>

                <div class="hanaqbot-panel" data-tab="general" <?php echo 'general' !== $tab_actual ? 'style="display:none;"' : ''; ?>>
                    <?php hanaqbot_render_tab_general(); ?>
                </div>
                <div class="hanaqbot-panel" data-tab="ia" <?php echo 'ia' !== $tab_actual ? 'style="display:none;"' : ''; ?>>
                    <?php hanaqbot_render_tab_ia(); ?>
                </div>
                <div class="hanaqbot-panel" data-tab="comportamiento" <?php echo 'comportamiento' !== $tab_actual ? 'style="display:none;"' : ''; ?>>
                    <?php hanaqbot_render_tab_comportamiento(); ?>
                </div>
                <div class="hanaqbot-panel" data-tab="conocimiento" <?php echo 'conocimiento' !== $tab_actual ? 'style="display:none;"' : ''; ?>>
                    <?php hanaqbot_render_tab_conocimiento(); ?>
                </div>
                <div class="hanaqbot-panel" data-tab="seo" <?php echo 'seo' !== $tab_actual ? 'style="display:none;"' : ''; ?>>
                    <?php hanaqbot_render_tab_seo(); ?>
                </div>

                <?php submit_button(); ?>
            </form>
        <?php elseif ( 'campos' === $tab_actual ) : ?>
            <?php hanaqbot_render_tab_campos(); ?>
        <?php elseif ( 'leads' === $tab_actual ) : ?>
            <?php hanaqbot_render_tab_leads(); ?>
        <?php elseif ( 'soporte' === $tab_actual ) : ?>
            <?php hanaqbot_render_tab_soporte(); ?>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Aviso bajo las pestañas cuando el asistente o el SEO están apagados.
 * En la pestaña General no se muestra: ahí están los interruptores.
 */
function hanaqbot_aviso_modulos_apagados( $tab_actual ) {
    if ( 'general' === $tab_actual ) {
        return;
    }
    $apagados = array();
    if ( ! hanaqbot_agente_activo() ) {
        $apagados[] = __( 'el asistente virtual (no aparece en el sitio)', 'hanaq-bot' );
    }
    if ( ! hanaqbot_seo_activo() ) {
        $apagados[] = __( 'el SEO automático', 'hanaq-bot' );
    }
    if ( empty( $apagados ) ) {
        return;
    }
    $url = admin_url( 'admin.php?page=hanaqbot-settings&tab=general' );
    ?>
    <div class="notice notice-info inline" style="margin:0 0 16px;">
        <p>
            <?php
            /* translators: %s lista de módulos apagados */
            printf( esc_html__( 'Está desactivado %s.', 'hanaq-bot' ), esc_html( implode( __( ' y ', 'hanaq-bot' ), $apagados ) ) );
            ?>
            <a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Cambiar en General › Módulos', 'hanaq-bot' ); ?></a>
        </p>
    </div>
    <?php
}

// ========================================================================
// PESTAÑA: GENERAL
// ========================================================================
function hanaqbot_render_tab_general() {
    $foto_actual  = get_option( 'hanaqbot_foto_perfil' );
    $foto_preview = ! empty( $foto_actual ) ? $foto_actual : HANAQBOT_URL . 'assets/img/default-bot.svg';
    ?>
    <h2><?php esc_html_e( 'Módulos', 'hanaq-bot' ); ?></h2>
    <table class="form-table">
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Asistente virtual', 'hanaq-bot' ); ?></th>
            <td>
                <!-- hidden antes del checkbox: garantiza que el "0" se envíe cuando está desmarcado -->
                <input type="hidden" name="hanaqbot_agente_activo" value="0">
                <label>
                    <input type="checkbox" name="hanaqbot_agente_activo" value="1" <?php checked( hanaqbot_agente_activo() ); ?>>
                    <?php esc_html_e( 'Mostrar el chat con IA en el sitio', 'hanaq-bot' ); ?>
                </label>
                <p class="description"><?php esc_html_e( 'Desactivado: el chat no se carga en ninguna página y no responde consultas. Los ajustes, la base de conocimiento y los leads ya captados se conservan.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'SEO automático', 'hanaq-bot' ); ?></th>
            <td>
                <input type="hidden" name="hanaqbot_seo_activo" value="0">
                <label>
                    <input type="checkbox" name="hanaqbot_seo_activo" value="1" <?php checked( hanaqbot_seo_activo() ); ?>>
                    <?php esc_html_e( 'Aplicar SEO a productos y páginas', 'hanaq-bot' ); ?>
                </label>
                <p class="description"><?php esc_html_e( 'Desactivado: no se imprimen etiquetas SEO ni datos estructurados, desaparece la caja SEO del editor y la IA no genera nada al publicar. Los títulos y descripciones ya guardados se conservan.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
    </table>
    <p class="description"><?php esc_html_e( 'La API Key de la pestaña IA la usan ambos módulos.', 'hanaq-bot' ); ?></p>

    <h2><?php esc_html_e( 'Asistente virtual', 'hanaq-bot' ); ?></h2>
    <table class="form-table">
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Nombre del asistente', 'hanaq-bot' ); ?></th>
            <td><input type="text" name="hanaqbot_nombre" value="<?php echo esc_attr( get_option( 'hanaqbot_nombre', 'Asistente' ) ); ?>" class="regular-text"></td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Nombre del negocio', 'hanaq-bot' ); ?></th>
            <td>
                <input type="text" name="hanaqbot_empresa" value="<?php echo esc_attr( get_option( 'hanaqbot_empresa', '' ) ); ?>" class="regular-text">
                <p class="description"><?php esc_html_e( 'Si lo dejas vacío se usa el nombre del sitio.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Foto de perfil', 'hanaq-bot' ); ?></th>
            <td>
                <input type="text" name="hanaqbot_foto_perfil" id="hanaqbot_foto_perfil" value="<?php echo esc_attr( $foto_actual ); ?>" class="regular-text">
                <button type="button" class="button" id="hanaqbot_btn_foto"><?php esc_html_e( 'Biblioteca', 'hanaq-bot' ); ?></button>
                <div style="margin-top:10px;"><img id="hanaqbot_preview_foto" src="<?php echo esc_url( $foto_preview ); ?>" style="width:60px;height:60px;border-radius:50%;object-fit:cover;border:1px solid #e5e7eb;"></div>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Mensaje de saludo', 'hanaq-bot' ); ?></th>
            <td>
                <textarea name="hanaqbot_saludo" rows="3" class="large-text"><?php echo esc_textarea( get_option( 'hanaqbot_saludo', '¡Hola! Soy {bot_name}, el asistente virtual de {company_name}. ¿En qué puedo ayudarte hoy?' ) ); ?></textarea>
                <p class="description"><?php esc_html_e( 'Usa', 'hanaq-bot' ); ?> <code>{bot_name}</code> <?php esc_html_e( 'y', 'hanaq-bot' ); ?> <code>{company_name}</code>.</p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Texto de estado', 'hanaq-bot' ); ?></th>
            <td><input type="text" name="hanaqbot_estado_texto" value="<?php echo esc_attr( get_option( 'hanaqbot_estado_texto', 'En línea' ) ); ?>" class="regular-text"></td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Microcopia bajo el input', 'hanaq-bot' ); ?></th>
            <td>
                <input type="text" name="hanaqbot_microcopia" value="<?php echo esc_attr( get_option( 'hanaqbot_microcopia', '' ) ); ?>" class="regular-text">
                <p class="description"><?php esc_html_e( 'Ej. "Tus datos están protegidos". Déjalo vacío para ocultarlo.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Colores', 'hanaq-bot' ); ?></th>
            <td>
                <?php esc_html_e( 'Fondo:', 'hanaq-bot' ); ?>
                <input type="text" name="hanaqbot_color_primario" value="<?php echo esc_attr( get_option( 'hanaqbot_color_primario', '#003366' ) ); ?>" style="width:100px;">
                &nbsp;&nbsp;<?php esc_html_e( 'Texto:', 'hanaq-bot' ); ?>
                <input type="text" name="hanaqbot_color_texto" value="<?php echo esc_attr( get_option( 'hanaqbot_color_texto', '#ffffff' ) ); ?>" style="width:100px;">
                <p class="description"><?php esc_html_e( 'Formato hexadecimal, ej. #003366.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
    </table>

    <script>
    jQuery(function($){
        $('#hanaqbot_btn_foto').on('click', function(e){
            e.preventDefault();
            var uploader = wp.media({ title: 'Foto del asistente', button: { text: 'Usar esta imagen' }, multiple: false })
                .on('select', function(){
                    var att = uploader.state().get('selection').first().toJSON();
                    $('#hanaqbot_foto_perfil').val(att.url);
                    $('#hanaqbot_preview_foto').attr('src', att.url);
                }).open();
        });
    });
    </script>
    <?php
}

// ========================================================================
// PESTAÑA: IA
// ========================================================================
function hanaqbot_render_tab_ia() {
    // El modelo que realmente se usa (si el guardado ya no está en la lista, el por defecto).
    $modelo_actual = hanaqbot_gemini_modelo();
    ?>
    <table class="form-table">
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Modelo de IA', 'hanaq-bot' ); ?></th>
            <td>
                <select name="hanaqbot_modelo_ia">
                    <?php foreach ( hanaqbot_modelos_disponibles() as $val => $label ) : ?>
                        <option value="<?php echo esc_attr( $val ); ?>" <?php selected( $modelo_actual, $val ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="description"><?php esc_html_e( 'Modelo de Google Gemini usado para responder.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'API Key de Google Gemini', 'hanaq-bot' ); ?></th>
            <td>
                <input type="password" name="hanaqbot_api_key" value="<?php echo esc_attr( get_option( 'hanaqbot_api_key' ) ); ?>" class="regular-text" autocomplete="off">
                <p class="description">
                    <?php esc_html_e( 'Consíguela en', 'hanaq-bot' ); ?>
                    <a href="https://aistudio.google.com/app/apikey" target="_blank" rel="noopener">Google AI Studio</a>.
                </p>
            </td>
        </tr>
    </table>
    <?php
}

// ========================================================================
// PESTAÑA: COMPORTAMIENTO
// ========================================================================
function hanaqbot_render_tab_comportamiento() {
    $auto     = (int) get_option( 'hanaqbot_auto_abrir', 0 );
    $segundos = (int) get_option( 'hanaqbot_auto_abrir_segundos', 30 );
    ?>
    <table class="form-table">
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Apertura automática del chat', 'hanaq-bot' ); ?></th>
            <td>
                <!-- hidden antes del checkbox: garantiza que el "0" se envíe cuando está desmarcado -->
                <input type="hidden" name="hanaqbot_auto_abrir" value="0">
                <label>
                    <input type="checkbox" name="hanaqbot_auto_abrir" value="1" <?php checked( $auto, 1 ); ?>>
                    <?php esc_html_e( 'Abrir el chat solo tras unos segundos en la página', 'hanaq-bot' ); ?>
                </label>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Segundos antes de abrir', 'hanaq-bot' ); ?></th>
            <td>
                <input type="number" name="hanaqbot_auto_abrir_segundos" value="<?php echo esc_attr( $segundos ); ?>" min="3" max="300" style="width:90px;"> <?php esc_html_e( 'segundos', 'hanaq-bot' ); ?>
                <p class="description"><?php esc_html_e( 'Recomendado: 30 segundos. Solo aplica si la apertura automática está activa. Se abre una sola vez por sesión.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Respuestas rápidas', 'hanaq-bot' ); ?></th>
            <td>
                <textarea name="hanaqbot_quick_replies" rows="4" class="large-text" placeholder="Ver productos&#10;Tengo una duda&#10;Hablar con un asesor"><?php echo esc_textarea( get_option( 'hanaqbot_quick_replies', '' ) ); ?></textarea>
                <p class="description"><?php esc_html_e( 'Botones que aparecen bajo el saludo. Una opción por línea. Déjalo vacío para no mostrar ninguno.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Email para leads', 'hanaq-bot' ); ?></th>
            <td><input type="email" name="hanaqbot_email_ventas" value="<?php echo esc_attr( get_option( 'hanaqbot_email_ventas', get_option( 'admin_email' ) ) ); ?>" class="regular-text"></td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Límite de mensajes por hora', 'hanaq-bot' ); ?></th>
            <td>
                <input type="number" name="hanaqbot_rate_limit" value="<?php echo esc_attr( get_option( 'hanaqbot_rate_limit', 30 ) ); ?>" min="0" max="500" style="width:90px;">
                <p class="description"><?php esc_html_e( 'Mensajes que un mismo visitante puede enviar por hora. 0 = sin límite. Protege tu cuota de API.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
    </table>
    <?php
}

// ========================================================================
// PESTAÑA: BASE DE CONOCIMIENTO
// ========================================================================
function hanaqbot_render_tab_conocimiento() {
    $faqs = hanaqbot_obtener_faqs();
    ?>
    <table class="form-table">
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Descripción del negocio', 'hanaq-bot' ); ?></th>
            <td>
                <textarea name="hanaqbot_descripcion" rows="4" class="large-text" placeholder="<?php esc_attr_e( '¿A qué se dedica tu negocio? Productos/servicios, propuesta de valor, a quién atiende...', 'hanaq-bot' ); ?>"><?php echo esc_textarea( get_option( 'hanaqbot_descripcion', '' ) ); ?></textarea>
                <p class="description"><?php esc_html_e( 'El asistente usa esto como contexto base de quién eres y qué ofreces.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Personalidad y tono', 'hanaq-bot' ); ?></th>
            <td>
                <textarea name="hanaqbot_personalidad" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Opcional. Ej: cercano y profesional, trato de tú, frases cortas, 1-2 emojis máximo...', 'hanaq-bot' ); ?>"><?php echo esc_textarea( get_option( 'hanaqbot_personalidad', '' ) ); ?></textarea>
                <p class="description"><?php esc_html_e( 'Déjalo vacío para usar un tono por defecto cercano y profesional.', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Instrucciones de venta', 'hanaq-bot' ); ?></th>
            <td>
                <textarea name="hanaqbot_instrucciones" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Opcional. Cómo quieres que atienda y cierre: prioridades, qué recomendar, qué evitar...', 'hanaq-bot' ); ?>"><?php echo esc_textarea( get_option( 'hanaqbot_instrucciones', '' ) ); ?></textarea>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Información adicional', 'hanaq-bot' ); ?></th>
            <td>
                <textarea name="hanaqbot_info_extra" rows="4" class="large-text" placeholder="<?php esc_attr_e( 'Horarios, ubicación, formas de pago, políticas, datos que el bot deba conocer...', 'hanaq-bot' ); ?>"><?php echo esc_textarea( get_option( 'hanaqbot_info_extra', '' ) ); ?></textarea>
            </td>
        </tr>
        <tr valign="top">
            <th scope="row"><?php esc_html_e( 'Enlace de acción / contacto', 'hanaq-bot' ); ?></th>
            <td>
                <?php esc_html_e( 'URL:', 'hanaq-bot' ); ?>
                <input type="url" name="hanaqbot_cta_url" value="<?php echo esc_attr( get_option( 'hanaqbot_cta_url', '' ) ); ?>" class="regular-text" placeholder="https://">
                <br style="margin-bottom:6px;">
                <?php esc_html_e( 'Texto:', 'hanaq-bot' ); ?>
                <input type="text" name="hanaqbot_cta_texto" value="<?php echo esc_attr( get_option( 'hanaqbot_cta_texto', '' ) ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'Ej. Agenda una cita', 'hanaq-bot' ); ?>">
                <p class="description"><?php esc_html_e( 'Enlace al que el bot dirige para dar el siguiente paso (formulario, WhatsApp, contacto...).', 'hanaq-bot' ); ?></p>
            </td>
        </tr>
    </table>

    <h3><?php esc_html_e( 'Preguntas frecuentes', 'hanaq-bot' ); ?></h3>
    <p class="description"><?php esc_html_e( 'El asistente responde usando estas preguntas y respuestas.', 'hanaq-bot' ); ?></p>

    <div id="hanaqbot_faqs_wrap" style="max-width:820px;">
        <?php
        if ( empty( $faqs ) ) {
            $faqs = array( array( 'pregunta' => '', 'respuesta' => '' ) );
        }
        $i = 0;
        foreach ( $faqs as $faq ) :
            ?>
            <div class="hanaqbot-faq-row" style="display:flex;gap:10px;margin-bottom:10px;align-items:flex-start;background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:12px;">
                <div style="flex:1 1 40%;">
                    <input type="text" name="hanaqbot_faqs[<?php echo (int) $i; ?>][pregunta]" value="<?php echo esc_attr( $faq['pregunta'] ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'Pregunta', 'hanaq-bot' ); ?>">
                </div>
                <div style="flex:1 1 55%;">
                    <textarea name="hanaqbot_faqs[<?php echo (int) $i; ?>][respuesta]" rows="2" class="widefat" placeholder="<?php esc_attr_e( 'Respuesta', 'hanaq-bot' ); ?>"><?php echo esc_textarea( $faq['respuesta'] ); ?></textarea>
                </div>
                <button type="button" class="button hanaqbot-faq-del" title="<?php esc_attr_e( 'Quitar', 'hanaq-bot' ); ?>">✕</button>
            </div>
            <?php
            $i++;
        endforeach;
        ?>
    </div>
    <p>
        <button type="button" class="button button-secondary" id="hanaqbot_faq_add">+ <?php esc_html_e( 'Agregar pregunta', 'hanaq-bot' ); ?></button>
    </p>

    <script>
    (function(){
        var wrap = document.getElementById('hanaqbot_faqs_wrap');
        var addBtn = document.getElementById('hanaqbot_faq_add');
        if (!wrap || !addBtn) return;

        function reindex(){
            wrap.querySelectorAll('.hanaqbot-faq-row').forEach(function(row, idx){
                row.querySelectorAll('input, textarea').forEach(function(el){
                    el.name = el.name.replace(/hanaqbot_faqs\[\d+\]/, 'hanaqbot_faqs[' + idx + ']');
                });
            });
        }

        addBtn.addEventListener('click', function(){
            var rows = wrap.querySelectorAll('.hanaqbot-faq-row');
            var idx = rows.length;
            var div = document.createElement('div');
            div.className = 'hanaqbot-faq-row';
            div.style.cssText = 'display:flex;gap:10px;margin-bottom:10px;align-items:flex-start;background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:12px;';
            div.innerHTML = '<div style="flex:1 1 40%;"><input type="text" name="hanaqbot_faqs['+idx+'][pregunta]" class="widefat" placeholder="Pregunta"></div>'
                + '<div style="flex:1 1 55%;"><textarea name="hanaqbot_faqs['+idx+'][respuesta]" rows="2" class="widefat" placeholder="Respuesta"></textarea></div>'
                + '<button type="button" class="button hanaqbot-faq-del" title="Quitar">✕</button>';
            wrap.appendChild(div);
        });

        wrap.addEventListener('click', function(e){
            if (e.target.classList.contains('hanaqbot-faq-del')){
                var row = e.target.closest('.hanaqbot-faq-row');
                if (wrap.querySelectorAll('.hanaqbot-faq-row').length > 1){
                    row.remove();
                } else {
                    row.querySelectorAll('input, textarea').forEach(function(el){ el.value=''; });
                }
                reindex();
            }
        });
    })();
    </script>
    <?php
}

// ========================================================================
// PESTAÑA: SOPORTE
// ========================================================================
function hanaqbot_render_tab_soporte() {
    ?>
    <div style="display:flex;gap:24px;flex-wrap:wrap;align-items:flex-start;">

        <!-- Banner HANAQ Pro -->
        <div style="flex:1 1 440px;min-width:380px;background:linear-gradient(135deg,#003366 0%,#0059b3 100%);color:#fff;border-radius:14px;padding:28px;box-shadow:0 8px 24px rgba(0,51,102,0.25);">
            <h2 style="color:#fff;margin-top:0;font-size:22px;">
                <?php esc_html_e( '¿Quieres llevar tu asistente a otro nivel?', 'hanaq-bot' ); ?>
            </h2>
            <p style="font-size:15px;opacity:0.95;line-height:1.5;">
                <?php esc_html_e( 'Convierte este chat en una plataforma multicanal con una app dedicada para tu equipo.', 'hanaq-bot' ); ?>
            </p>
            <ul style="list-style:none;padding:0;margin:18px 0;font-size:14px;line-height:1.9;">
                <li>✓ <?php esc_html_e( 'WhatsApp, Instagram y Messenger en una sola bandeja', 'hanaq-bot' ); ?></li>
                <li>✓ <?php esc_html_e( 'Derivación a un agente humano en vivo', 'hanaq-bot' ); ?></li>
                <li>✓ <?php esc_html_e( 'App dedicada para gestionar conversaciones y leads', 'hanaq-bot' ); ?></li>
                <li>✓ <?php esc_html_e( 'Reportes y métricas de conversión', 'hanaq-bot' ); ?></li>
                <li>✓ <?php esc_html_e( 'Entrenamiento del bot con tus documentos', 'hanaq-bot' ); ?></li>
            </ul>
            <a href="https://hanaq.ec" target="_blank" rel="noopener" style="display:inline-block;background:#fff;color:#003366;font-weight:700;padding:12px 24px;border-radius:8px;text-decoration:none;">
                <?php esc_html_e( 'Quiero la versión Pro →', 'hanaq-bot' ); ?>
            </a>
        </div>

        <!-- Info de contacto -->
        <div style="flex:0 0 320px;background:#fff;border:1px solid #e5e7eb;border-radius:14px;padding:24px;">
            <h2 style="margin-top:0;"><?php esc_html_e( 'Soporte del plugin', 'hanaq-bot' ); ?></h2>
            <p><?php esc_html_e( '¿Necesitas ayuda, correcciones o mejoras? Escríbenos:', 'hanaq-bot' ); ?></p>
            <p style="line-height:1.9;">
                <strong><?php esc_html_e( 'Desarrollado por:', 'hanaq-bot' ); ?></strong>
                <a href="https://hanaq.ec" target="_blank" rel="noopener" style="font-weight:700;color:#003366;text-decoration:none;">HANAQ</a><br>
                <strong><?php esc_html_e( 'Web:', 'hanaq-bot' ); ?></strong> <a href="https://hanaq.ec" target="_blank" rel="noopener">hanaq.ec</a><br>
                <strong><?php esc_html_e( 'Correo:', 'hanaq-bot' ); ?></strong> <a href="mailto:info@hanaq.ec">info@hanaq.ec</a><br>
                <strong><?php esc_html_e( 'Versión:', 'hanaq-bot' ); ?></strong> <?php echo esc_html( HANAQBOT_VERSION ); ?>
            </p>
        </div>
    </div>
    <?php
}
