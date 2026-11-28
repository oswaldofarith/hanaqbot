<?php
/**
 * Módulo de captación de leads.
 *
 * - Crea y mantiene la tabla {prefix}hanaqbot_leads.
 * - Inserta leads detectados por la IA (etiqueta [LEAD]...[/LEAD]).
 * - Renderiza el listado en el panel y permite exportar a CSV.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Nombre completo de la tabla de leads (con prefijo de la instalación).
 */
function hanaqbot_leads_table_name() {
    global $wpdb;
    return $wpdb->prefix . HANAQBOT_LEADS_TABLE;
}

/**
 * Crea la tabla de leads. Se llama en la activación y, de forma defensiva,
 * la primera vez que se intenta insertar un lead.
 */
function hanaqbot_crear_tabla_leads() {
    global $wpdb;

    $tabla   = hanaqbot_leads_table_name();
    $charset = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE {$tabla} (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        nombre VARCHAR(191) NOT NULL DEFAULT '',
        email VARCHAR(191) NOT NULL DEFAULT '',
        telefono VARCHAR(60) NOT NULL DEFAULT '',
        mensaje TEXT NULL,
        origen_url VARCHAR(255) NOT NULL DEFAULT '',
        creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY  (id),
        KEY creado_en (creado_en)
    ) {$charset};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}

/**
 * Inserta un lead en la base de datos.
 *
 * @param array $datos nombre, email, telefono, mensaje, origen_url
 * @return int|false ID insertado o false en error.
 */
function hanaqbot_guardar_lead( $datos ) {
    global $wpdb;

    $tabla = hanaqbot_leads_table_name();

    // Crear la tabla al vuelo si por alguna razón no existe.
    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabla ) ) !== $tabla ) {
        hanaqbot_crear_tabla_leads();
    }

    $insert = $wpdb->insert(
        $tabla,
        array(
            'nombre'     => isset( $datos['nombre'] ) ? substr( sanitize_text_field( $datos['nombre'] ), 0, 191 ) : '',
            'email'      => isset( $datos['email'] ) ? substr( sanitize_email( $datos['email'] ), 0, 191 ) : '',
            'telefono'   => isset( $datos['telefono'] ) ? substr( sanitize_text_field( $datos['telefono'] ), 0, 60 ) : '',
            'mensaje'    => isset( $datos['mensaje'] ) ? sanitize_textarea_field( $datos['mensaje'] ) : '',
            'origen_url' => isset( $datos['origen_url'] ) ? esc_url_raw( $datos['origen_url'] ) : '',
            'creado_en'  => current_time( 'mysql' ),
        ),
        array( '%s', '%s', '%s', '%s', '%s', '%s' )
    );

    return $insert ? (int) $wpdb->insert_id : false;
}

/**
 * Devuelve los últimos leads.
 *
 * @param int $limite
 * @return array
 */
function hanaqbot_obtener_leads( $limite = 200 ) {
    global $wpdb;
    $tabla  = hanaqbot_leads_table_name();
    $limite = max( 1, (int) $limite );

    if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $tabla ) ) !== $tabla ) {
        return array();
    }

    return $wpdb->get_results(
        $wpdb->prepare( "SELECT * FROM {$tabla} ORDER BY creado_en DESC LIMIT %d", $limite )
    );
}

/**
 * Renderiza la pestaña "Leads" del panel.
 */
function hanaqbot_render_tab_leads() {
    $leads = hanaqbot_obtener_leads( 200 );
    $export_url = wp_nonce_url(
        admin_url( 'admin-post.php?action=hanaqbot_export_leads' ),
        'hanaqbot_export_leads'
    );
    ?>
    <h2><?php esc_html_e( 'Leads captados', 'hanaq-bot' ); ?></h2>
    <p class="description">
        <?php esc_html_e( 'Contactos que el asistente detectó durante las conversaciones. También se envían por correo al email configurado en la pestaña Comportamiento.', 'hanaq-bot' ); ?>
    </p>

    <?php if ( ! empty( $leads ) ) : ?>
        <p>
            <a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary">
                <?php esc_html_e( 'Exportar a CSV', 'hanaq-bot' ); ?>
            </a>
        </p>
        <table class="widefat striped" style="margin-top:12px;">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Fecha', 'hanaq-bot' ); ?></th>
                    <th><?php esc_html_e( 'Nombre', 'hanaq-bot' ); ?></th>
                    <th><?php esc_html_e( 'Correo', 'hanaq-bot' ); ?></th>
                    <th><?php esc_html_e( 'Teléfono', 'hanaq-bot' ); ?></th>
                    <th><?php esc_html_e( 'Origen', 'hanaq-bot' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $leads as $lead ) : ?>
                    <tr>
                        <td><?php echo esc_html( $lead->creado_en ); ?></td>
                        <td><?php echo esc_html( $lead->nombre ); ?></td>
                        <td>
                            <?php if ( $lead->email ) : ?>
                                <a href="mailto:<?php echo esc_attr( $lead->email ); ?>"><?php echo esc_html( $lead->email ); ?></a>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html( $lead->telefono ); ?></td>
                        <td>
                            <?php if ( $lead->origen_url ) : ?>
                                <a href="<?php echo esc_url( $lead->origen_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Ver página', 'hanaq-bot' ); ?></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php else : ?>
        <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:24px;margin-top:12px;text-align:center;color:#6b7280;">
            <?php esc_html_e( 'Aún no se han captado leads. Cuando un visitante entregue sus datos en el chat, aparecerán aquí.', 'hanaq-bot' ); ?>
        </div>
    <?php endif; ?>
    <?php
}

/**
 * Exportación de leads a CSV.
 */
add_action( 'admin_post_hanaqbot_export_leads', 'hanaqbot_export_leads_csv' );
function hanaqbot_export_leads_csv() {
    if ( ! current_user_can( HANAQBOT_CAP ) ) {
        wp_die( esc_html__( 'No tienes permiso para exportar leads.', 'hanaq-bot' ) );
    }
    check_admin_referer( 'hanaqbot_export_leads' );

    $leads = hanaqbot_obtener_leads( 5000 );

    nocache_headers();
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=hanaqbot-leads-' . date( 'Y-m-d' ) . '.csv' );

    $out = fopen( 'php://output', 'w' );
    // BOM para que Excel reconozca UTF-8.
    fprintf( $out, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) );
    fputcsv( $out, array( 'Fecha', 'Nombre', 'Correo', 'Teléfono', 'Mensaje', 'Origen' ) );

    foreach ( $leads as $lead ) {
        fputcsv( $out, array(
            $lead->creado_en,
            $lead->nombre,
            $lead->email,
            $lead->telefono,
            $lead->mensaje,
            $lead->origen_url,
        ) );
    }
    fclose( $out );
    exit;
}
