<?php
/**
 * Semente do WordPress local: um formulário do Forminator com os sete dados do
 * chamado, a página dele (/semente-chamados/, que marca o fim da subida) e a
 * captura dos e-mails na opção `chamados_local_emails`. Dados fictícios.
 *
 * @package Chamados
 */

defined( 'ABSPATH' ) || exit;

wp_mkdir_p( WPMU_PLUGIN_DIR );
file_put_contents(
	WPMU_PLUGIN_DIR . '/captura-de-emails.php',
	'<?php add_filter( "pre_wp_mail", static function ( $nulo, $e ) { $l = (array) get_option( "chamados_local_emails", array() ); $l[] = $e; update_option( "chamados_local_emails", $l, false ); return ! get_option( "chamados_local_email_quebrado" ); }, 10, 2 );'
);

if ( ! get_option( 'chamados_semente' ) ) {
	$campo = static function ( $id, $tipo, $rotulo, $extra = array() ) {
		return array(
			'wrapper_id' => 'wrapper-' . $id,
			'fields'     => array( array( 'element_id' => $id, 'type' => $tipo, 'cols' => 12, 'required' => 'false', 'field_label' => $rotulo ) + $extra ),
		);
	};
	$form  = Forminator_API::add_form(
		'Suporte',
		array(
			$campo( 'text-1', 'text', 'Número do pedido', array( 'input_type' => 'line' ) ),
			$campo( 'name-1', 'name', 'Nome' ),
			$campo( 'email-1', 'email', 'E-mail' ),
			$campo( 'select-1', 'select', 'Motivo do contato', array( 'value_type' => 'single', 'options' => array( array( 'label' => 'Dúvida', 'value' => 'one' ), array( 'label' => 'Devolução', 'value' => 'two' ) ) ) ),
			$campo( 'text-2', 'text', 'Motivo da devolução', array( 'input_type' => 'line' ) ),
			$campo( 'textarea-1', 'textarea', 'Mensagem', array( 'input_type' => 'paragraph' ) ),
			$campo( 'upload-1', 'upload', 'Fotos', array( 'file-type' => 'multiple', 'filetypes' => array( 'jpg', 'jpeg', 'png' ), 'upload-limit' => 8, 'filesize' => 'MB', 'use_library' => true ) ),
		),
		array( 'formName' => 'Suporte', 'enable-ajax' => 'true', 'validation' => 'on_submit', 'submission-behaviour' => 'behaviour-thankyou', 'thankyou-message' => 'Solicitação recebida.', 'store_submissions' => true, 'form-type' => 'default', 'fields-style' => 'open', 'form-style' => 'default', 'submitData' => array( 'custom-submit-text' => 'Enviar' ) )
	);
	if ( is_wp_error( $form ) ) {
		throw new RuntimeException( $form->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	update_option( 'permalink_structure', '/%postname%/' );
	update_option( 'timezone_string', 'America/Sao_Paulo' );
	update_option( 'chamados_semente', (int) $form, false );
	wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Suporte', 'post_name' => 'semente-chamados', 'post_content' => '[forminator_form id="' . (int) $form . '"]' ) );
	flush_rewrite_rules();
}
