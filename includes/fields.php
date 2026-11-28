<?php
/**
 * Gestor de campos personalizados de producto — SIN ACF.
 *
 * Cada negocio define sus propios campos (clave, etiqueta, tipo, sufijo) desde
 * la pestaña "Campos". Esos campos:
 *   - se registran como una meta box nativa en la edición del producto,
 *   - se guardan como post meta _hanaqbot_{clave},
 *   - se imprimen con el shortcode [hanaq_campo campo="clave"],
 *   - y se inyectan en el catálogo que lee el asistente.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Tipos de campo soportados.
 */
function hanaqbot_tipos_campo() {
    return array(
        'text'     => __( 'Texto', 'hanaq-bot' ),
        'textarea' => __( 'Área de texto', 'hanaq-bot' ),
        'number'   => __( 'Número', 'hanaq-bot' ),
        'url'      => __( 'URL', 'hanaq-bot' ),
        'select'   => __( 'Selección', 'hanaq-bot' ),
    );
}

/**
 * Devuelve el registro de campos definidos por el negocio.
 *
 * @return array clave => array{ etiqueta, tipo, opciones[], sufijo, habilitado }
 */
function hanaqbot_obtener_campos() {
    $campos = get_option( 'hanaqbot_campos', array() );
    return is_array( $campos ) ? $campos : array();
}

/**
 * Normaliza una clave de campo: minúsculas, sin acentos, solo a-z0-9_.
 */
function hanaqbot_normalizar_clave( $texto ) {
    $texto = remove_accents( (string) $texto );
    $texto = strtolower( $texto );
    $texto = preg_replace( '/[^a-z0-9_]+/', '_', $texto );
    $texto = trim( $texto, '_' );
    return $texto;
}

// ========================================================================
// GUARDADO DEL REGISTRO DE CAMPOS (desde la pestaña "Campos")
// ========================================================================
add_action( 'admin_post_hanaqbot_guardar_campos', 'hanaqbot_guardar_campos' );
function hanaqbot_guardar_campos() {
    if ( ! current_user_can( HANAQBOT_CAP ) ) {
        wp_die( esc_html__( 'Sin permisos.', 'hanaq-bot' ) );
    }
    check_admin_referer( 'hanaqbot_campos' );

    $campos = hanaqbot_obtener_campos();

    // --- Eliminar campo ---
    if ( isset( $_POST['hanaqbot_eliminar_campo'] ) ) {
        $clave = sanitize_text_field( wp_unslash( $_POST['hanaqbot_eliminar_campo'] ) );
        unset( $campos[ $clave ] );
        update_option( 'hanaqbot_campos', $campos );
        hanaqbot_redirigir_campos( 'eliminado' );
    }

    // --- Alternar habilitado/deshabilitado ---
    if ( isset( $_POST['hanaqbot_toggle_campo'] ) ) {
        $clave = sanitize_text_field( wp_unslash( $_POST['hanaqbot_toggle_campo'] ) );
        if ( isset( $campos[ $clave ] ) ) {
            $campos[ $clave ]['habilitado'] = empty( $campos[ $clave ]['habilitado'] ) ? 1 : 0;
            update_option( 'hanaqbot_campos', $campos );
        }
        hanaqbot_redirigir_campos( 'actualizado' );
    }

    // --- Crear / actualizar campo ---
    $etiqueta = isset( $_POST['campo_etiqueta'] ) ? sanitize_text_field( wp_unslash( $_POST['campo_etiqueta'] ) ) : '';
    $clave    = isset( $_POST['campo_clave'] ) ? hanaqbot_normalizar_clave( wp_unslash( $_POST['campo_clave'] ) ) : '';
    $tipo     = isset( $_POST['campo_tipo'] ) ? sanitize_text_field( wp_unslash( $_POST['campo_tipo'] ) ) : 'text';
    $sufijo   = isset( $_POST['campo_sufijo'] ) ? sanitize_text_field( wp_unslash( $_POST['campo_sufijo'] ) ) : '';
    $opciones_raw = isset( $_POST['campo_opciones'] ) ? sanitize_textarea_field( wp_unslash( $_POST['campo_opciones'] ) ) : '';

    // Si no se indicó clave, derivarla de la etiqueta.
    if ( '' === $clave && '' !== $etiqueta ) {
        $clave = hanaqbot_normalizar_clave( $etiqueta );
    }

    if ( '' === $etiqueta || '' === $clave ) {
        hanaqbot_redirigir_campos( 'error' );
    }

    if ( ! array_key_exists( $tipo, hanaqbot_tipos_campo() ) ) {
        $tipo = 'text';
    }

    $opciones = array();
    if ( 'select' === $tipo && '' !== $opciones_raw ) {
        foreach ( preg_split( '/\r\n|\r|\n/', $opciones_raw ) as $op ) {
            $op = trim( $op );
            if ( '' !== $op ) {
                $opciones[] = $op;
            }
        }
    }

    // Conservar el estado "habilitado" si el campo ya existía; si es nuevo, habilitado por defecto.
    $habilitado = isset( $campos[ $clave ]['habilitado'] ) ? $campos[ $clave ]['habilitado'] : 1;

    $campos[ $clave ] = array(
        'etiqueta'   => $etiqueta,
        'tipo'       => $tipo,
        'opciones'   => $opciones,
        'sufijo'     => $sufijo,
        'habilitado' => $habilitado,
    );

    update_option( 'hanaqbot_campos', $campos );
    hanaqbot_redirigir_campos( 'guardado' );
}

/**
 * Redirige de vuelta a la pestaña Campos con un aviso.
 */
function hanaqbot_redirigir_campos( $estado ) {
    wp_safe_redirect( add_query_arg(
        array( 'page' => 'hanaqbot-settings', 'tab' => 'campos', 'aviso' => $estado ),
        admin_url( 'admin.php' )
    ) );
    exit;
}

// ========================================================================
// META BOX EN EL PRODUCTO
// ========================================================================
add_action( 'add_meta_boxes', 'hanaqbot_registrar_meta_box' );
function hanaqbot_registrar_meta_box() {
    // Solo si WooCommerce (post type 'product') está presente y hay campos habilitados.
    if ( ! post_type_exists( 'product' ) ) {
        return;
    }
    $campos = hanaqbot_obtener_campos();
    $hay_habilitados = false;
    foreach ( $campos as $campo ) {
        if ( ! empty( $campo['habilitado'] ) ) {
            $hay_habilitados = true;
            break;
        }
    }
    if ( ! $hay_habilitados ) {
        return;
    }

    add_meta_box(
        'hanaqbot_campos_producto',
        __( 'Información del producto (Hanaq Bot)', 'hanaq-bot' ),
        'hanaqbot_render_meta_box',
        'product',
        'normal',
        'default'
    );
}

/**
 * Renderiza la meta box con los campos habilitados.
 */
function hanaqbot_render_meta_box( $post ) {
    wp_nonce_field( 'hanaqbot_guardar_meta', 'hanaqbot_meta_nonce' );
    $campos = hanaqbot_obtener_campos();

    echo '<p class="description" style="margin:0 0 12px;">' .
        esc_html__( 'Estos datos los usa el asistente y los shortcodes [hanaq_campo campo="clave"].', 'hanaq-bot' ) .
        '</p>';
    echo '<table class="form-table"><tbody>';

    foreach ( $campos as $clave => $campo ) {
        if ( empty( $campo['habilitado'] ) ) {
            continue;
        }
        $valor    = get_post_meta( $post->ID, HANAQBOT_META_PREFIX . $clave, true );
        $name     = 'hanaqbot_campo_' . $clave;
        $etiqueta = esc_html( $campo['etiqueta'] );

        echo '<tr><th scope="row"><label for="' . esc_attr( $name ) . '">' . $etiqueta . '</label><br><code style="font-size:11px;color:#888;">' . esc_html( $clave ) . '</code></th><td>';

        switch ( $campo['tipo'] ) {
            case 'textarea':
                echo '<textarea id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" rows="3" class="large-text">' . esc_textarea( $valor ) . '</textarea>';
                break;

            case 'select':
                echo '<select id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '">';
                echo '<option value="">' . esc_html__( '— Seleccionar —', 'hanaq-bot' ) . '</option>';
                foreach ( (array) $campo['opciones'] as $op ) {
                    echo '<option value="' . esc_attr( $op ) . '" ' . selected( $valor, $op, false ) . '>' . esc_html( $op ) . '</option>';
                }
                echo '</select>';
                break;

            case 'number':
                echo '<input type="number" step="any" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $valor ) . '" class="regular-text">';
                break;

            case 'url':
                echo '<input type="url" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $valor ) . '" class="regular-text" placeholder="https://">';
                break;

            default: // text
                echo '<input type="text" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $valor ) . '" class="regular-text">';
                break;
        }

        if ( ! empty( $campo['sufijo'] ) ) {
            echo ' <span class="description">(' . esc_html( $campo['sufijo'] ) . ')</span>';
        }

        echo '</td></tr>';
    }

    echo '</tbody></table>';
}

/**
 * Guarda los valores de la meta box al guardar el producto.
 */
add_action( 'save_post_product', 'hanaqbot_guardar_meta_producto' );
function hanaqbot_guardar_meta_producto( $post_id ) {
    if ( ! isset( $_POST['hanaqbot_meta_nonce'] ) || ! wp_verify_nonce( wp_unslash( $_POST['hanaqbot_meta_nonce'] ), 'hanaqbot_guardar_meta' ) ) {
        return;
    }
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }
    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }

    $campos = hanaqbot_obtener_campos();

    foreach ( $campos as $clave => $campo ) {
        $name = 'hanaqbot_campo_' . $clave;
        if ( ! isset( $_POST[ $name ] ) ) {
            continue;
        }
        $raw = wp_unslash( $_POST[ $name ] );

        switch ( $campo['tipo'] ) {
            case 'textarea':
                $valor = sanitize_textarea_field( $raw );
                break;
            case 'url':
                $valor = esc_url_raw( $raw );
                break;
            case 'number':
                $valor = ( '' === $raw ) ? '' : preg_replace( '/[^0-9.,-]/', '', $raw );
                break;
            default:
                $valor = sanitize_text_field( $raw );
                break;
        }

        if ( '' === $valor ) {
            delete_post_meta( $post_id, HANAQBOT_META_PREFIX . $clave );
        } else {
            update_post_meta( $post_id, HANAQBOT_META_PREFIX . $clave, $valor );
        }
    }
}

// ========================================================================
// SHORTCODE GENÉRICO
// ========================================================================
add_shortcode( 'hanaq_campo', 'hanaqbot_shortcode_campo' );
/**
 * [hanaq_campo campo="clave" etiqueta="no" id="123"]
 *
 * - campo:    clave del campo (obligatorio).
 * - etiqueta: "si" para anteponer la etiqueta del campo (por defecto "no").
 * - id:       ID de producto; por defecto el producto actual.
 */
function hanaqbot_shortcode_campo( $atts ) {
    $atts = shortcode_atts( array(
        'campo'    => '',
        'etiqueta' => 'no',
        'id'       => 0,
    ), $atts, 'hanaq_campo' );

    $clave = hanaqbot_normalizar_clave( $atts['campo'] );
    if ( '' === $clave ) {
        return '';
    }

    $post_id = (int) $atts['id'];
    if ( ! $post_id ) {
        $post_id = get_the_ID();
    }
    if ( ! $post_id ) {
        return '';
    }

    $campos = hanaqbot_obtener_campos();
    if ( ! isset( $campos[ $clave ] ) ) {
        return '';
    }
    $campo = $campos[ $clave ];

    $valor = get_post_meta( $post_id, HANAQBOT_META_PREFIX . $clave, true );
    if ( '' === $valor || null === $valor ) {
        return '';
    }

    // URL → enlace.
    if ( 'url' === $campo['tipo'] ) {
        $salida = '<a href="' . esc_url( $valor ) . '" target="_blank" rel="noopener">' . esc_html( $campo['etiqueta'] ) . '</a>';
    } else {
        $texto  = esc_html( $valor );
        if ( ! empty( $campo['sufijo'] ) ) {
            $texto .= ' ' . esc_html( $campo['sufijo'] );
        }
        $salida = $texto;
    }

    if ( 'si' === strtolower( $atts['etiqueta'] ) && 'url' !== $campo['tipo'] ) {
        $salida = '<strong>' . esc_html( $campo['etiqueta'] ) . ':</strong> ' . $salida;
    }

    return $salida;
}

// ========================================================================
// RENDER DE LA PESTAÑA "CAMPOS"
// ========================================================================
function hanaqbot_render_tab_campos() {
    $campos = hanaqbot_obtener_campos();
    $tipos  = hanaqbot_tipos_campo();
    $action = esc_url( admin_url( 'admin-post.php' ) );

    // Avisos.
    if ( isset( $_GET['aviso'] ) ) {
        $mensajes = array(
            'guardado'   => array( 'updated', __( 'Campo guardado.', 'hanaq-bot' ) ),
            'eliminado'  => array( 'updated', __( 'Campo eliminado.', 'hanaq-bot' ) ),
            'actualizado'=> array( 'updated', __( 'Campo actualizado.', 'hanaq-bot' ) ),
            'error'      => array( 'error', __( 'Faltan datos: la etiqueta es obligatoria.', 'hanaq-bot' ) ),
        );
        $aviso = sanitize_text_field( wp_unslash( $_GET['aviso'] ) );
        if ( isset( $mensajes[ $aviso ] ) ) {
            echo '<div class="notice notice-' . esc_attr( $mensajes[ $aviso ][0] ) . ' is-dismissible"><p>' . esc_html( $mensajes[ $aviso ][1] ) . '</p></div>';
        }
    }
    ?>
    <h2><?php esc_html_e( 'Campos personalizados del producto', 'hanaq-bot' ); ?></h2>
    <p class="description" style="max-width:720px;">
        <?php esc_html_e( 'Define campos propios para tus productos sin necesidad de ACF. Aparecen en la edición del producto, se imprimen con un shortcode y el asistente los usa al recomendar.', 'hanaq-bot' ); ?>
    </p>

    <div style="display:flex;gap:28px;flex-wrap:wrap;align-items:flex-start;margin-top:16px;">

        <!-- Lista de campos -->
        <div style="flex:1 1 420px;min-width:420px;">
            <?php if ( ! empty( $campos ) ) : ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Etiqueta', 'hanaq-bot' ); ?></th>
                            <th><?php esc_html_e( 'Tipo', 'hanaq-bot' ); ?></th>
                            <th><?php esc_html_e( 'Shortcode', 'hanaq-bot' ); ?></th>
                            <th><?php esc_html_e( 'Estado', 'hanaq-bot' ); ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $campos as $clave => $campo ) : ?>
                            <tr>
                                <td>
                                    <strong><?php echo esc_html( $campo['etiqueta'] ); ?></strong>
                                    <?php if ( ! empty( $campo['sufijo'] ) ) : ?>
                                        <span class="description">(<?php echo esc_html( $campo['sufijo'] ); ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html( isset( $tipos[ $campo['tipo'] ] ) ? $tipos[ $campo['tipo'] ] : $campo['tipo'] ); ?></td>
                                <td><code>[hanaq_campo campo="<?php echo esc_attr( $clave ); ?>"]</code></td>
                                <td>
                                    <?php if ( ! empty( $campo['habilitado'] ) ) : ?>
                                        <span style="color:#16a34a;font-weight:600;">●</span> <?php esc_html_e( 'Activo', 'hanaq-bot' ); ?>
                                    <?php else : ?>
                                        <span style="color:#9ca3af;">●</span> <?php esc_html_e( 'Inactivo', 'hanaq-bot' ); ?>
                                    <?php endif; ?>
                                </td>
                                <td style="white-space:nowrap;">
                                    <form method="post" action="<?php echo $action; ?>" style="display:inline;">
                                        <?php wp_nonce_field( 'hanaqbot_campos' ); ?>
                                        <input type="hidden" name="action" value="hanaqbot_guardar_campos">
                                        <input type="hidden" name="hanaqbot_toggle_campo" value="<?php echo esc_attr( $clave ); ?>">
                                        <button type="submit" class="button button-small"><?php echo ! empty( $campo['habilitado'] ) ? esc_html__( 'Desactivar', 'hanaq-bot' ) : esc_html__( 'Activar', 'hanaq-bot' ); ?></button>
                                    </form>
                                    <form method="post" action="<?php echo $action; ?>" style="display:inline;" onsubmit="return confirm('¿Eliminar este campo? Los datos ya guardados en los productos no se borran, pero dejarán de mostrarse.');">
                                        <?php wp_nonce_field( 'hanaqbot_campos' ); ?>
                                        <input type="hidden" name="action" value="hanaqbot_guardar_campos">
                                        <input type="hidden" name="hanaqbot_eliminar_campo" value="<?php echo esc_attr( $clave ); ?>">
                                        <button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Eliminar', 'hanaq-bot' ); ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else : ?>
                <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:24px;color:#6b7280;">
                    <?php esc_html_e( 'Todavía no hay campos. Crea el primero con el formulario de la derecha (por ejemplo: Duración, Modalidad, Garantía, Marca...).', 'hanaq-bot' ); ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Formulario nuevo campo -->
        <div style="flex:0 0 340px;background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:20px;">
            <h3 style="margin-top:0;"><?php esc_html_e( 'Agregar / editar campo', 'hanaq-bot' ); ?></h3>
            <form method="post" action="<?php echo $action; ?>">
                <?php wp_nonce_field( 'hanaqbot_campos' ); ?>
                <input type="hidden" name="action" value="hanaqbot_guardar_campos">

                <p>
                    <label><strong><?php esc_html_e( 'Etiqueta', 'hanaq-bot' ); ?></strong></label><br>
                    <input type="text" name="campo_etiqueta" class="widefat" placeholder="<?php esc_attr_e( 'Ej. Duración', 'hanaq-bot' ); ?>" required>
                </p>
                <p>
                    <label><strong><?php esc_html_e( 'Clave', 'hanaq-bot' ); ?></strong> <span class="description"><?php esc_html_e( '(opcional)', 'hanaq-bot' ); ?></span></label><br>
                    <input type="text" name="campo_clave" class="widefat" placeholder="<?php esc_attr_e( 'Se genera de la etiqueta', 'hanaq-bot' ); ?>">
                    <span class="description"><?php esc_html_e( 'Si editas un campo existente, usa su misma clave.', 'hanaq-bot' ); ?></span>
                </p>
                <p>
                    <label><strong><?php esc_html_e( 'Tipo', 'hanaq-bot' ); ?></strong></label><br>
                    <select name="campo_tipo" class="widefat" id="hanaqbot_tipo_select">
                        <?php foreach ( $tipos as $val => $txt ) : ?>
                            <option value="<?php echo esc_attr( $val ); ?>"><?php echo esc_html( $txt ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p id="hanaqbot_opciones_wrap" style="display:none;">
                    <label><strong><?php esc_html_e( 'Opciones', 'hanaq-bot' ); ?></strong> <span class="description"><?php esc_html_e( '(una por línea)', 'hanaq-bot' ); ?></span></label><br>
                    <textarea name="campo_opciones" rows="3" class="widefat" placeholder="En línea&#10;Presencial&#10;Híbrida"></textarea>
                </p>
                <p>
                    <label><strong><?php esc_html_e( 'Sufijo', 'hanaq-bot' ); ?></strong> <span class="description"><?php esc_html_e( '(opcional)', 'hanaq-bot' ); ?></span></label><br>
                    <input type="text" name="campo_sufijo" class="widefat" placeholder="<?php esc_attr_e( 'Ej. meses', 'hanaq-bot' ); ?>">
                </p>
                <?php submit_button( __( 'Guardar campo', 'hanaq-bot' ) ); ?>
            </form>
        </div>
    </div>

    <script>
    (function(){
        var sel = document.getElementById('hanaqbot_tipo_select');
        var wrap = document.getElementById('hanaqbot_opciones_wrap');
        if (!sel || !wrap) return;
        function toggle(){ wrap.style.display = (sel.value === 'select') ? 'block' : 'none'; }
        sel.addEventListener('change', toggle);
        toggle();
    })();
    </script>
    <?php
}
