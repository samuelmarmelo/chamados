<?php
/**
 * Dados e regras do chamado. Os vizinhos: `configuracoes.php`,
 * `formulario.php` (ligação com o Forminator), `emails.php`, `pagina.php`
 * (cliente) e `painel.php` (equipe).
 *
 * @package Chamados
 */

defined( 'ABSPATH' ) || exit;

const CHAMADOS_TIPO     = 'chamados_chamado';
const CHAMADOS_MENSAGEM = 'chamados_mensagem';

const CHAMADOS_REABRIR_DIAS = 30;
const CHAMADOS_LINK_DIAS    = 90;
const CHAMADOS_FOTOS_MAX    = 5;
const CHAMADOS_FOTO_BYTES   = 10485760;

/**
 * Situações do chamado (post_status => rótulo).
 *
 * @return array<string,string>
 */
function chamados_situacoes() {
	return array(
		'chamado-recebido'  => __( 'Recebido', 'chamados' ),
		'chamado-andamento' => __( 'Em atendimento', 'chamados' ),
		'chamado-cliente'   => __( 'Aguardando cliente', 'chamados' ),
		'chamado-resolvido' => __( 'Resolvido', 'chamados' ),
	);
}

/** Tipos de conteúdo privados: sem URL, sem REST, fora de busca e de feed. */
function chamados_registrar() {
	$privado = array(
		'public'       => false,
		'show_ui'      => false,
		'show_in_rest' => false,
		'rewrite'      => false,
		'query_var'    => false,
		'can_export'   => false,
		// Permissões que nenhum papel tem: XML-RPC e outros editores não abrem; o painel confere a sua.
		'capability_type' => 'chamados_registro',
		'map_meta_cap' => true,
		'supports'     => array( 'title', 'editor' ),
	);
	register_post_type( CHAMADOS_TIPO, array( 'label' => __( 'Atendimentos', 'chamados' ) ) + $privado );
	register_post_type( CHAMADOS_MENSAGEM, array( 'label' => __( 'Mensagens de atendimento', 'chamados' ) ) + $privado );

	foreach ( chamados_situacoes() as $situacao => $rotulo ) {
		register_post_status( $situacao, array( 'label' => $rotulo, 'public' => false, 'internal' => true, 'exclude_from_search' => true ) );
	}
}
add_action( 'init', 'chamados_registrar' );

/* Regras puras --------------------------------------------------------------- */

/**
 * Prazo da resposta: fim do N-ésimo dia útil, nunca além de 5 dias corridos
 * (Decreto 7.962/2013, art. 4º, parágrafo único).
 *
 * @param int $de   Momento inicial (timestamp).
 * @param int $dias Dias úteis.
 * @return int Timestamp.
 */
function chamados_prazo( $de, $dias ) {
	$inicio = ( new DateTimeImmutable( '@' . (int) $de ) )->setTimezone( wp_timezone() );
	$prazo  = $inicio;
	for ( $uteis = 0; $uteis < max( 1, (int) $dias ); ) {
		$prazo = $prazo->modify( '+1 day' );
		if ( (int) $prazo->format( 'N' ) < 6 ) {
			++$uteis;
		}
	}

	return min( $prazo, $inicio->modify( '+5 days' ) )->setTime( 23, 59, 59 )->getTimestamp();
}

/**
 * Protocolo PREFIXO-AAMMDD-XXXX. Não é sequencial, para não revelar o volume, e
 * não usa 0, O, 1, I e L.
 *
 * @return string
 */
function chamados_sortear_protocolo() {
	$letras = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
	$fim    = '';
	for ( $i = 0; $i < 4; $i++ ) {
		$fim .= $letras[ random_int( 0, strlen( $letras ) - 1 ) ];
	}

	return chamados_prefixo() . '-' . wp_date( 'ymd' ) . '-' . $fim;
}

/**
 * Chave do link de acompanhamento. Nada secreto fica no banco; trocar os
 * salts do WordPress derruba os links, e o reenvio por e-mail resolve.
 *
 * @param string $protocolo Protocolo.
 * @param string $email     E-mail do chamado.
 * @return string
 */
function chamados_calcular_chave( $protocolo, $email ) {
	return hash_hmac( 'sha256', 'atendimento|' . $protocolo . '|' . strtolower( $email ), wp_salt( 'auth' ) );
}

/**
 * O cliente ainda pode abrir (link) ou responder (reabrir)?
 *
 * @param int $resolvido_em Timestamp do encerramento; 0 = aberto.
 * @param int $dias         Dias de validade depois de encerrar.
 * @param int $agora        Timestamp atual.
 * @return bool
 */
function chamados_no_prazo( $resolvido_em, $dias, $agora ) {
	return ! $resolvido_em || $agora <= $resolvido_em + $dias * DAY_IN_SECONDS;
}

/* Configuração --------------------------------------------------------------- */

/** @return int Dias úteis para a resposta (1 a 5). */
function chamados_dias() {
	return min( 5, max( 1, (int) get_option( 'chamados_dias', 2 ) ) );
}

/** @return string Início do protocolo, de 2 a 4 letras. */
function chamados_prefixo() {
	$prefixo = strtoupper( (string) get_option( 'chamados_prefixo', 'AT' ) );

	return preg_match( '/^[A-Z]{2,4}$/', $prefixo ) ? $prefixo : 'AT';
}

/** @return string E-mail da equipe de atendimento. */
function chamados_equipe_email() {
	$email = sanitize_email( (string) get_option( 'chamados_equipe_email', '' ) );

	return $email ? $email : (string) get_option( 'admin_email' );
}

/* Leitura -------------------------------------------------------------------- */

/**
 * Chamado pelo ID, ou null quando o ID é de outro conteúdo.
 *
 * @param int $id ID.
 * @return WP_Post|null
 */
function chamados_obter( $id ) {
	$post = $id ? get_post( (int) $id ) : null;

	return $post instanceof WP_Post && CHAMADOS_TIPO === $post->post_type ? $post : null;
}

/**
 * Busca um chamado por meta (ou por protocolo, no título).
 *
 * @param array $filtro Argumentos de WP_Query.
 * @return int ID ou 0.
 */
function chamados_buscar( $filtro ) {
	$ids = get_posts(
		$filtro + array(
			'post_type'        => CHAMADOS_TIPO,
			'post_status'      => array_keys( chamados_situacoes() ),
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'cache_results'    => false, // Outra requisição pode ter acabado de criar.
			'suppress_filters' => true,
		)
	);

	return $ids ? (int) $ids[0] : 0;
}

/**
 * Chamado de um envio do Forminator.
 *
 * @param int $entry_id Envio.
 * @return int ID ou 0.
 */
function chamados_por_envio( $entry_id ) {
	return chamados_buscar( array( 'meta_key' => '_entry_id', 'meta_value' => (int) $entry_id ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
}

/**
 * Chamado pelo protocolo digitado.
 *
 * @param string $protocolo Protocolo.
 * @return int ID ou 0.
 */
function chamados_por_protocolo( $protocolo ) {
	$protocolo = strtoupper( trim( (string) $protocolo ) );

	return preg_match( '/^[A-Z]{2,4}-\d{6}-[2-9A-HJKMNP-Z]{4}$/', $protocolo ) ? chamados_buscar( array( 'title' => $protocolo ) ) : 0;
}

/**
 * Chave do link de um chamado.
 *
 * @param int $id ID do chamado.
 * @return string
 */
function chamados_chave( $id ) {
	return chamados_calcular_chave( get_the_title( $id ), (string) get_post_meta( $id, '_email', true ) );
}

/**
 * Confere protocolo e chave. Regra única do link e do cookie.
 *
 * @param string $protocolo Protocolo.
 * @param string $chave     Chave recebida.
 * @return int ID ou 0.
 */
function chamados_por_chave( $protocolo, $chave ) {
	$id = chamados_por_protocolo( $protocolo );
	// Sem e-mail, o chamado foi anonimizado: ninguém abre.
	if ( ! $id || ! get_post_meta( $id, '_email', true ) || ! hash_equals( chamados_chave( $id ), (string) $chave ) ) {
		return 0;
	}

	return chamados_no_prazo( (int) get_post_meta( $id, '_resolvido_em', true ), CHAMADOS_LINK_DIAS, time() ) ? $id : 0;
}

/**
 * Texto puro da mensagem. O WordPress guarda `<` e `&` como entidade quando
 * quem escreve é visitante; quem imprime escapa de novo.
 *
 * @param WP_Post $mensagem Mensagem.
 * @return string
 */
function chamados_texto( $mensagem ) {
	return html_entity_decode( (string) $mensagem->post_content, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * Mensagens em ordem de chegada.
 *
 * @param int  $id       ID do chamado.
 * @param bool $internas Inclui as notas internas (só no painel).
 * @return WP_Post[]
 */
function chamados_mensagens( $id, $internas = false ) {
	$mensagens = get_posts(
		array(
			'post_type'      => CHAMADOS_MENSAGEM,
			'post_status'    => 'private',
			'post_parent'    => (int) $id,
			'posts_per_page' => -1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);

	return $internas ? $mensagens : array_values(
		array_filter(
			$mensagens,
			static function ( $mensagem ) {
				return ! get_post_meta( $mensagem->ID, '_interna', true );
			}
		)
	);
}

/**
 * Fotos de uma mensagem.
 *
 * @param int $mensagem_id ID da mensagem.
 * @return array<int,array{arquivo:string,nome:string,mime:string}>
 */
function chamados_fotos( $mensagem_id ) {
	return array_filter( (array) get_post_meta( $mensagem_id, '_fotos', true ), 'is_array' );
}

/**
 * Pedido do chamado, só quando o e-mail da compra é o mesmo do chamado.
 *
 * @param int $id ID do chamado.
 * @return WC_Order|null
 */
function chamados_pedido( $id ) {
	$numero = absint( preg_replace( '/\D/', '', (string) get_post_meta( $id, '_pedido', true ) ) );
	$pedido = $numero && function_exists( 'wc_get_order' ) ? wc_get_order( $numero ) : null;
	$email  = (string) get_post_meta( $id, '_email', true );

	return $pedido instanceof WC_Order && $email && 0 === strcasecmp( $pedido->get_billing_email(), $email ) ? $pedido : null;
}

/* Escrita -------------------------------------------------------------------- */

/**
 * Executa uma ação por vez para o mesmo nome, com a trava do MySQL. Banco sem
 * GET_LOCK (SQLite do ambiente local) segue sem trava.
 *
 * @param string   $nome Nome da trava.
 * @param callable $acao Ação.
 * @return mixed Retorno da ação.
 */
function chamados_com_trava( $nome, $acao ) {
	global $wpdb;
	$trava = 'chamados_' . md5( DB_NAME . $wpdb->prefix . $nome );
	$mudo  = $wpdb->suppress_errors();
	$minha = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $trava ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->suppress_errors( $mudo );
	try {
		return $acao();
	} finally {
		if ( $minha ) {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $trava ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
}

/**
 * Cria o chamado com a primeira mensagem e as fotos. Cliques simultâneos do
 * mesmo cliente entram um de cada vez, para o segundo achar o chamado do primeiro.
 *
 * @param array $dados email, nome, pedido, motivo, texto, fotos (caminhos) e entry_id.
 * @return array{id:int,novo:bool}
 * @throws RuntimeException Quando o WordPress não consegue gravar.
 */
function chamados_criar( $dados ) {
	return chamados_com_trava(
		'criar|' . strtolower( $dados['email'] ),
		static function () use ( $dados ) {
			return chamados_criar_um( $dados );
		}
	);
}

/**
 * Criação em si; só chamados_criar() usa.
 *
 * @param array $dados Os mesmos de chamados_criar().
 * @return array{id:int,novo:bool}
 * @throws RuntimeException Quando o WordPress não consegue gravar.
 */
function chamados_criar_um( $dados ) {
	$entry_id = (int) $dados['entry_id'];
	$id       = chamados_por_envio( $entry_id );
	if ( $id ) {
		return array( 'id' => $id, 'novo' => false );
	}

	// Mesmo conteúdo, com as mesmas fotos, em 10 minutos é clique repetido: devolve o protocolo que já existe.
	$impressao = md5( wp_json_encode( array( strtolower( $dados['email'] ), $dados['pedido'], $dados['motivo'], $dados['texto'], array_map( 'md5_file', array_filter( (array) $dados['fotos'], 'is_file' ) ) ) ) );
	$id        = chamados_buscar(
		array(
			'meta_key'   => '_impressao', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value' => $impressao, // phpcs:ignore WordPress.DB.SlowDBQuery
			'date_query' => array( array( 'after' => '10 minutes ago' ) ),
		)
	);
	if ( $id ) {
		add_post_meta( $id, '_entry_id', $entry_id );
		return array( 'id' => $id, 'novo' => false );
	}

	do {
		$protocolo = chamados_sortear_protocolo();
	} while ( chamados_por_protocolo( $protocolo ) );

	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'   => CHAMADOS_TIPO,
				'post_status' => 'chamado-recebido',
				'post_title'  => $protocolo,
				'meta_input'  => array(
					'_email'     => $dados['email'],
					'_nome'      => $dados['nome'],
					'_pedido'    => $dados['pedido'],
					'_motivo'    => $dados['motivo'],
					'_impressao' => $impressao,
					'_prazo'     => chamados_prazo( time(), chamados_dias() ),
				),
			)
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- vai para o registro de falhas, escapado na tela.
	}

	$fotos = array();
	try {
		foreach ( array_slice( (array) $dados['fotos'], 0, CHAMADOS_FOTOS_MAX, true ) as $i => $caminho ) {
			$fotos[] = chamados_apontar_foto( $caminho, isset( $dados['anexos'][ $i ] ) ? (int) $dados['anexos'][ $i ] : 0 );
		}
		chamados_mensagem( $id, 'cliente', $dados['texto'], array_filter( $fotos ) );
	} catch ( \Throwable $erro ) {
		// Chamado sem mensagem não serve: sai, e a rotina tenta o envio de novo. As fotos são do Forminator e ficam.
		wp_delete_post( $id, true );
		throw $erro;
	}
	add_post_meta( $id, '_entry_id', $entry_id );

	return array( 'id' => $id, 'novo' => true );
}

/**
 * Grava uma mensagem do chamado.
 *
 * @param int    $id      ID do chamado.
 * @param string $autor   cliente ou equipe.
 * @param string $texto   Texto puro.
 * @param array  $fotos   Fotos já guardadas.
 * @param bool   $interna Nota interna, nunca mostrada ao cliente.
 * @return int ID da mensagem.
 * @throws RuntimeException Quando o WordPress não consegue gravar.
 */
function chamados_mensagem( $id, $autor, $texto, $fotos = array(), $interna = false ) {
	$mensagem = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => CHAMADOS_MENSAGEM,
				'post_status'  => 'private',
				'post_parent'  => (int) $id,
				'post_title'   => get_the_title( $id ),
				'post_content' => (string) $texto,
				'meta_input'   => array_filter( array( '_autor' => $autor, '_fotos' => array_values( $fotos ), '_interna' => $interna ? 1 : 0 ) ),
			)
		),
		true
	);
	if ( is_wp_error( $mensagem ) ) {
		throw new RuntimeException( $mensagem->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- idem.
	}

	return (int) $mensagem;
}

/**
 * Muda a situação, e o prazo junto.
 *
 * @param int    $id        ID do chamado.
 * @param string $situacao  Situação nova.
 * @param bool   $esperando A equipe deve uma resposta (o cliente acabou de escrever)?
 */
function chamados_mudar( $id, $situacao, $esperando = false ) {
	wp_update_post( array( 'ID' => (int) $id, 'post_status' => $situacao ) );

	if ( $esperando ) {
		update_post_meta( $id, '_prazo', chamados_prazo( time(), chamados_dias() ) );
	} else {
		delete_post_meta( $id, '_prazo' );
	}

	if ( 'chamado-resolvido' === $situacao ) {
		update_post_meta( $id, '_resolvido_em', time() );
	} else {
		delete_post_meta( $id, '_resolvido_em' );
	}
}

/* Fotos ---------------------------------------------------------------------- */

/**
 * Pasta das fotos enviadas nas respostas. O `.htaccess` é só reforço, porque o
 * nginx o ignora: a proteção é o nome sorteado, que nenhuma tela mostra.
 *
 * @return string
 */
function chamados_pasta() {
	$pasta = wp_upload_dir()['basedir'] . '/chamados';
	if ( ! is_file( $pasta . '/.htaccess' ) && wp_mkdir_p( $pasta ) ) {
		file_put_contents( $pasta . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		file_put_contents( $pasta . '/index.html', '' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	return $pasta;
}

/**
 * Confere tamanho e tipo real da foto.
 *
 * @param string $origem Caminho do arquivo.
 * @param string $nome   Nome original.
 * @return array{ext:string,type:string}|array{} Vazio quando não é foto aceita.
 */
function chamados_tipo_da_foto( $origem, $nome ) {
	if ( ! is_file( $origem ) || filesize( $origem ) > CHAMADOS_FOTO_BYTES ) {
		return array();
	}

	$aceitos = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'heic' => 'image/heic', 'heif' => 'image/heif' );
	$tipo    = wp_check_filetype_and_ext( $origem, $nome, $aceitos );

	return $tipo['ext'] && in_array( $tipo['type'], $aceitos, true ) ? $tipo : array();
}

/**
 * Aponta para a foto que o Forminator já guardou, sem fazer cópia.
 *
 * @param string $caminho Caminho gravado pelo Forminator.
 * @param int    $anexo   Item da biblioteca de mídia; 0 quando o campo não usa a biblioteca.
 * @return array{arquivo:string,nome:string,mime:string,anexo:int}|array{} Vazio quando não é foto aceita.
 */
function chamados_apontar_foto( $caminho, $anexo ) {
	$tipo = chamados_tipo_da_foto( $caminho, basename( $caminho ) );
	if ( ! $tipo ) {
		return array();
	}

	// Compara texto, sem realpath(): a pasta pode ser atalho para outro disco ou armazenamento externo.
	$base = trailingslashit( wp_normalize_path( wp_upload_dir()['basedir'] ) );
	$real = wp_normalize_path( $caminho );
	if ( 0 !== strpos( $real, $base ) || false !== strpos( $real, '/../' ) ) {
		return array();
	}

	return array(
		'arquivo' => substr( $real, strlen( $base ) ),
		'nome'    => sanitize_file_name( preg_replace( '/-[0-9a-f]{32}(?=[-.])/', '', basename( $real ) ) ),
		'mime'    => $tipo['type'],
		'anexo'   => $anexo,
	);
}

/**
 * Onde está o arquivo: com barra, é do Forminator; sem barra, veio numa resposta.
 *
 * @param array $foto Item de chamados_fotos().
 * @return string
 */
function chamados_foto_caminho( $foto ) {
	return false === strpos( $foto['arquivo'], '/' ) ? chamados_pasta() . '/' . $foto['arquivo'] : wp_upload_dir()['basedir'] . '/' . $foto['arquivo'];
}

/**
 * Guarda a foto enviada numa resposta, com nome sorteado.
 *
 * @param string $origem Caminho do arquivo.
 * @param string $nome   Nome original.
 * @return array{arquivo:string,nome:string,mime:string}|array{} Vazio quando não é foto aceita.
 */
function chamados_guardar_foto( $origem, $nome ) {
	$tipo = chamados_tipo_da_foto( $origem, $nome );
	if ( ! $tipo ) {
		return array();
	}

	$arquivo = wp_generate_password( 32, false ) . '.' . $tipo['ext'];
	if ( ! copy( $origem, chamados_pasta() . '/' . $arquivo ) ) {
		return array();
	}

	return array( 'arquivo' => $arquivo, 'nome' => sanitize_file_name( $nome ), 'mime' => $tipo['type'] );
}

/**
 * Entrega a foto e encerra. Quem chama já conferiu o acesso ao chamado.
 *
 * @param int    $id       ID do chamado.
 * @param string $ref      "mensagem-posição".
 * @param bool   $internas Permite foto de nota interna (painel).
 */
function chamados_servir_foto( $id, $ref, $internas = false ) {
	$partes   = array_map( 'absint', explode( '-', $ref . '-' ) );
	$mensagem = $partes[0] ? get_post( $partes[0] ) : null;
	$caminho  = '';
	if ( $mensagem && CHAMADOS_MENSAGEM === $mensagem->post_type && (int) $id === (int) $mensagem->post_parent && ( $internas || ! get_post_meta( $mensagem->ID, '_interna', true ) ) ) {
		$fotos   = chamados_fotos( $mensagem->ID );
		$foto    = isset( $fotos[ $partes[1] ] ) ? $fotos[ $partes[1] ] : null;
		$caminho = $foto ? chamados_foto_caminho( $foto ) : '';
	}
	if ( ! $caminho || ! is_file( $caminho ) ) {
		wp_die( esc_html__( 'Foto não encontrada.', 'chamados' ), '', array( 'response' => 404 ) );
	}

	while ( ob_get_level() ) {
		ob_end_clean();
	}
	nocache_headers();
	header( 'Cache-Control: private, no-store, max-age=0' );
	header( 'Content-Type: ' . $foto['mime'] );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Content-Length: ' . filesize( $caminho ) );
	header( 'Content-Disposition: ' . ( false === strpos( $foto['mime'], 'hei' ) ? 'inline' : 'attachment' ) . '; filename="' . $foto['nome'] . '"' );
	readfile( $caminho ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}

/**
 * Fotos de uma mensagem em HTML.
 *
 * @param int    $mensagem_id ID da mensagem.
 * @param string $base        Endereço que entrega a foto, sem o parâmetro `foto`.
 * @return string
 */
function chamados_fotos_html( $mensagem_id, $base ) {
	$html = '';
	foreach ( chamados_fotos( $mensagem_id ) as $i => $foto ) {
		$url    = add_query_arg( 'foto', $mensagem_id . '-' . $i, $base );
		$rotulo = sprintf( /* translators: %d: número da foto. */ __( 'Foto %d', 'chamados' ), $i + 1 );
		if ( ! is_file( chamados_foto_caminho( $foto ) ) ) { // Excluir o envio no Forminator leva a foto junto.
			$html .= '<span>' . esc_html( $rotulo . ' ' . __( '(removida)', 'chamados' ) ) . '</span>';
			continue;
		}
		$html  .= '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">';
		$html  .= false === strpos( $foto['mime'], 'hei' ) ? '<img src="' . esc_url( $url ) . '" alt="' . esc_attr( $rotulo ) . '" loading="lazy">' : esc_html( $rotulo . ' (HEIC)' );
		$html  .= '</a>';
	}

	return $html ? '<div class="chamados-fotos">' . $html . '</div>' : '';
}

/* Limite de tentativas --------------------------------------------------------- */

/**
 * Registra uma tentativa e diz se passou do limite. Sem $quem, conta por
 * REMOTE_ADDR, que o visitante não controla. Guarda o hash, nunca o IP ou o e-mail.
 *
 * @param string $acao   Nome curto da ação.
 * @param int    $limite Tentativas permitidas na janela.
 * @param int    $janela Segundos.
 * @param string $quem   Conta por este valor, e não pelo IP.
 * @return bool true quando a requisição deve ser recusada.
 */
function chamados_limite_excedido( $acao, $limite, $janela, $quem = '' ) {
	$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$chave = 'chamados_rl_' . $acao . '_' . substr( wp_hash( '' !== $quem ? $quem : $ip ), 0, 20 );

	return chamados_com_trava(
		$chave,
		static function () use ( $chave, $limite, $janela ) {
			$registro = get_transient( $chave );
			if ( ! is_array( $registro ) || time() - $registro['t'] >= $janela ) {
				$registro = array( 'n' => 0, 't' => time() );
			}
			++$registro['n'];
			set_transient( $chave, $registro, $janela );

			return $registro['n'] > $limite;
		}
	);
}

/**
 * O texto tem algo que um leitor de e-mail viraria link?
 *
 * @param string $texto Texto.
 * @return bool
 */
function chamados_tem_link( $texto ) {
	// Texto que não é UTF-8 válido (false) também conta como suspeito.
	return 0 !== preg_match( '#://|@|\w\.[a-z]{2,}#iu', (string) $texto );
}

/* Falhas e privacidade ------------------------------------------------------- */

/**
 * Registra uma falha para o painel (as 20 últimas).
 *
 * @param string $texto Descrição sem dado do cliente.
 */
function chamados_falha( $texto ) {
	$falhas   = (array) get_option( 'chamados_falhas', array() );
	$falhas[] = array( 'em' => time(), 'texto' => (string) $texto );
	update_option( 'chamados_falhas', array_slice( $falhas, -20 ), false );
}

/**
 * Chamados de um e-mail, para as ferramentas de dados pessoais do WordPress.
 *
 * @param string $email E-mail.
 * @return int[]
 */
function chamados_ids_do_email( $email ) {
	return get_posts(
		array(
			'post_type'      => CHAMADOS_TIPO,
			'post_status'    => array_keys( chamados_situacoes() ),
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_email', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => $email, // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
}

/**
 * Exporta os chamados do titular.
 *
 * @param string $email E-mail.
 * @return array
 */
function chamados_exportar( $email ) {
	$itens = array();
	foreach ( chamados_ids_do_email( $email ) as $id ) {
		$dados = array(
			array( 'name' => __( 'Protocolo', 'chamados' ), 'value' => get_the_title( $id ) ),
			array( 'name' => __( 'Nome', 'chamados' ), 'value' => esc_html( get_post_meta( $id, '_nome', true ) ) ),
			array( 'name' => __( 'Pedido', 'chamados' ), 'value' => esc_html( get_post_meta( $id, '_pedido', true ) ) ),
			array( 'name' => __( 'Motivo', 'chamados' ), 'value' => esc_html( get_post_meta( $id, '_motivo', true ) ) ),
		);
		foreach ( chamados_mensagens( $id ) as $mensagem ) {
			$dados[] = array( 'name' => get_the_date( 'd/m/Y H:i', $mensagem ), 'value' => esc_html( chamados_texto( $mensagem ) ) );
		}
		$itens[] = array( 'group_id' => 'chamados', 'group_label' => __( 'Atendimentos', 'chamados' ), 'item_id' => 'atendimento-' . $id, 'data' => $dados );
	}

	return array( 'data' => $itens, 'done' => true );
}

/**
 * Anonimiza os chamados encerrados do titular; os abertos ficam.
 *
 * @param string $email E-mail.
 * @return array
 */
function chamados_anonimizar( $email ) {
	$feitos  = 0;
	$abertos = 0;
	foreach ( chamados_ids_do_email( $email ) as $id ) {
		if ( 'chamado-resolvido' !== get_post_status( $id ) ) {
			++$abertos;
			continue;
		}
		foreach ( chamados_mensagens( $id, true ) as $mensagem ) {
			foreach ( chamados_fotos( $mensagem->ID ) as $foto ) {
				if ( empty( $foto['anexo'] ) || ! wp_delete_attachment( $foto['anexo'], true ) ) {
					wp_delete_file( chamados_foto_caminho( $foto ) );
				}
			}
			delete_post_meta( $mensagem->ID, '_fotos' );
			wp_update_post( array( 'ID' => $mensagem->ID, 'post_content' => __( '[removido a pedido do titular]', 'chamados' ) ) );
		}
		foreach ( array( '_email', '_nome', '_pedido', '_impressao' ) as $meta ) {
			delete_post_meta( $id, $meta );
		}
		++$feitos;
	}

	return array(
		'items_removed'  => $feitos > 0,
		'items_retained' => $abertos > 0,
		'messages'       => $abertos ? array( __( 'Há atendimento em aberto. Encerre antes de apagar.', 'chamados' ) ) : array(),
		'done'           => true,
	);
}

add_filter(
	'wp_privacy_personal_data_exporters',
	static function ( $lista ) {
		$lista['chamados'] = array( 'exporter_friendly_name' => __( 'Atendimentos', 'chamados' ), 'callback' => 'chamados_exportar' );
		return $lista;
	}
);
add_filter(
	'wp_privacy_personal_data_erasers',
	static function ( $lista ) {
		$lista['chamados'] = array( 'eraser_friendly_name' => __( 'Atendimentos', 'chamados' ), 'callback' => 'chamados_anonimizar' );
		return $lista;
	}
);
