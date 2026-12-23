<?php
/**
 * Liga o formulário escolhido do Forminator ao atendimento.
 *
 * O chamado nasce no filtro da mensagem de sucesso, que roda depois de o
 * Forminator gravar as respostas e enviar os avisos dele. No gancho anterior
 * (`..._before_set_fields`) as respostas ainda não foram gravadas: um erro ali
 * perderia a reclamação. Por isso ele só anota qual é o envio.
 *
 * Conferido no código do Forminator 1.59.0.
 *
 * @package Chamados
 */

defined( 'ABSPATH' ) || exit;

/**
 * Dados do chamado a partir das respostas gravadas.
 *
 * @param array $respostas campo => valor.
 * @param array $campos    Mapa de chamados_campos().
 * @return array
 */
function chamados_mapear( $respostas, $campos ) {
	$ler = static function ( $dado ) use ( $respostas, $campos ) {
		$valor = isset( $campos[ $dado ], $respostas[ $campos[ $dado ] ] ) ? $respostas[ $campos[ $dado ] ] : '';
		$valor = is_array( $valor ) ? implode( ' ', array_filter( $valor, 'is_scalar' ) ) : (string) $valor;

		// O Forminator grava escapado ("&amp;"); aqui guardamos o texto puro, e cada tela escapa.
		return html_entity_decode( $valor, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	};

	$texto     = sanitize_textarea_field( $ler( 'texto' ) );
	$devolucao = sanitize_text_field( $ler( 'devolucao' ) );
	$enviadas  = isset( $campos['fotos'], $respostas[ $campos['fotos'] ]['file']['file_path'] ) ? $respostas[ $campos['fotos'] ]['file'] : array( 'file_path' => array() );

	return array(
		'pedido' => sanitize_text_field( $ler( 'pedido' ) ),
		'nome'   => sanitize_text_field( $ler( 'nome' ) ),
		'email'  => sanitize_email( $ler( 'email' ) ),
		'motivo' => sanitize_text_field( $ler( 'motivo' ) ),
		'texto'  => $devolucao ? __( 'Motivo da devolução:', 'chamados' ) . ' ' . $devolucao . "\n\n" . $texto : $texto,
		'fotos'  => array_filter( (array) $enviadas['file_path'] ),
		'anexos' => isset( $enviadas['attachment_id'] ) ? (array) $enviadas['attachment_id'] : array(),
	);
}

/**
 * Sorteia o nome da foto enviada pelo formulário. O arquivo fica numa pasta
 * pública e o nginx ignora `.htaccess`: com 128 bits de sorteio no nome, só
 * abre o endereço quem já o recebeu.
 *
 * @param string $nome  Nome escolhido pelo WordPress.
 * @param string $ext   Extensão.
 * @param string $pasta Pasta de destino.
 * @return string
 */
function chamados_sortear_nome( $nome, $ext, $pasta ) {
	$form = chamados_form_id();
	if ( ! $form || ! function_exists( 'forminator_get_upload_path' ) || preg_match( '/-[0-9a-f]{32}(-\d+)?(\.[^.]+)?$/', $nome ) ) {
		return $nome;
	}

	$pasta = untrailingslashit( wp_normalize_path( $pasta ) );
	$temp  = forminator_upload_root_temp();
	// phpcs:ignore WordPress.Security.NonceVerification.Missing -- só escolhe o nome; o Forminator confere o nonce.
	$nossa = untrailingslashit( forminator_get_upload_path( $form, 'uploads' ) ) === $pasta || ( is_string( $temp ) && wp_normalize_path( $temp ) === $pasta && isset( $_POST['form_id'] ) && is_scalar( $_POST['form_id'] ) && absint( $_POST['form_id'] ) === $form );

	return $nossa ? preg_replace( '/(\.[^.]+)?$/', '-' . bin2hex( random_bytes( 16 ) ) . '$1', $nome, 1 ) : $nome;
}
add_filter( 'wp_unique_filename', 'chamados_sortear_nome', 10, 3 );

/**
 * Foto do formulário entra na biblioteca de mídia como privada. No padrão do
 * WordPress ela seria listada para qualquer visitante em `/wp-json/wp/v2/media`.
 *
 * @param array $dados Item que vai ser gravado.
 * @return array
 */
function chamados_anexo_privado( $dados ) {
	$form = 'inherit' === $dados['post_status'] && function_exists( 'forminator_get_upload_url' ) ? chamados_form_id() : 0;
	if ( $form && 0 === strpos( $dados['guid'], forminator_get_upload_url( $form, 'uploads' ) . '/' ) ) {
		$dados['post_status'] = 'private';
	}

	return $dados;
}
add_filter( 'wp_insert_attachment_data', 'chamados_anexo_privado' );

/** Torna privadas as fotos que o formulário recebeu antes de ser ligado ao plugin. Só muda a situação do item. */
function chamados_proteger_fotos_antigas() {
	global $wpdb;
	if ( ! chamados_form_id() || ! function_exists( 'forminator_get_upload_url' ) ) {
		return;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- podem ser milhares, e só a situação muda.
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = 'inherit' AND guid LIKE %s", $wpdb->esc_like( forminator_get_upload_url( chamados_form_id(), 'uploads' ) . '/' ) . '%' ) );
	foreach ( array_map( 'intval', $ids ) as $id ) {
		$wpdb->update( $wpdb->posts, array( 'post_status' => 'private' ), array( 'ID' => $id ) );
		clean_post_cache( $id );
	}
	// phpcs:enable
}

/**
 * Cria o chamado de um envio já gravado e põe os e-mails na fila. Nunca
 * lança erro: a falha é registrada e a equipe é avisada.
 *
 * @param int $entry_id Envio do Forminator.
 * @return array{id:int,novo:bool}
 */
function chamados_do_envio( $entry_id ) {
	try {
		$envio     = Forminator_API::get_entry( chamados_form_id(), $entry_id );
		$respostas = array();
		foreach ( is_wp_error( $envio ) ? array() : (array) $envio->meta_data as $campo => $meta ) {
			$respostas[ $campo ] = isset( $meta['value'] ) ? $meta['value'] : '';
		}

		$dados = chamados_mapear( $respostas, chamados_campos() );
		if ( ! is_email( $dados['email'] ) ) {
			throw new RuntimeException( 'envio sem e-mail válido' );
		}

		$chamado = chamados_criar( $dados + array( 'entry_id' => (int) $entry_id ) );
		if ( $chamado['novo'] ) {
			// Limite por destinatário e por IP: o formulário é aberto, e o e-mail digitado pode ser de outra pessoa.
			// Na rotina não há visitante, então só vale o do destinatário.
			if ( ! chamados_limite_excedido( 'recebido', 5, HOUR_IN_SECONDS, strtolower( $dados['email'] ) )
				&& ( wp_doing_cron() || ! chamados_limite_excedido( 'recebido-ip', 20, HOUR_IN_SECONDS ) ) ) {
				chamados_enfileirar( 'recebido', $chamado['id'] );
			}
			chamados_enfileirar( 'equipe', $chamado['id'] );
		}

		return $chamado;
	} catch ( \Throwable $erro ) {
		chamados_envio_falhou( (int) $entry_id, $erro->getMessage() );

		return array( 'id' => 0, 'novo' => false );
	}
}

/**
 * Registra a falha e avisa a equipe, uma vez por envio.
 *
 * @param int    $entry_id Envio.
 * @param string $motivo   Erro.
 */
function chamados_envio_falhou( $entry_id, $motivo ) {
	$avisados = (array) get_option( 'chamados_envios_falhos', array() );
	if ( in_array( $entry_id, $avisados, true ) ) {
		return;
	}
	$avisados[] = $entry_id;
	update_option( 'chamados_envios_falhos', array_slice( $avisados, -100 ), false );

	/* translators: 1: número do envio. 2: erro. */
	chamados_falha( sprintf( __( 'O envio nº %1$d do formulário não virou atendimento: %2$s', 'chamados' ), $entry_id, $motivo ) );
	wp_mail(
		chamados_equipe_email(),
		/* translators: %d: número do envio. */
		sprintf( __( 'Atenção: envio nº %d do suporte sem protocolo', 'chamados' ), $entry_id ),
		__( 'Um cliente enviou o formulário de suporte, mas o atendimento não foi criado. As respostas estão gravadas no Forminator. Responda por lá:', 'chamados' ) . "\n" . admin_url( 'admin.php?page=forminator-entries&form_type=forminator_forms&form_id=' . chamados_form_id() )
	);
}

/**
 * Envio em andamento nesta requisição e o chamado dele.
 *
 * @param array|null $novo Valor novo, ou null para só ler.
 * @return array{entry_id:int,chamado:array|null}
 */
function chamados_envio_atual( $novo = null ) {
	static $atual = array( 'entry_id' => 0, 'chamado' => null );
	if ( null !== $novo ) {
		$atual = $novo;
	}

	return $atual;
}

/**
 * Antes de o Forminator gravar as respostas: só anota.
 *
 * @param object $envio   Forminator_Form_Entry_Model.
 * @param int    $form_id Formulário.
 */
function chamados_anotar_envio( $envio, $form_id ) {
	if ( $form_id && (int) $form_id === chamados_form_id() && ! empty( $envio->entry_id ) && 'active' === $envio->status ) {
		chamados_envio_atual( array( 'entry_id' => (int) $envio->entry_id, 'chamado' => null ) );
	}
}
add_action( 'forminator_custom_form_submit_before_set_fields', 'chamados_anotar_envio', 10, 2 );

/**
 * Chamado do envio desta requisição, criado uma vez.
 *
 * @return array{id:int,novo:bool}
 */
function chamados_chamado_atual() {
	$atual = chamados_envio_atual();
	if ( ! $atual['entry_id'] ) {
		return array( 'id' => 0, 'novo' => false );
	}
	if ( null === $atual['chamado'] ) {
		$atual['chamado'] = chamados_do_envio( $atual['entry_id'] );
		chamados_envio_atual( $atual );
	}

	return $atual['chamado'];
}

// Garante o chamado quando o filtro da mensagem não rodou.
add_action( 'forminator_after_handle_form', 'chamados_chamado_atual', 10, 0 );

/**
 * Mensagem de sucesso com o protocolo.
 *
 * @param string $mensagem   Mensagem do Forminator.
 * @param object $formulario Forminator_Form_Model.
 * @return string
 */
function chamados_mensagem_de_sucesso( $mensagem, $formulario ) {
	if ( empty( $formulario->id ) || (int) $formulario->id !== chamados_form_id() ) {
		return $mensagem;
	}
	$chamado = chamados_chamado_atual();
	if ( ! $chamado['id'] ) {
		return $mensagem;
	}

	$mensagens = chamados_mensagens( $chamado['id'] );
	$fotos     = $mensagens ? count( chamados_fotos( $mensagens[0]->ID ) ) : 0;
	$prazo     = (int) get_post_meta( $chamado['id'], '_prazo', true );

	$html  = '<div class="chamados-protocolo"><p>' . esc_html__( 'Recebemos seu atendimento. Protocolo:', 'chamados' ) . ' <strong>' . esc_html( get_the_title( $chamado['id'] ) ) . '</strong></p><p>';
	$html .= esc_html( sprintf( /* translators: %d: quantidade de fotos. */ __( 'Fotos recebidas: %d.', 'chamados' ), $fotos ) ) . ' ';
	$html .= $prazo ? esc_html( sprintf( /* translators: %s: data. */ __( 'Você terá resposta até %s.', 'chamados' ), wp_date( 'd/m/Y', $prazo ) ) ) . ' ' : '';
	$html .= esc_html__( 'Enviamos uma cópia para o seu e-mail. Confira também a caixa de spam.', 'chamados' ) . '</p>';

	// Quem acabou de criar o chamado já entra nele; num envio repetido, só pelo e-mail.
	if ( $chamado['novo'] && chamados_entrar( $chamado['id'] ) ) {
		$html .= '<p><a href="' . esc_url( chamados_url() ) . '">' . esc_html__( 'Acompanhar atendimento', 'chamados' ) . '</a></p>';
	}

	return $html . '</div>';
}
add_filter( 'forminator_custom_form_thankyou_message', 'chamados_mensagem_de_sucesso', 20, 2 );

/**
 * O protocolo fica na tela: o Forminator some com a mensagem de sucesso em 5 s
 * (estilo inline do jQuery, por isso o !important).
 *
 * @param int $form_id Formulário.
 */
function chamados_estilo_do_protocolo( $form_id ) {
	if ( $form_id && (int) $form_id === chamados_form_id() ) {
		echo '<style>.forminator-response-message:has(.chamados-protocolo){display:block!important;opacity:1!important}</style>';
	}
}
add_action( 'forminator_after_form_render', 'chamados_estilo_do_protocolo' );

/* Rotina de hora em hora ----------------------------------------------------- */

/** Agenda a rotina e marca desde quando os envios viram atendimento. */
function chamados_agendar() {
	// Envios anteriores a esta versão a equipe já recebeu por e-mail: não viram chamado.
	add_option( 'chamados_desde', current_time( 'mysql' ), '', false );
	if ( ! wp_next_scheduled( 'chamados_rotina' ) ) {
		wp_schedule_event( time() + 300, 'hourly', 'chamados_rotina' );
	}
}
add_action( 'init', 'chamados_agendar', 20 );

/**
 * Envios do formulário numa situação, desde uma data (horário do site). Os
 * dos últimos 10 minutos ficam de fora: podem estar sendo gravados agora.
 *
 * @param string $situacao active ou spam.
 * @param string $desde    Data MySQL.
 * @return int[]
 */
function chamados_envios( $situacao, $desde ) {
	global $wpdb;
	if ( ! class_exists( 'Forminator_API' ) || ! chamados_form_id() ) {
		return array();
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT entry_id FROM {$wpdb->prefix}frmt_form_entry WHERE form_id = %d AND status = %s AND date_created >= %s AND date_created <= %s ORDER BY entry_id LIMIT 500", chamados_form_id(), $situacao, $desde, wp_date( 'Y-m-d H:i:s', time() - 600 ) ) ) );
}

/** Envio gravado sem chamado ganha o seu; de manhã, sai o resumo da equipe. */
function chamados_rotina() {
	$desde = max( (string) get_option( 'chamados_desde', current_time( 'mysql' ) ), wp_date( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) );
	foreach ( chamados_envios( 'active', $desde ) as $entry_id ) {
		if ( ! chamados_por_envio( $entry_id ) ) {
			chamados_do_envio( $entry_id );
		}
	}

	$hoje = wp_date( 'Y-m-d' );
	if ( (int) wp_date( 'G' ) >= 8 && (int) wp_date( 'N' ) < 6 && get_option( 'chamados_resumo' ) !== $hoje ) {
		update_option( 'chamados_resumo', $hoje, false );
		$resumo = chamados_resumo();
		if ( $resumo['chamados'] || $resumo['spam'] ) {
			chamados_enfileirar( 'prazos', 0 );
		}
	}
}
add_action( 'chamados_rotina', 'chamados_rotina' );

/**
 * Chamados vencidos ou que vencem hoje, e envios marcados como spam desde o
 * último resumo (24 horas; 72 na segunda-feira).
 *
 * @return array{chamados:int[],spam:int}
 */
function chamados_resumo() {
	return array(
		'chamados' => get_posts(
			array(
				'post_type'      => CHAMADOS_TIPO,
				'post_status'    => array( 'chamado-recebido', 'chamado-andamento' ),
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'meta_key'       => '_prazo', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'        => 'meta_value_num',
				'order'          => 'ASC',
				'meta_query'     => array( array( 'key' => '_prazo', 'value' => ( new DateTimeImmutable( 'today 23:59:59', wp_timezone() ) )->getTimestamp(), 'compare' => '<=', 'type' => 'NUMERIC' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		),
		'spam'     => count( chamados_envios( 'spam', wp_date( 'Y-m-d H:i:s', time() - ( '1' === wp_date( 'N' ) ? 3 : 1 ) * DAY_IN_SECONDS ) ) ),
	);
}
