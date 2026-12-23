<?php
/**
 * E-mails do atendimento: fila, novas tentativas e envio.
 *
 * Com o WooCommerce, cada e-mail aparece em WooCommerce → Configurações →
 * E-mails (classe em `emails-classe.php`, carregada só quando o WC_Email
 * existe). Sem ele, o mesmo conteúdo sai por wp_mail().
 *
 * @package Chamados
 */

defined( 'ABSPATH' ) || exit;

const CHAMADOS_FILA = 'chamados_email';

/**
 * Tipos de e-mail do atendimento.
 *
 * @return array<string,array{titulo:string,descricao:string,equipe:bool,assunto:string,cabecalho:string}>
 */
function chamados_email_tipos() {
	return array(
		'recebido'  => array(
			'titulo'    => __( 'Atendimento: recebido', 'chamados' ),
			'descricao' => __( 'Enviado ao cliente na hora do envio do formulário, com protocolo, cópia e link.', 'chamados' ),
			'equipe'    => false,
			'assunto'   => __( 'Recebemos seu atendimento: {protocolo}', 'chamados' ),
			'cabecalho' => __( 'Recebemos seu atendimento', 'chamados' ),
		),
		'resposta'  => array(
			'titulo'    => __( 'Atendimento: nova resposta', 'chamados' ),
			'descricao' => __( 'Enviado ao cliente quando a equipe responde.', 'chamados' ),
			'equipe'    => false,
			'assunto'   => __( 'Nova resposta no seu atendimento {protocolo}', 'chamados' ),
			'cabecalho' => __( 'Respondemos seu atendimento', 'chamados' ),
		),
		'resolvido' => array(
			'titulo'    => __( 'Atendimento: resolvido', 'chamados' ),
			'descricao' => __( 'Enviado ao cliente quando a equipe encerra o atendimento.', 'chamados' ),
			'equipe'    => false,
			'assunto'   => __( 'Atendimento {protocolo} resolvido', 'chamados' ),
			'cabecalho' => __( 'Atendimento resolvido', 'chamados' ),
		),
		'link'      => array(
			'titulo'    => __( 'Atendimento: reenvio do link', 'chamados' ),
			'descricao' => __( 'Enviado ao cliente que pediu o link de acompanhamento de novo.', 'chamados' ),
			'equipe'    => false,
			'assunto'   => __( 'Link do seu atendimento {protocolo}', 'chamados' ),
			'cabecalho' => __( 'Acompanhe seu atendimento', 'chamados' ),
		),
		'equipe'    => array(
			'titulo'    => __( 'Atendimento: aviso à equipe', 'chamados' ),
			'descricao' => __( 'Enviado à equipe a cada atendimento novo ou resposta do cliente. O destinatário fica em Suporte → Configurações.', 'chamados' ),
			'equipe'    => true,
			'assunto'   => __( 'Cliente escreveu no atendimento {protocolo}', 'chamados' ),
			'cabecalho' => __( 'O cliente espera resposta', 'chamados' ),
		),
		'prazos'    => array(
			'titulo'    => __( 'Atendimento: resumo de prazos', 'chamados' ),
			'descricao' => __( 'Enviado à equipe de manhã, em dia útil, só quando há atendimento vencido ou vencendo hoje.', 'chamados' ),
			'equipe'    => true,
			'assunto'   => __( 'Atendimentos para responder hoje', 'chamados' ),
			'cabecalho' => __( 'Atendimentos para responder hoje', 'chamados' ),
		),
	);
}

/**
 * Põe um e-mail na fila do agendador do WooCommerce (ou na do WordPress).
 *
 * @param string $tipo      Tipo do e-mail.
 * @param int    $chamado   ID do chamado (0 no resumo).
 * @param int    $mensagem  ID da mensagem que motivou o e-mail.
 * @param int    $tentativa Tentativa atual, a partir de 1.
 */
function chamados_enfileirar( $tipo, $chamado, $mensagem = 0, $tentativa = 1 ) {
	$args    = array( (string) $tipo, (int) $chamado, (int) $mensagem, (int) $tentativa );
	$quando  = time() + 10 * MINUTE_IN_SECONDS * ( $tentativa - 1 );
	$na_fila = false;
	try {
		$na_fila = function_exists( 'as_schedule_single_action' )
			? as_schedule_single_action( $quando, CHAMADOS_FILA, $args, 'chamados' )
			: ( wp_next_scheduled( CHAMADOS_FILA, $args ) || wp_schedule_single_event( $quando, CHAMADOS_FILA, $args ) ); // O WP-Cron recusa evento igual a um que já espera.
	} catch ( \Throwable $erro ) {
		// O atendimento já está gravado: a fila com defeito não pode desfazer isso.
		chamados_falha( $erro->getMessage() );
	}

	if ( ! $na_fila ) {
		if ( $chamado ) {
			update_post_meta( $chamado, '_email_falhou', time() );
		}
		/* translators: %s: tipo do e-mail. */
		chamados_falha( sprintf( __( 'Um e-mail de atendimento (%s) não entrou na fila.', 'chamados' ), $tipo ) );
	}
}

/**
 * Envia um e-mail da fila; tenta 3 vezes e depois registra a falha.
 *
 * @param string $tipo      Tipo do e-mail.
 * @param int    $chamado   ID do chamado.
 * @param int    $mensagem  ID da mensagem.
 * @param int    $tentativa Tentativa atual.
 */
function chamados_enviar_da_fila( $tipo, $chamado = 0, $mensagem = 0, $tentativa = 1 ) {
	$enviado = false;
	try {
		if ( function_exists( 'WC' ) ) {
			$classe  = 'Chamados_Email_' . ucfirst( $tipo );
			$emails  = WC()->mailer()->get_emails();
			$enviado = isset( $emails[ $classe ] ) && $emails[ $classe ]->trigger( (int) $chamado, (int) $mensagem );
		} else {
			$enviado = chamados_enviar_sem_loja( $tipo, (int) $chamado, (int) $mensagem );
		}
	} catch ( \Throwable $erro ) {
		chamados_falha( $erro->getMessage() );
	}
	if ( $enviado ) {
		if ( $chamado && 'equipe' !== $tipo ) {
			delete_post_meta( $chamado, '_email_falhou' ); // Voltou a chegar: some o alerta do painel.
		}
		return;
	}
	if ( $tentativa < 3 ) {
		chamados_enfileirar( $tipo, $chamado, $mensagem, $tentativa + 1 );
		return;
	}

	/* translators: 1: tipo do e-mail. 2: protocolo. */
	chamados_falha( sprintf( __( 'O e-mail "%1$s" do atendimento %2$s não saiu em 3 tentativas.', 'chamados' ), $tipo, $chamado ? get_the_title( $chamado ) : '' ) );
	if ( $chamado ) {
		update_post_meta( $chamado, '_email_falhou', time() );
	}
}
add_action( CHAMADOS_FILA, 'chamados_enviar_da_fila', 10, 4 );

/**
 * Envia por wp_mail() num site sem WooCommerce, com o mesmo modelo.
 *
 * @param string $tipo     Tipo do e-mail.
 * @param int    $chamado  ID do chamado.
 * @param int    $mensagem ID da mensagem.
 * @return bool false quando vale tentar de novo.
 */
function chamados_enviar_sem_loja( $tipo, $chamado, $mensagem ) {
	$dados = chamados_email_tipos()[ $tipo ];
	$para  = $dados['equipe'] ? chamados_equipe_email() : (string) get_post_meta( $chamado, '_email', true );
	if ( ! $para ) {
		return true; // Anonimizado a pedido do titular.
	}

	// Variáveis do modelo. Sem o WooCommerce, os ganchos de cabeçalho e rodapé dele não imprimem nada.
	$conteudo           = chamados_email_conteudo( $tipo, $chamado, $mensagem );
	$email_heading      = $dados['cabecalho'];
	$additional_content = '';
	$email              = null;
	ob_start();
	include CHAMADOS_DIR . 'templates/emails/chamados.php';
	$corpo = (string) ob_get_clean();
	$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

	return wp_mail(
		$para,
		str_replace( '{protocolo}', $chamado ? get_the_title( $chamado ) : '', $dados['assunto'] ),
		'<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"></head><body style="margin:0;padding:24px;background:#f4f4f5;font-family:Arial,sans-serif;font-size:16px;line-height:1.5;color:#171717;"><div style="max-width:600px;margin:0 auto;padding:24px;background:#ffffff;"><h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;">' . esc_html( $email_heading ) . '</h1>' . $corpo . '<p style="margin:24px 0 0;font-size:13px;color:#595959;">' . esc_html( $site ) . '</p></div></body></html>',
		array( 'Content-Type: text/html; charset=UTF-8', 'Reply-To: ' . chamados_equipe_email() )
	);
}

/**
 * Registra os e-mails no WooCommerce.
 *
 * @param array $emails Classes de e-mail.
 * @return array
 */
function chamados_email_classes( $emails ) {
	if ( ! class_exists( 'WC_Email' ) ) {
		return $emails;
	}
	require_once __DIR__ . '/emails-classe.php';
	foreach ( array_keys( chamados_email_tipos() ) as $tipo ) {
		$classe            = 'Chamados_Email_' . ucfirst( $tipo );
		$emails[ $classe ] = new $classe();
	}

	return $emails;
}
add_filter( 'woocommerce_email_classes', 'chamados_email_classes' );

/**
 * Conteúdo de um e-mail: frases, dados, mensagem citada e botão. Tudo em
 * texto puro; os modelos escapam.
 *
 * @param string $tipo     Tipo.
 * @param int    $id       ID do chamado (0 = resumo ou prévia do WooCommerce).
 * @param int    $mensagem ID da mensagem citada.
 * @return array{frases:string[],dados:array<string,string>,citacao:string,botao:string,url:string}
 */
function chamados_email_conteudo( $tipo, $id, $mensagem = 0 ) {
	$vazio = array( 'frases' => array(), 'dados' => array(), 'citacao' => '', 'botao' => '', 'url' => '' );

	if ( 'prazos' === $tipo ) {
		$resumo = chamados_resumo();
		$dados  = array();
		foreach ( $resumo['chamados'] as $chamado ) {
			$dados[ get_the_title( $chamado ) ] = get_post_meta( $chamado, '_motivo', true ) . ', ' . sprintf( /* translators: %s: data. */ __( 'prazo %s', 'chamados' ), wp_date( 'd/m/Y', (int) get_post_meta( $chamado, '_prazo', true ) ) );
		}
		$frases = $dados ? array( __( 'Estes clientes esperam resposta. Os vencidos vêm primeiro.', 'chamados' ) ) : array();
		if ( $resumo['spam'] ) {
			/* translators: %d: quantidade. */
			$frases[] = sprintf( __( 'O Forminator marcou %d envio(s) como spam. Confira se algum é de cliente.', 'chamados' ), $resumo['spam'] );
		}

		return array( 'frases' => $frases, 'dados' => $dados, 'botao' => __( 'Abrir o suporte', 'chamados' ), 'url' => admin_url( 'admin.php?page=chamados' ) ) + $vazio;
	}

	if ( ! chamados_obter( $id ) ) {
		return array( 'frases' => array( __( 'Prévia: o conteúdo vem do atendimento.', 'chamados' ) ) ) + $vazio;
	}

	$mensagens = chamados_mensagens( $id );
	$citada    = $mensagem ? get_post( $mensagem ) : ( $mensagens ? $mensagens[0] : null );
	$motivo    = (string) get_post_meta( $id, '_motivo', true );
	$prazo     = (int) get_post_meta( $id, '_prazo', true );
	$nome      = trim( (string) get_post_meta( $id, '_nome', true ) );
	// Nome com endereço dentro é propaganda: o e-mail sai do domínio do site.
	$nome      = preg_match( '#[/@]|\.\w{2}#u', $nome ) ? '' : $nome;
	$ola       = $nome ? sprintf( /* translators: %s: nome. */ __( 'Olá, %s.', 'chamados' ), $nome ) : __( 'Olá.', 'chamados' );
	$dados     = array_filter(
		array(
			__( 'Protocolo', 'chamados' ) => get_the_title( $id ),
			__( 'Pedido', 'chamados' )    => (string) get_post_meta( $id, '_pedido', true ),
			__( 'Motivo', 'chamados' )    => $motivo,
		)
	);
	$base      = array(
		'dados'   => $dados,
		'citacao' => $citada ? chamados_texto( $citada ) : '',
		'botao'   => __( 'Acompanhar atendimento', 'chamados' ),
		'url'     => chamados_url( $id ),
	);

	switch ( $tipo ) {
		case 'recebido':
			$base['frases'] = array( $ola . ' ' . __( 'Seu pedido de atendimento chegou. Esta é a sua cópia.', 'chamados' ) );
			// O endereço digitado pode ser de outra pessoa: nada com link sai para ele.
			$base['dados'] = array_filter( $base['dados'], static function ( $dado ) { return ! chamados_tem_link( $dado ); } );
			if ( chamados_tem_link( $base['citacao'] ) ) {
				$base['citacao'] = __( 'Sua mensagem completa está na página do atendimento.', 'chamados' );
			}
			if ( preg_match( '/devolu|cancel|arrepend/i', $motivo ) ) {
				// Decreto 7.962/2013, art. 5º, § 4º.
				$base['frases'][] = sprintf( /* translators: %s: data e hora. */ __( 'Confirmamos o recebimento da sua solicitação de devolução ou cancelamento em %s.', 'chamados' ), get_the_date( 'd/m/Y', $id ) . ' ' . get_the_time( 'H:i', $id ) );
			}
			$base['dados'][ __( 'Fotos recebidas', 'chamados' ) ] = (string) ( $citada ? count( chamados_fotos( $citada->ID ) ) : 0 );
			if ( $prazo ) {
				$base['dados'][ __( 'Resposta até', 'chamados' ) ] = wp_date( 'd/m/Y', $prazo );
			}
			break;
		case 'resposta':
			$base['frases'] = array( $ola . ' ' . ( 'chamado-cliente' === get_post_status( $id ) ? __( 'Precisamos de uma resposta sua para continuar.', 'chamados' ) : __( 'Há uma nova resposta no seu atendimento.', 'chamados' ) ), __( 'Para responder, use o botão abaixo.', 'chamados' ) );
			break;
		case 'resolvido':
			$base['frases']  = array( $ola . ' ' . __( 'Seu atendimento foi encerrado.', 'chamados' ), sprintf( /* translators: %d: dias. */ __( 'Se ainda precisar de ajuda, responda pela página em até %d dias e ele reabre.', 'chamados' ), CHAMADOS_REABRIR_DIAS ) );
			$base['citacao'] = $mensagem ? $base['citacao'] : '';
			break;
		case 'link':
			$base['frases']  = array( $ola . ' ' . __( 'Este é o link do seu atendimento. Se você não pediu, ignore este e-mail.', 'chamados' ) );
			$base['citacao'] = '';
			break;
		case 'equipe':
			$base['frases'] = array( trim( $nome . ' (' . get_post_meta( $id, '_email', true ) . ') ' ) . ' ' . __( 'escreveu. Responda pelo painel, para o cliente receber no atendimento.', 'chamados' ) );
			$base['dados'][ __( 'Fotos', 'chamados' ) ] = (string) ( $citada ? count( chamados_fotos( $citada->ID ) ) : 0 );
			if ( $prazo ) {
				$base['dados'][ __( 'Responder até', 'chamados' ) ] = wp_date( 'd/m/Y', $prazo );
			}
			$base['botao'] = __( 'Abrir no painel', 'chamados' );
			$base['url']   = admin_url( 'admin.php?page=chamados&chamado=' . $id );
			break;
	}

	return $base + $vazio;
}
