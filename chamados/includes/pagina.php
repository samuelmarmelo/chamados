<?php
/**
 * Página "Acompanhar atendimento" do cliente.
 *
 * Endereço: a página do formulário com `?atendimento=1`. Não é uma página do
 * WordPress, então não precisa ser criada. O link do e-mail leva protocolo e
 * chave; o servidor confere, guarda num cookie HttpOnly e
 * redireciona para o endereço limpo.
 *
 * @package Chamados
 */

defined( 'ABSPATH' ) || exit;

const CHAMADOS_COOKIE = 'chamados_atendimento';

/**
 * Endereço da página. Com ID, leva a chave: só para o e-mail do próprio cliente.
 *
 * @param int $id ID do chamado.
 * @return string
 */
function chamados_url( $id = 0 ) {
	$args = $id ? array( 'atendimento' => get_the_title( $id ), 'k' => chamados_chave( $id ) ) : array( 'atendimento' => 1 );

	return add_query_arg( $args, chamados_pagina_url() );
}

/**
 * Dá acesso ao chamado neste navegador, até fechar.
 *
 * @param int $id ID do chamado; 0 sai.
 * @return bool
 */
function chamados_entrar( $id ) {
	if ( headers_sent() ) {
		return false;
	}

	return setcookie(
		CHAMADOS_COOKIE,
		$id ? get_the_title( $id ) . '|' . chamados_chave( $id ) : '',
		array(
			'expires'  => $id ? 0 : 1,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
}

/** @return int Chamado aberto neste navegador, conferido a cada acesso. */
function chamados_do_cookie() {
	$valor  = isset( $_COOKIE[ CHAMADOS_COOKIE ] ) && is_string( $_COOKIE[ CHAMADOS_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ CHAMADOS_COOKIE ] ) ) : '';
	$partes = explode( '|', $valor );

	return 2 === count( $partes ) ? chamados_por_chave( $partes[0], $partes[1] ) : 0;
}

/** @return bool A requisição é da página de acompanhamento? */
function chamados_e_pagina() {
	return isset( $_GET['atendimento'] ) && ! is_admin(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só a presença decide.
}

/** Atende a página: link do e-mail, foto, envios e tela. */
function chamados_pagina() {
	if ( ! chamados_e_pagina() ) {
		return;
	}

	nocache_headers();
	header( 'Cache-Control: private, no-store, max-age=0' );
	do_action( 'litespeed_control_set_nocache', 'atendimento' );
	if ( ! defined( 'DONOTCACHEPAGE' ) ) {
		define( 'DONOTCACHEPAGE', true );
	}
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Referrer-Policy: no-referrer' );

	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a chave é a autorização; as ações têm nonce.
	if ( isset( $_GET['k'] ) ) {
		$id = chamados_por_chave(
			is_string( $_GET['atendimento'] ) ? sanitize_text_field( wp_unslash( $_GET['atendimento'] ) ) : '',
			is_string( $_GET['k'] ) ? sanitize_text_field( wp_unslash( $_GET['k'] ) ) : ''
		);
		if ( $id ) {
			chamados_entrar( $id );
		}
		chamados_voltar( $id ? '' : 'link' );
	}

	$id = chamados_do_cookie();
	if ( isset( $_GET['foto'] ) ) {
		chamados_servir_foto( $id, is_string( $_GET['foto'] ) ? sanitize_text_field( wp_unslash( $_GET['foto'] ) ) : '' );
	}
	// phpcs:enable

	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		chamados_pagina_receber( $id );
	}

	status_header( 200 );
	$rodape = chamados_pagina_topo();
	echo '<main id="primary" class="chamados-pagina" style="' . esc_attr( '--chamados-cor:' . chamados_cor() . ';--chamados-cor-texto:' . chamados_cor_do_texto( chamados_cor() ) ) . '">';
	chamados_pagina_aviso();
	if ( $id ) {
		chamados_pagina_conversa( $id );
	} else {
		chamados_pagina_busca();
	}
	echo '</main>';
	$rodape();
	exit;
}
add_action( 'template_redirect', 'chamados_pagina', 1 );

/**
 * Cabeçalho do tema. Tema de blocos não tem header.php: o documento é montado
 * aqui, com as partes "header" e "footer" dele.
 *
 * @return callable Imprime o rodapé.
 */
function chamados_pagina_topo() {
	// locate_template() não serve: sem header.php no tema, devolve o theme-compat do WordPress.
	if ( ! wp_is_block_theme() || is_file( get_theme_file_path( 'header.php' ) ) ) {
		get_header();
		return 'get_footer';
	}

	// As partes vêm antes do wp_head(), para o estilo delas entrar no cabeçalho.
	$partes = array();
	foreach ( array( 'header', 'footer' ) as $parte ) {
		ob_start();
		block_template_part( $parte );
		$partes[ $parte ] = ob_get_clean();
	}
	?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
	<?php
	wp_body_open();
	echo '<div class="wp-site-blocks"><header class="wp-block-template-part">' . $partes['header'] . '</header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- blocos do tema, já prontos.

	return static function () use ( $partes ) {
		echo '<footer class="wp-block-template-part">' . $partes['footer'] . '</footer></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- idem.
		wp_footer();
		echo '</body></html>';
	};
}

/**
 * Volta para a página limpa.
 *
 * @param string $aviso Código do aviso.
 */
function chamados_voltar( $aviso = '' ) {
	wp_safe_redirect( $aviso ? add_query_arg( 'aviso', $aviso, chamados_url() ) : chamados_url() );
	exit;
}

/**
 * Recebe os envios da página.
 *
 * @param int $id Chamado aberto no navegador, ou 0.
 */
function chamados_pagina_receber( $id ) {
	// Acima de post_max_size o PHP descarta o formulário inteiro.
	if ( ! $_POST && (int) ( $_SERVER['CONTENT_LENGTH'] ?? 0 ) > 0 ) {
		chamados_voltar( 'pesada' );
	}

	$acao = isset( $_POST['acao'] ) && is_string( $_POST['acao'] ) ? sanitize_key( $_POST['acao'] ) : '';
	if ( ! isset( $_POST['_wpnonce'] ) || ! is_string( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['_wpnonce'] ), 'chamados_atendimento' ) ) {
		chamados_voltar( 'expirou' );
	}

	if ( 'sair' === $acao ) {
		chamados_entrar( 0 );
		chamados_voltar();
	}

	if ( 'link' === $acao ) {
		if ( chamados_limite_excedido( 'atendimento-link', 5, 900 ) ) {
			chamados_voltar( 'limite' );
		}
		$achado = chamados_por_protocolo( isset( $_POST['protocolo'] ) && is_string( $_POST['protocolo'] ) ? sanitize_text_field( wp_unslash( $_POST['protocolo'] ) ) : '' );
		$email  = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( $achado && $email && 0 === strcasecmp( $email, (string) get_post_meta( $achado, '_email', true ) ) ) {
			// Limite por chamado, para ninguém encher a caixa do cliente trocando de IP.
			if ( ! chamados_limite_excedido( 'link', 3, HOUR_IN_SECONDS, 'chamado|' . $achado ) ) {
				chamados_enfileirar( 'link', $achado );
			}
		}
		// Mesma resposta, exista ou não o chamado.
		chamados_voltar( 'enviamos' );
	}

	if ( 'responder' !== $acao || ! $id ) {
		chamados_voltar( $id ? '' : 'link' );
	}
	if ( ! chamados_no_prazo( (int) get_post_meta( $id, '_resolvido_em', true ), CHAMADOS_REABRIR_DIAS, time() ) ) {
		chamados_voltar( 'encerrado' );
	}
	if ( chamados_limite_excedido( 'atendimento-resposta', 10, 900 ) ) {
		chamados_voltar( 'limite' );
	}

	$texto    = isset( $_POST['texto'] ) && is_string( $_POST['texto'] ) ? mb_substr( trim( sanitize_textarea_field( wp_unslash( $_POST['texto'] ) ) ), 0, 5000 ) : '';
	$recebida = chamados_fotos_enviadas();
	if ( '' === $texto && ! $recebida['fotos'] ) {
		chamados_voltar( $recebida['recusadas'] ? 'foto' : 'vazio' );
	}

	try {
		$mensagem = chamados_mensagem( $id, 'cliente', $texto, $recebida['fotos'] );
		chamados_mudar( $id, 'chamado-andamento', true );
		chamados_enfileirar( 'equipe', $id, $mensagem );
	} catch ( \Throwable $erro ) {
		chamados_falha( $erro->getMessage() );
		chamados_voltar( 'erro' );
	}
	chamados_voltar( $recebida['recusadas'] ? 'foto-parcial' : 'recebida' );
}

/**
 * Guarda as fotos enviadas no campo `fotos[]`.
 *
 * @return array{fotos:array,recusadas:int}
 */
function chamados_fotos_enviadas() {
	$fotos     = array();
	$recusadas = 0;
	// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- quem chama conferiu o nonce; o arquivo é validado em guardar_foto().
	$nomes = isset( $_FILES['fotos']['name'] ) && is_array( $_FILES['fotos']['name'] ) ? $_FILES['fotos']['name'] : array();
	foreach ( $nomes as $i => $nome ) {
		if ( UPLOAD_ERR_NO_FILE === (int) $_FILES['fotos']['error'][ $i ] ) {
			continue;
		}
		$temporario = (string) $_FILES['fotos']['tmp_name'][ $i ];
		$foto       = count( $fotos ) < CHAMADOS_FOTOS_MAX && UPLOAD_ERR_OK === (int) $_FILES['fotos']['error'][ $i ] && is_uploaded_file( $temporario )
			? chamados_guardar_foto( $temporario, (string) $nome )
			: array();
		if ( $foto ) {
			$fotos[] = $foto;
		} else {
			++$recusadas;
		}
	}
	// phpcs:enable

	return array( 'fotos' => $fotos, 'recusadas' => $recusadas );
}

/**
 * Barra fotos grandes demais antes do envio: depois dele o PHP descarta o
 * formulário inteiro, com o texto que a pessoa escreveu.
 *
 * @param string $campo ID do campo de fotos.
 */
function chamados_script_fotos( $campo ) {
	$limite = wp_convert_hr_to_bytes( ini_get( 'post_max_size' ) );
	$limite = $limite > 0 ? (int) ( $limite * 0.95 ) : PHP_INT_MAX;
	$regras = array(
		'campo'  => $campo,
		'limite' => $limite,
		'cada'   => CHAMADOS_FOTO_BYTES,
		'maximo' => CHAMADOS_FOTOS_MAX,
		'aviso'  => __( 'Escolha até 5 fotos de até 10 MB. Se juntas passarem do limite do site, envie em mais de uma resposta.', 'chamados' ),
	);
	wp_print_inline_script_tag( '(function(r){var c=document.getElementById(r.campo);c.addEventListener("change",function(){var t=0,g=c.files.length>r.maximo;Array.prototype.forEach.call(c.files,function(f){t+=f.size;g=g||f.size>r.cada;});c.setCustomValidity(g||t>r.limite?r.aviso:"");c.reportValidity();});})(' . wp_json_encode( $regras ) . ');' );
}

/* Telas ---------------------------------------------------------------------- */

/** Aviso da última ação. */
function chamados_pagina_aviso() {
	$avisos = array(
		'link'         => array( 'erro', __( 'Este link não vale mais. Peça outro abaixo com o protocolo e o e-mail.', 'chamados' ) ),
		'pesada'       => array( 'erro', __( 'As fotos juntas são grandes demais, e a resposta não foi enviada. Envie menos fotos por vez.', 'chamados' ) ),
		'enviamos'     => array( 'ok', __( 'Se os dados estiverem certos, o link chega ao e-mail do atendimento em alguns minutos. Confira também a caixa de spam.', 'chamados' ) ),
		'recebida'     => array( 'ok', __( 'Recebemos sua mensagem. Avisamos você por e-mail quando houver resposta.', 'chamados' ) ),
		'foto-parcial' => array( 'erro', __( 'Recebemos sua mensagem, mas alguma foto foi recusada. Envie JPG, PNG, WebP ou HEIC de até 10 MB, no máximo 5 por vez.', 'chamados' ) ),
		'foto'         => array( 'erro', __( 'A foto foi recusada e nada foi enviado. Use JPG, PNG, WebP ou HEIC de até 10 MB.', 'chamados' ) ),
		'vazio'        => array( 'erro', __( 'Escreva uma mensagem ou escolha uma foto.', 'chamados' ) ),
		'encerrado'    => array( 'erro', __( 'Este atendimento foi encerrado há mais de 30 dias. Abra um novo.', 'chamados' ) ),
		'limite'       => array( 'erro', __( 'Muitas tentativas. Espere 15 minutos e tente de novo.', 'chamados' ) ),
		'expirou'      => array( 'erro', __( 'A página ficou aberta por muito tempo. Envie de novo.', 'chamados' ) ),
		'erro'         => array( 'erro', __( 'Não conseguimos gravar sua mensagem. Tente de novo em alguns minutos.', 'chamados' ) ),
	);
	$codigo = isset( $_GET['aviso'] ) && is_string( $_GET['aviso'] ) ? sanitize_key( $_GET['aviso'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- só escolhe um texto fixo.
	if ( isset( $avisos[ $codigo ] ) ) {
		echo '<p class="chamados-pagina__aviso chamados-pagina__aviso--' . esc_attr( $avisos[ $codigo ][0] ) . '" role="' . ( 'ok' === $avisos[ $codigo ][0] ? 'status' : 'alert' ) . '">' . esc_html( $avisos[ $codigo ][1] ) . '</p>';
	}
}

/** Pedido de novo link. */
function chamados_pagina_busca() {
	?>
	<h1><?php esc_html_e( 'Acompanhar atendimento', 'chamados' ); ?></h1>
	<p><?php esc_html_e( 'Use o botão do e-mail que enviamos quando você abriu o atendimento. Não achou? Informe os dados e mandamos o link de novo.', 'chamados' ); ?></p>
	<form method="post" action="<?php echo esc_url( chamados_url() ); ?>">
		<?php wp_nonce_field( 'chamados_atendimento', '_wpnonce', false ); ?>
		<input type="hidden" name="acao" value="link">
		<label for="atendimento-protocolo"><?php esc_html_e( 'Protocolo', 'chamados' ); ?></label>
		<input type="text" id="atendimento-protocolo" name="protocolo" required autocomplete="off" autocapitalize="characters" placeholder="<?php echo esc_attr( chamados_prefixo() ); ?>-261217-7K4Q">
		<label for="atendimento-email"><?php esc_html_e( 'E-mail usado no atendimento', 'chamados' ); ?></label>
		<input type="email" id="atendimento-email" name="email" required autocomplete="email">
		<button type="submit"><?php esc_html_e( 'Enviar o link', 'chamados' ); ?></button>
	</form>
	<p><a href="<?php echo esc_url( chamados_pagina_url() ); ?>"><?php esc_html_e( 'Abrir um novo atendimento', 'chamados' ); ?></a></p>
	<?php
}

/**
 * Conversa do chamado.
 *
 * @param int $id ID do chamado.
 */
function chamados_pagina_conversa( $id ) {
	$situacao  = get_post_status( $id );
	$resolvido = (int) get_post_meta( $id, '_resolvido_em', true );
	$prazo     = (int) get_post_meta( $id, '_prazo', true );
	$reabrir   = chamados_no_prazo( $resolvido, CHAMADOS_REABRIR_DIAS, time() );
	$textos    = array(
		'chamado-recebido'  => __( 'Recebemos seu pedido de atendimento.', 'chamados' ),
		'chamado-andamento' => __( 'Nossa equipe está cuidando disso.', 'chamados' ),
		'chamado-cliente'   => __( 'Precisamos de uma resposta sua.', 'chamados' ),
		/* translators: %s: data. */
		'chamado-resolvido' => sprintf( __( 'Encerrado em %s.', 'chamados' ), wp_date( 'd/m/Y', $resolvido ) ),
	);
	?>
	<h1><?php esc_html_e( 'Atendimento', 'chamados' ); ?> <span class="chamados-pagina__protocolo"><?php echo esc_html( get_the_title( $id ) ); ?></span></h1>
	<p class="chamados-pagina__situacao">
		<strong><?php echo esc_html( isset( $textos[ $situacao ] ) ? $textos[ $situacao ] : '' ); ?></strong>
		<?php
		if ( $prazo ) {
			/* translators: %s: data. */
			echo esc_html( $prazo >= time() ? sprintf( __( 'Resposta até %s.', 'chamados' ), wp_date( 'd/m/Y', $prazo ) ) : __( 'A resposta está atrasada. Pedimos desculpas.', 'chamados' ) );
		}
		?>
	</p>
	<ol class="chamados-pagina__conversa">
		<?php foreach ( chamados_mensagens( $id ) as $mensagem ) : ?>
			<?php $equipe = 'equipe' === get_post_meta( $mensagem->ID, '_autor', true ); ?>
			<li class="<?php echo $equipe ? 'e-da-equipe' : 'e-do-cliente'; ?>">
				<p class="chamados-pagina__autor"><strong><?php echo esc_html( $equipe ? get_bloginfo( 'name' ) : __( 'Você', 'chamados' ) ); ?></strong> <?php echo esc_html( get_the_date( 'd/m/Y', $mensagem ) . ' ' . get_the_time( 'H:i', $mensagem ) ); ?></p>
				<p><?php echo nl2br( esc_html( chamados_texto( $mensagem ) ) ); ?></p>
				<?php echo chamados_fotos_html( $mensagem->ID, chamados_url() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na função. ?>
			</li>
		<?php endforeach; ?>
	</ol>
	<?php if ( $reabrir ) : ?>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( chamados_url() ); ?>">
			<?php wp_nonce_field( 'chamados_atendimento', '_wpnonce', false ); ?>
			<input type="hidden" name="acao" value="responder">
			<label for="atendimento-texto"><?php echo esc_html( $resolvido ? __( 'Ainda precisa de ajuda? Escreva para reabrir', 'chamados' ) : __( 'Sua resposta', 'chamados' ) ); ?></label>
			<textarea id="atendimento-texto" name="texto" rows="5" maxlength="5000"></textarea>
			<label for="atendimento-fotos"><?php esc_html_e( 'Fotos (até 5, com até 10 MB cada)', 'chamados' ); ?></label>
			<input type="file" id="atendimento-fotos" name="fotos[]" multiple accept=".jpg,.jpeg,.png,.webp,.heic,.heif">
			<button type="submit"><?php esc_html_e( 'Enviar resposta', 'chamados' ); ?></button>
		</form>
		<?php chamados_script_fotos( 'atendimento-fotos' ); ?>
	<?php else : ?>
		<p><a href="<?php echo esc_url( chamados_pagina_url() ); ?>"><?php esc_html_e( 'Abrir um novo atendimento', 'chamados' ); ?></a></p>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( chamados_url() ); ?>" class="chamados-pagina__sair">
		<?php wp_nonce_field( 'chamados_atendimento', '_wpnonce', false ); ?>
		<input type="hidden" name="acao" value="sair">
		<button type="submit"><?php esc_html_e( 'Sair deste atendimento', 'chamados' ); ?></button>
	</form>
	<?php
}

// Plugin Rastro: a página é privada, sem tags de anúncio e sem o endereço completo.
add_filter(
	'rastro_pagina_privada',
	static function ( $privada ) {
		return $privada || chamados_e_pagina();
	}
);

/** Título da aba do navegador. */
add_filter(
	'pre_get_document_title',
	static function ( $titulo ) {
		return chamados_e_pagina() ? __( 'Acompanhar atendimento', 'chamados' ) . ' – ' . get_bloginfo( 'name' ) : $titulo;
	},
	99
);

/** Estilo: só na página de acompanhamento. */
add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( chamados_e_pagina() ) {
			wp_enqueue_style( 'chamados-pagina', CHAMADOS_URL . 'assets/pagina.css', array(), CHAMADOS_VERSAO );
		}
	}
);
