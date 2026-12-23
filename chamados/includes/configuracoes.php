<?php
/**
 * Configurações: Suporte → Configurações.
 *
 * O ID do Forminator muda de um site para o outro, e os nomes dos campos
 * mudam de um formulário para o outro. Por isso o formulário é escolhido aqui
 * e os campos são ligados por tipo e rótulo, com ajuste manual.
 *
 * @package Chamados
 */

defined( 'ABSPATH' ) || exit;

/* Leitura -------------------------------------------------------------------- */

/** @return string Permissão para atender e configurar. */
function chamados_capacidade() {
	return (string) apply_filters( 'chamados_capacidade', class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options' );
}

/**
 * Indica se o ID é de um formulário do Forminator publicado neste site.
 *
 * @param int $id ID do formulário.
 * @return bool
 */
function chamados_form_publicado( $id ) {
	return $id > 0 && 'forminator_forms' === get_post_type( $id ) && 'publish' === get_post_status( $id );
}

/** @return int Formulário ligado aos chamados, ou 0 quando não há ou não está publicado. */
function chamados_form_id() {
	$id = absint( get_option( 'chamados_form_id', 0 ) );

	return chamados_form_publicado( $id ) ? $id : 0;
}

/**
 * Dados do chamado que podem vir do formulário.
 *
 * @return array<string,string> dado => rótulo.
 */
function chamados_campos_rotulos() {
	return array(
		'email'     => __( 'E-mail do cliente (obrigatório)', 'chamados' ),
		'nome'      => __( 'Nome', 'chamados' ),
		'motivo'    => __( 'Motivo ou assunto', 'chamados' ),
		'texto'     => __( 'Mensagem', 'chamados' ),
		'pedido'    => __( 'Número do pedido', 'chamados' ),
		'devolucao' => __( 'Motivo da devolução', 'chamados' ),
		'fotos'     => __( 'Fotos', 'chamados' ),
	);
}

/**
 * Campos de um formulário do Forminator.
 *
 * @param int $form_id Formulário.
 * @return array<string,array{tipo:string,rotulo:string}> campo => dados.
 */
function chamados_form_campos( $form_id ) {
	$campos  = array();
	$modelos = $form_id && class_exists( 'Forminator_API' ) ? Forminator_API::get_form_fields( $form_id ) : array();
	foreach ( is_wp_error( $modelos ) ? array() : (array) $modelos as $modelo ) {
		$campos[ (string) $modelo->slug ] = array(
			'tipo'   => (string) $modelo->type,
			'rotulo' => wp_strip_all_tags( (string) $modelo->field_label ),
		);
	}

	return $campos;
}

/**
 * Liga os dados aos campos pelo tipo e, no texto livre, pelo rótulo.
 *
 * @param array $campos Saída de chamados_form_campos().
 * @return array<string,string> dado => campo.
 */
function chamados_campos_detectar( $campos ) {
	$regras = array(
		'email'     => array( array( 'email' ), '' ),
		'nome'      => array( array( 'name' ), '' ),
		'devolucao' => array( array( 'text', 'textarea' ), '/devolu/iu' ),
		'pedido'    => array( array( 'text', 'number' ), '/pedido|compra/iu' ),
		'motivo'    => array( array( 'select', 'radio' ), '' ),
		'texto'     => array( array( 'textarea' ), '' ),
		'fotos'     => array( array( 'upload' ), '' ),
	);
	$mapa   = array();
	foreach ( $regras as $dado => $regra ) {
		foreach ( $campos as $campo => $info ) {
			if ( in_array( $info['tipo'], $regra[0], true ) && ! in_array( $campo, $mapa, true ) && ( ! $regra[1] || preg_match( $regra[1], $info['rotulo'] ) ) ) {
				$mapa[ $dado ] = $campo;
				break;
			}
		}
	}
	// Um só campo de mensagem que cita devolução é a mensagem.
	if ( empty( $mapa['texto'] ) && ! empty( $mapa['devolucao'] ) && 'textarea' === $campos[ $mapa['devolucao'] ]['tipo'] ) {
		$mapa['texto'] = $mapa['devolucao'];
		unset( $mapa['devolucao'] );
	}

	return $mapa;
}

/**
 * Mapa em uso.
 *
 * @return array<string,string> dado => campo do Forminator.
 */
function chamados_campos() {
	/**
	 * Mapa dado => campo do Forminator.
	 *
	 * @param array<string,string> $campos Mapa.
	 */
	return (array) apply_filters( 'chamados_campos', array_filter( (array) get_option( 'chamados_campos', array() ) ) );
}

/** @return string Página do formulário. A página do cliente usa o mesmo endereço, com `?atendimento=`. */
function chamados_pagina_url() {
	$id = absint( get_option( 'chamados_pagina_id', 0 ) );

	return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : home_url( '/' );
}

/** @return string Cor de quem não escolheu nenhuma: a dos e-mails da loja, ou cinza-escuro. */
function chamados_cor_padrao() {
	$cor = class_exists( 'WooCommerce' ) ? sanitize_hex_color( (string) get_option( 'woocommerce_email_base_color', '' ) ) : '';

	return $cor ? $cor : '#1f2937';
}

/** @return string Cor dos botões da página e dos e-mails, em hexadecimal. */
function chamados_cor() {
	$cor = sanitize_hex_color( (string) get_option( 'chamados_cor', '' ) );

	return $cor ? $cor : chamados_cor_padrao();
}

/**
 * Preto ou branco, o que contrasta mais com a cor (luminância da WCAG).
 *
 * @param string $cor Cor em hexadecimal.
 * @return string
 */
function chamados_cor_do_texto( $cor ) {
	$hex = ltrim( $cor, '#' );
	$hex = 3 === strlen( $hex ) ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex;
	$luz = 0;
	foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $peso ) {
		$canal = hexdec( substr( $hex, 2 * $i, 2 ) ) / 255;
		$luz  += $peso * ( $canal <= 0.04045 ? $canal / 12.92 : pow( ( $canal + 0.055 ) / 1.055, 2.4 ) );
	}

	return $luz > 0.179 ? '#000000' : '#ffffff';
}

/* Tela ----------------------------------------------------------------------- */

/** Endereço da tela. */
function chamados_config_url() {
	return admin_url( 'admin.php?page=chamados-configuracoes' );
}

/** Submenus de Suporte. */
function chamados_config_menu() {
	add_submenu_page( 'chamados', __( 'Suporte', 'chamados' ), __( 'Atendimentos', 'chamados' ), chamados_capacidade(), 'chamados', 'chamados_painel' );
	add_submenu_page( 'chamados', __( 'Configurações do suporte', 'chamados' ), __( 'Configurações', 'chamados' ), chamados_capacidade(), 'chamados-configuracoes', 'chamados_config_tela' );
}
add_action( 'admin_menu', 'chamados_config_menu', 11 );

/** Tela: formulário, campos, página, equipe, prazo e aparência. */
function chamados_config_tela() {
	$atual  = chamados_form_id();
	$forms  = post_type_exists( 'forminator_forms' ) ? get_posts( array( 'post_type' => 'forminator_forms', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) : array();
	$campos = chamados_form_campos( $atual );
	$mapa   = chamados_campos();

	echo '<div class="wrap"><h1>' . esc_html__( 'Configurações do suporte', 'chamados' ) . '</h1>';

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só leitura da mensagem de retorno.
	if ( isset( $_GET['salvo'] ) ) {
		echo '<div class="notice notice-success"><p>' . esc_html__( 'Configurações salvas. Faça um envio de teste no formulário.', 'chamados' ) . '</p></div>';
	}
	if ( ! $forms ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Nenhum formulário publicado no Forminator. Instale o Forminator e publique um formulário com campo de e-mail.', 'chamados' ) . '</p></div></div>';
		return;
	}
	if ( ! $atual ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Nenhum formulário ligado. Escolha um abaixo: sem isso, nenhum envio vira atendimento.', 'chamados' ) . '</p></div>';
	} elseif ( empty( $mapa['email'] ) || ! isset( $campos[ $mapa['email'] ] ) ) {
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Falta ligar o campo de e-mail. Sem ele, o envio não vira atendimento.', 'chamados' ) . '</p></div>';
	}
	?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="chamados_config_salvar">
		<?php wp_nonce_field( 'chamados_config_salvar' ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="chamados-form"><?php esc_html_e( 'Formulário', 'chamados' ); ?></label></th>
				<td>
					<select id="chamados-form" name="formulario" required>
						<option value=""><?php esc_html_e( 'Escolha um formulário', 'chamados' ); ?></option>
						<?php foreach ( $forms as $form ) : ?>
							<?php $nome = function_exists( 'forminator_get_form_name' ) ? (string) forminator_get_form_name( $form->ID ) : ''; ?>
							<option value="<?php echo esc_attr( $form->ID ); ?>" <?php selected( $atual, $form->ID ); ?>><?php echo esc_html( ( $nome ? $nome : $form->post_title ) . ' [forminator_form id="' . $form->ID . '"]' ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Só aparecem os publicados. Ao trocar, os campos são ligados sozinhos e só os envios feitos dali em diante viram atendimento.', 'chamados' ); ?></p>
				</td>
			</tr>
			<?php if ( $atual ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Campos', 'chamados' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Campos do formulário', 'chamados' ); ?></legend>
							<?php foreach ( chamados_campos_rotulos() as $dado => $rotulo ) : ?>
								<p>
									<label for="chamados-campo-<?php echo esc_attr( $dado ); ?>"><?php echo esc_html( $rotulo ); ?></label><br>
									<select id="chamados-campo-<?php echo esc_attr( $dado ); ?>" name="campos[<?php echo esc_attr( $dado ); ?>]">
										<option value=""><?php esc_html_e( 'Não usar', 'chamados' ); ?></option>
										<?php foreach ( $campos as $campo => $info ) : ?>
											<option value="<?php echo esc_attr( $campo ); ?>" <?php selected( isset( $mapa[ $dado ] ) ? $mapa[ $dado ] : '', $campo ); ?>><?php echo esc_html( ( $info['rotulo'] ? $info['rotulo'] : $info['tipo'] ) . ' (' . $campo . ')' ); ?></option>
										<?php endforeach; ?>
									</select>
								</p>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
			<?php endif; ?>
			<tr>
				<th scope="row"><label for="chamados-pagina"><?php esc_html_e( 'Página do formulário', 'chamados' ); ?></label></th>
				<td>
					<?php
					wp_dropdown_pages(
						array(
							'id'                => 'chamados-pagina',
							'name'              => 'pagina',
							'selected'          => absint( get_option( 'chamados_pagina_id', 0 ) ),
							'show_option_none'  => esc_html__( 'Página inicial', 'chamados' ),
							'option_none_value' => '0',
						)
					);
					?>
					<p class="description">
						<?php esc_html_e( 'Onde o formulário está. O cliente acompanha o atendimento neste endereço:', 'chamados' ); ?>
						<a href="<?php echo esc_url( chamados_url() ); ?>" target="_blank" rel="noopener"><?php echo esc_html( chamados_url() ); ?></a>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="chamados-equipe"><?php esc_html_e( 'E-mail da equipe', 'chamados' ); ?></label></th>
				<td>
					<input type="email" class="regular-text" id="chamados-equipe" name="equipe" required value="<?php echo esc_attr( chamados_equipe_email() ); ?>">
					<p class="description"><?php esc_html_e( 'Recebe o aviso de cada atendimento novo, de cada resposta do cliente e o resumo de prazos.', 'chamados' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="chamados-dias"><?php esc_html_e( 'Prazo de resposta', 'chamados' ); ?></label></th>
				<td>
					<input type="number" class="small-text" id="chamados-dias" name="dias" min="1" max="5" required value="<?php echo esc_attr( chamados_dias() ); ?>"> <?php esc_html_e( 'dias úteis', 'chamados' ); ?>
					<p class="description"><?php esc_html_e( 'O cliente vê a data. O prazo nunca passa de 5 dias corridos, o limite do Decreto 7.962/2013 para lojas virtuais.', 'chamados' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="chamados-prefixo"><?php esc_html_e( 'Início do protocolo', 'chamados' ); ?></label></th>
				<td>
					<input type="text" class="small-text" id="chamados-prefixo" name="prefixo" required minlength="2" maxlength="4" pattern="[A-Za-z]{2,4}" value="<?php echo esc_attr( chamados_prefixo() ); ?>">
					<p class="description"><?php esc_html_e( 'De 2 a 4 letras. Os protocolos antigos continuam valendo.', 'chamados' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="chamados-cor"><?php esc_html_e( 'Cor dos botões', 'chamados' ); ?></label></th>
				<td>
					<input type="color" id="chamados-cor" name="cor" value="<?php echo esc_attr( chamados_cor() ); ?>">
					<p class="description"><?php esc_html_e( 'Na página do cliente e nos e-mails. O texto do botão fica preto ou branco, o que der mais leitura.', 'chamados' ); ?></p>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Salvar', 'chamados' ) ); ?>
	</form>
	<?php if ( $atual && current_user_can( 'manage_options' ) ) : ?>
		<p>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=forminator-entries&form_type=forminator_forms&form_id=' . $atual ) ); ?>"><?php esc_html_e( 'Ver os envios', 'chamados' ); ?></a>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=forminator-cform-wizard&id=' . $atual ) ); ?>"><?php esc_html_e( 'Editar o formulário', 'chamados' ); ?></a>
		</p>
	<?php endif; ?>
	</div>
	<?php
}

/** Salva a tela. Confere tudo antes de gravar qualquer coisa. */
function chamados_config_salvar() {
	if ( ! current_user_can( chamados_capacidade() ) ) {
		wp_die( esc_html__( 'Acesso negado.', 'chamados' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'chamados_config_salvar' );

	$ler     = static function ( $nome ) {
		return isset( $_POST[ $nome ] ) && is_string( $_POST[ $nome ] ) ? sanitize_text_field( wp_unslash( $_POST[ $nome ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- conferido acima.
	};
	$id      = absint( $ler( 'formulario' ) );
	$pagina  = absint( $ler( 'pagina' ) );
	$equipe  = sanitize_email( $ler( 'equipe' ) );
	$prefixo = strtoupper( $ler( 'prefixo' ) );
	$cor     = sanitize_hex_color( $ler( 'cor' ) );
	$erro    = '';
	if ( ! chamados_form_publicado( $id ) ) {
		$erro = __( 'Este formulário não existe ou não está publicado. Nada foi alterado.', 'chamados' );
	} elseif ( ! is_email( $equipe ) ) {
		$erro = __( 'O e-mail da equipe não é válido. Nada foi alterado.', 'chamados' );
	} elseif ( ! preg_match( '/^[A-Z]{2,4}$/', $prefixo ) ) {
		$erro = __( 'O início do protocolo precisa ter de 2 a 4 letras, sem acento. Nada foi alterado.', 'chamados' );
	}
	if ( $erro ) {
		wp_die( esc_html( $erro ), '', array( 'response' => 400, 'back_link' => true ) );
	}

	$campos = chamados_form_campos( $id );
	if ( absint( get_option( 'chamados_form_id', 0 ) ) !== $id ) {
		$mapa = chamados_campos_detectar( $campos );
		update_option( 'chamados_form_id', $id );
		// Envios antigos do formulário novo a equipe já recebeu por outro meio: não viram chamado.
		update_option( 'chamados_desde', current_time( 'mysql' ), false );
	} else {
		$enviado = isset( $_POST['campos'] ) && is_array( $_POST['campos'] ) ? map_deep( wp_unslash( $_POST['campos'] ), 'sanitize_text_field' ) : array();
		$mapa    = array();
		foreach ( array_keys( chamados_campos_rotulos() ) as $dado ) {
			if ( isset( $enviado[ $dado ] ) && is_string( $enviado[ $dado ] ) && isset( $campos[ $enviado[ $dado ] ] ) ) {
				$mapa[ $dado ] = $enviado[ $dado ];
			}
		}
	}
	chamados_proteger_fotos_antigas();
	update_option( 'chamados_campos', $mapa );
	update_option( 'chamados_pagina_id', $pagina );
	update_option( 'chamados_equipe_email', $equipe );
	update_option( 'chamados_dias', min( 5, max( 1, absint( $ler( 'dias' ) ) ) ) );
	update_option( 'chamados_prefixo', $prefixo );
	// Igual ao padrão fica vazio, para seguir a cor da loja quando ela mudar.
	update_option( 'chamados_cor', $cor && strtolower( $cor ) !== strtolower( chamados_cor_padrao() ) ? $cor : '' );

	wp_safe_redirect( chamados_config_url() . '&salvo=1' );
	exit;
}
add_action( 'admin_post_chamados_config_salvar', 'chamados_config_salvar' );
