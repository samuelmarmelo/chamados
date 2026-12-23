<?php
/**
 * Testes do atualizador do Chamados (chamados/atualizacao/atualizador.php), sem
 * WordPress, sem banco e sem rede: as respostas do servidor de atualizações
 * são simuladas e a assinatura usa uma chave gerada aqui.
 *
 * Contrato: docs/ATUALIZADOR.md e docs/RELEASE.md.
 *
 * @package Chamados
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'CHAMADOS_VERSAO', '1.0.0' );
define( 'CHAMADOS_ARQUIVO', '/var/www/wp-content/plugins/chamados/chamados.php' );

// Stubs próprios: aqui a rede, os transients de site e o WP_Error são outros.
$GLOBALS['t_ganchos'] = array();
$GLOBALS['t_pode']    = array();
function add_filter( $nome, $cb, $prio = 10, $args = 1 ) { $GLOBALS['t_ganchos'][ $nome ] = $cb; return true; } // phpcs:ignore
function add_action( $nome, $cb, $prio = 10, $args = 1 ) { return add_filter( $nome, $cb, $prio, $args ); } // phpcs:ignore
function has_filter( $nome, $cb = false ) { return isset( $GLOBALS['t_ganchos'][ $nome ] ) ? 10 : false; } // phpcs:ignore
$GLOBALS['t_falhas'] = array();
function chamados_falha( $t ) { $GLOBALS['t_falhas'][] = $t; } // phpcs:ignore
function current_user_can( $c ) { return ! empty( $GLOBALS['t_pode'][ $c ] ); } // phpcs:ignore
function __( $t ) { return $t; } // phpcs:ignore
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); } // phpcs:ignore
function esc_html__( $t ) { return esc_html( $t ); } // phpcs:ignore
function esc_url( $t ) { return esc_html( $t ); } // phpcs:ignore
function sanitize_key( $t ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $t ) ); } // phpcs:ignore
function trailingslashit( $t ) { return rtrim( (string) $t, '/\\' ) . '/'; } // phpcs:ignore
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } // phpcs:ignore

$falhas = 0;
$total  = 0;
function confere( $nome, $obtido, $esperado ) { // phpcs:ignore
	global $falhas, $total;
	++$total;
	if ( $obtido !== $esperado ) {
		++$falhas;
		fwrite( STDERR, "FALHOU: {$nome}\n  esperado: " . var_export( $esperado, true ) . "\n  obtido:   " . var_export( $obtido, true ) . "\n" );
	}
}

/* Stubs extras ------------------------------------------------------------------ */

class WP_Error { // phpcs:ignore
	public $codigo;
	public $mensagem;
	public function __construct( $codigo = '', $mensagem = '' ) {
		$this->codigo   = $codigo;
		$this->mensagem = $mensagem;
	}
	public function get_error_code() {
		return $this->codigo;
	}
	public function get_error_message() {
		return $this->mensagem;
	}
}
function is_wp_error( $x ) { // phpcs:ignore
	return $x instanceof WP_Error;
}

$GLOBALS['t_basename'] = 'chamados/chamados.php';
function plugin_basename( $arquivo ) { // phpcs:ignore
	return $GLOBALS['t_basename'];
}

$GLOBALS['t_site'] = array();
function get_site_transient( $k ) { // phpcs:ignore
	return isset( $GLOBALS['t_site'][ $k ] ) ? $GLOBALS['t_site'][ $k ] : false;
}
function set_site_transient( $k, $v, $t = 0 ) { // phpcs:ignore
	$GLOBALS['t_site'][ $k ]     = $v;
	$GLOBALS['t_site_ttl'][ $k ] = $t;
	return true;
}
function delete_site_transient( $k ) { // phpcs:ignore
	unset( $GLOBALS['t_site'][ $k ] );
	return true;
}
$GLOBALS['t_opcoes_site'] = array();
function get_site_option( $k, $padrao = false ) { // phpcs:ignore
	return array_key_exists( $k, $GLOBALS['t_opcoes_site'] ) ? $GLOBALS['t_opcoes_site'][ $k ] : $padrao;
}
function update_site_option( $k, $v ) { // phpcs:ignore
	$GLOBALS['t_opcoes_site'][ $k ] = $v;
	return true;
}

// Rede simulada: uma resposta por endereço; cada pedido fica anotado.
$GLOBALS['t_rede']    = array();
$GLOBALS['t_pedidos'] = array();
function wp_safe_remote_get( $url, $args = array() ) { // phpcs:ignore
	$GLOBALS['t_pedidos'][] = array( $url, $args );
	if ( ! isset( $GLOBALS['t_rede'][ $url ] ) ) {
		return new WP_Error( 'http_request_failed', 'sem rede' );
	}
	$r = $GLOBALS['t_rede'][ $url ];
	if ( ! empty( $args['stream'] ) && isset( $args['filename'] ) ) {
		$corpo = isset( $r['body'] ) ? $r['body'] : '';
		if ( isset( $args['limit_response_size'] ) ) {
			$corpo = substr( $corpo, 0, (int) $args['limit_response_size'] );
		}
		file_put_contents( $args['filename'], $corpo );
		$r['body'] = '';
	}
	return $r;
}
function wp_remote_retrieve_response_code( $r ) { // phpcs:ignore
	return is_array( $r ) && isset( $r['response']['code'] ) ? $r['response']['code'] : '';
}
function wp_remote_retrieve_body( $r ) { // phpcs:ignore
	return is_array( $r ) && isset( $r['body'] ) ? $r['body'] : '';
}
function wp_remote_retrieve_header( $r, $nome ) { // phpcs:ignore
	return is_array( $r ) && isset( $r['headers'][ $nome ] ) ? $r['headers'][ $nome ] : '';
}
$GLOBALS['t_tmp'] = sys_get_temp_dir() . '/chamados-atualizador-' . getmypid() . '-' . mt_rand();
mkdir( $GLOBALS['t_tmp'] );
function wp_tempnam( $prefixo = '' ) { // phpcs:ignore
	return tempnam( $GLOBALS['t_tmp'], 'r' );
}
$GLOBALS['t_apagados'] = array();
function wp_delete_file( $arquivo ) { // phpcs:ignore
	$GLOBALS['t_apagados'][] = $arquivo;
	if ( is_file( $arquivo ) ) {
		unlink( $arquivo );
	}
}
function get_file_data( $arquivo, $campos ) { // phpcs:ignore
	$texto = (string) file_get_contents( $arquivo );
	$saida = array();
	foreach ( $campos as $chave => $nome ) {
		$saida[ $chave ] = preg_match( '/^[ \t\/*#@]*' . preg_quote( $nome, '/' ) . ':(.*)$/mi', $texto, $m ) ? trim( $m[1] ) : '';
	}
	return $saida;
}
class Teste_FS { // phpcs:ignore
	public function move( $de, $para, $sobrescrever = false ) {
		return rename( rtrim( $de, '/' ), rtrim( $para, '/' ) );
	}
}
$GLOBALS['wp_filesystem'] = new Teste_FS();

// Chave de teste no lugar das chaves reais.
$par            = sodium_crypto_sign_keypair();
$GLOBALS['t_k'] = array(
	'secreta' => sodium_crypto_sign_secretkey( $par ),
	'publica' => bin2hex( sodium_crypto_sign_publickey( $par ) ),
);
function chamados_atualizador_chaves(): array { // phpcs:ignore
	return array( $GLOBALS['t_k']['publica'] );
}

require __DIR__ . '/../../chamados/atualizacao/chaves.php';
require __DIR__ . '/../../chamados/atualizacao/atualizador.php';

/* Fixtures ------------------------------------------------------------------------ */

const T_DL = 'https://github.com/samuelmarmelo/chamados/releases/download/';

function t_release( string $versao = '1.1.0', array $troca = array() ): array { // phpcs:ignore
	$tag  = 'v' . $versao;
	$zip  = 'chamados-' . $tag . '.zip';
	$base = array(
		'tag_name'     => $tag,
		'draft'        => false,
		'prerelease'   => false,
		'published_at' => '2026-11-16T12:00:00Z',
		'body'         => "Notas <script>alert(1)</script>\n- item",
		'assets'       => array(
			array(
				'name'                 => $zip,
				'size'                 => 4000,
				'state'                => 'uploaded',
				'created_at'           => '2026-11-16T11:59:00Z',
				'browser_download_url' => T_DL . $tag . '/' . $zip,
			),
			array(
				'name'                 => $zip . '.sha256',
				'size'                 => 84,
				'state'                => 'uploaded',
				'created_at'           => '2026-11-16T11:59:00Z',
				'browser_download_url' => T_DL . $tag . '/' . $zip . '.sha256',
			),
			array(
				'name'                 => $zip . '.sig',
				'size'                 => 129,
				'state'                => 'uploaded',
				'created_at'           => '2026-11-16T11:59:00Z',
				'browser_download_url' => T_DL . $tag . '/' . $zip . '.sig',
			),
		),
	);
	return array_replace( $base, $troca );
}

/** Publica na rede simulada a versão com o zip, o .sha256 e o .sig. */
function t_publicar( string $versao, string $zip, array $opcoes = array() ) { // phpcs:ignore
	$tag  = 'v' . $versao;
	$nome = 'chamados-' . $tag . '.zip';
	$hex  = hash( 'sha256', $zip );
	$msg  = chamados_atualizador_mensagem( $tag, $nome, isset( $opcoes['hex_assinado'] ) ? $opcoes['hex_assinado'] : $hex );
	$sig  = bin2hex( sodium_crypto_sign_detached( isset( $opcoes['msg'] ) ? $opcoes['msg'] : $msg, isset( $opcoes['secreta'] ) ? $opcoes['secreta'] : $GLOBALS['t_k']['secreta'] ) ) . "\n";
	$sha  = ( isset( $opcoes['hex_publicado'] ) ? $opcoes['hex_publicado'] : $hex ) . '  ' . $nome . "\n";
	$json = t_release( $versao );
	if ( isset( $opcoes['data'] ) ) {
		$json['published_at'] = $opcoes['data'];
		foreach ( $json['assets'] as $i => $x ) {
			$json['assets'][ $i ]['created_at'] = isset( $opcoes['data_arquivos'] ) ? $opcoes['data_arquivos'] : $opcoes['data'];
		}
	}

	$json['assets'][0]['size'] = isset( $opcoes['tamanho'] ) ? $opcoes['tamanho'] : strlen( $zip );
	$json['assets'][1]['size'] = strlen( $sha );
	$json['assets'][2]['size'] = strlen( $sig );
	if ( isset( $opcoes['digest'] ) ) {
		$json['assets'][0]['digest'] = $opcoes['digest'];
	}
	$GLOBALS['t_rede'] = array(
		'https://api.github.com/repos/samuelmarmelo/chamados/releases/latest' => array(
			'response' => array( 'code' => 200 ),
			'body'     => json_encode( $json ),
		),
	);
	foreach ( array( $nome => $zip, $nome . '.sha256' => $sha, $nome . '.sig' => $sig ) as $arquivo => $corpo ) {
		$assinado = 'https://release-assets.githubusercontent.com/x/' . rawurlencode( $arquivo ) . '?sig=abc';

		$GLOBALS['t_rede'][ T_DL . $tag . '/' . $arquivo ] = array(
			'response' => array( 'code' => 302 ),
			'headers'  => array( 'location' => isset( $opcoes['destino'] ) ? $opcoes['destino'] : $assinado ),
			'body'     => '',
		);
		$GLOBALS['t_rede'][ $assinado ] = array(
			'response' => array( 'code' => 200 ),
			'body'     => $corpo,
		);
	}
	$GLOBALS['t_site']    = array();
	$GLOBALS['t_pedidos'] = array();
}

function codigo_de( $x ) { // phpcs:ignore
	return is_wp_error( $x ) ? $x->get_error_code() : '';
}

/* 1. Ganchos só no plugin próprio --------------------------------------------------- */

confere( 'plugin próprio', chamados_atualizador_plugin_proprio(), true );
foreach ( array( 'update_plugins_github.com', 'upgrader_pre_download', 'upgrader_source_selection', 'auto_update_plugin', 'plugins_api' ) as $gancho ) {
	confere( "gancho {$gancho}", false !== has_filter( $gancho ), true );
}
$GLOBALS['t_basename'] = 'meu-plugin/includes/chamados/chamados.php';
confere( 'cópia embutida não é plugin próprio', chamados_atualizador_plugin_proprio(), false );
confere( 'cópia embutida: sem oferta', chamados_atualizador_oferta( false, array(), 'chamados/chamados.php' ), false );
$GLOBALS['t_basename'] = 'chamados/chamados.php';

/* 2. Regras puras -------------------------------------------------------------------- */

foreach ( array( '1.0.0', '0.1.0', '10.20.30', '9999.0.1' ) as $v ) {
	confere( "versão válida {$v}", chamados_atualizador_versao_valida( $v ), true );
}
foreach ( array( '1.0', '01.0.0', '1.0.0-beta', "1.0.0\n", ' 1.0.0', '10000.0.0', 1, null ) as $v ) {
	confere( 'versão inválida ' . var_export( $v, true ), chamados_atualizador_versao_valida( $v ), false );
}
confere( 'mensagem assinada', chamados_atualizador_mensagem( 'v1.2.3', 'chamados-v1.2.3.zip', str_repeat( 'a', 64 ) ), "chamados-release-v1\ntag: v1.2.3\narquivo: chamados-v1.2.3.zip\nsha256: " . str_repeat( 'a', 64 ) . "\n" );

$r = chamados_atualizador_regra_release( t_release() );
confere( 'release válida', array( $r['ok'], $r['versao'], $r['tag'], $r['zip']['tamanho'], $r['data'] ), array( true, '1.1.0', 'v1.1.0', 4000, '2026-11-16T12:00:00Z' ) );
confere( 'release: resposta inválida', chamados_atualizador_regra_release( 'x' )['erro'], 'resposta' );
confere( 'release: rascunho', chamados_atualizador_regra_release( t_release( '1.1.0', array( 'draft' => true ) ) )['erro'], 'rascunho' );
confere( 'release: pré-versão', chamados_atualizador_regra_release( t_release( '1.1.0', array( 'prerelease' => true ) ) )['erro'], 'rascunho' );
confere( 'release: tag sem v', chamados_atualizador_regra_release( t_release( '1.1.0', array( 'tag_name' => '1.1.0' ) ) )['erro'], 'tag' );
confere( 'release: tag inválida', chamados_atualizador_regra_release( t_release( '1.1.0', array( 'tag_name' => 'v1.1.0-rc1' ) ) )['erro'], 'tag' );

$x = t_release();
$x['assets'][0]['browser_download_url'] = 'https://evil.example/chamados-v1.1.0.zip';
confere( 'release: endereço de outro host', chamados_atualizador_regra_release( $x )['erro'], 'endereco' );
$x = t_release();
$x['assets'][0]['browser_download_url'] = T_DL . 'v1.0.0/chamados-v1.1.0.zip';
confere( 'release: endereço de outra tag', chamados_atualizador_regra_release( $x )['erro'], 'endereco' );
$x = t_release();
$x['assets'][0]['size'] = 5242881;
confere( 'release: zip acima do limite', chamados_atualizador_regra_release( $x )['erro'], 'tamanho' );
$x = t_release();
$x['assets'][2]['size'] = 2000;
confere( 'release: .sig acima do limite', chamados_atualizador_regra_release( $x )['erro'], 'tamanho' );
$x = t_release();
$x['assets'][1]['state'] = 'starter';
confere( 'release: arquivo não enviado', chamados_atualizador_regra_release( $x )['erro'], 'estado' );
$x = t_release();
unset( $x['assets'][2] );
confere( 'release: sem .sig', chamados_atualizador_regra_release( $x )['erro'], 'arquivos' );
$x = t_release();
$x['assets'][] = $x['assets'][0];
confere( 'release: zip duplicado', chamados_atualizador_regra_release( $x )['erro'], 'duplicado' );
$x = t_release();
$x['assets'][0]['digest'] = 'sha256:' . str_repeat( 'b', 64 );
confere( 'release: digest da API lido', chamados_atualizador_regra_release( $x )['zip']['digest'], str_repeat( 'b', 64 ) );
$x = t_release();
$x['assets'][0]['digest'] = 'md5:abc';
confere( 'release: digest estranho ignorado', chamados_atualizador_regra_release( $x )['zip']['digest'], '' );

foreach ( array( 'https://release-assets.githubusercontent.com/a?b=c', 'https://objects.githubusercontent.com/x', 'https://OBJECTS.githubusercontent.com:443/x' ) as $u ) {
	confere( "destino aceito {$u}", chamados_atualizador_regra_destino( $u ), true );
}
foreach ( array( 'https://raw.githubusercontent.com/x', 'https://gist.githubusercontent.com/x', 'http://objects.githubusercontent.com/x', 'https://githubusercontent.com/x', 'https://objects.githubusercontent.com.evil.com/x', 'https://a.b.githubusercontent.com/x', 'https://user:pw@objects.githubusercontent.com/x', 'https://objects.githubusercontent.com:8443/x', 'https://evil.com/?h=objects.githubusercontent.com', "https://objects.githubusercontent.com/x\n", '', array( 'x' ) ) as $u ) {
	confere( 'destino recusado ' . var_export( $u, true ), chamados_atualizador_regra_destino( $u ), false );
}

$h = str_repeat( 'c', 64 );
confere( 'sha256 lido', chamados_atualizador_regra_sha256( "{$h}  chamados-v1.1.0.zip\n", 'chamados-v1.1.0.zip' ), $h );
confere( 'sha256 sem quebra final', chamados_atualizador_regra_sha256( "{$h}  chamados-v1.1.0.zip", 'chamados-v1.1.0.zip' ), $h );
confere( 'sha256 de outro arquivo', chamados_atualizador_regra_sha256( "{$h}  chamados-v1.0.0.zip\n", 'chamados-v1.1.0.zip' ), '' );
confere( 'sha256 maiúsculo', chamados_atualizador_regra_sha256( strtoupper( $h ) . "  chamados-v1.1.0.zip\n", 'chamados-v1.1.0.zip' ), '' );
confere( 'sha256 com duas linhas', chamados_atualizador_regra_sha256( "{$h}  chamados-v1.1.0.zip\n{$h}  x\n", 'chamados-v1.1.0.zip' ), '' );

$msg = chamados_atualizador_mensagem( 'v1.1.0', 'chamados-v1.1.0.zip', $h );
$sig = bin2hex( sodium_crypto_sign_detached( $msg, $GLOBALS['t_k']['secreta'] ) );
confere( 'assinatura válida', chamados_atualizador_assinatura_valida( $msg, $sig . "\n", chamados_atualizador_chaves() ), true );
confere( 'assinatura de outra mensagem', chamados_atualizador_assinatura_valida( str_replace( 'v1.1.0', 'v1.2.0', $msg ), $sig, chamados_atualizador_chaves() ), false );
confere( 'assinatura com outra chave', chamados_atualizador_assinatura_valida( $msg, $sig, array( bin2hex( sodium_crypto_sign_publickey( sodium_crypto_sign_keypair() ) ) ) ), false );
confere( 'assinatura sem chave', chamados_atualizador_assinatura_valida( $msg, $sig, array() ), false );
confere( 'assinatura mal formada', chamados_atualizador_assinatura_valida( $msg, substr( $sig, 2 ), chamados_atualizador_chaves() ), false );
confere( 'assinatura maiúscula recusada', chamados_atualizador_assinatura_valida( $msg, strtoupper( $sig ), chamados_atualizador_chaves() ), false );
confere( 'chave mal formada é pulada', chamados_atualizador_assinatura_valida( $msg, $sig, array( 'xyz', $GLOBALS['t_k']['publica'] ) ), true );

/* 3. Download e conferência ---------------------------------------------------------- */

$zip = random_bytes( 3000 );
t_publicar( '1.1.0', $zip );
$release = chamados_atualizador_release();
confere( 'leitura da versão', $release['ok'], true );
confere( 'leitura em cache por 6 h', $GLOBALS['t_site_ttl']['chamados_atualizador_release'], 21600 );
$pedido = $GLOBALS['t_pedidos'][0][1];
confere( 'leitura sem token', isset( $pedido['headers']['Authorization'] ), false );
confere( 'leitura sem endereço do site no User-Agent', $pedido['user-agent'], 'Chamados/1.0.0; WordPress' );
confere( 'leitura sem seguir redirecionamento', $pedido['redirection'], 0 );

$arquivo = chamados_atualizador_baixar_conferido( $release );
confere( 'pacote conferido', is_string( $arquivo ) && is_file( $arquivo ) && file_get_contents( $arquivo ) === $zip, true );
foreach ( $GLOBALS['t_pedidos'] as $p ) {
	confere( 'download sem seguir redirecionamento ' . $p[0], $p[1]['redirection'], 0 );
	confere( 'download sem token ' . $p[0], isset( $p[1]['headers']['Authorization'] ), false );
}
if ( is_string( $arquivo ) ) {
	unlink( $arquivo );
}

// Zip trocado no caminho (o .sha256 e a assinatura são de outro conteúdo).
t_publicar( '1.1.0', $zip, array( 'hex_publicado' => hash( 'sha256', 'outro' ), 'hex_assinado' => hash( 'sha256', 'outro' ) ) );
$GLOBALS['t_apagados'] = array();
$erro                  = chamados_atualizador_baixar_conferido( chamados_atualizador_release() );
confere( 'zip diferente do checksum: recusado', codigo_de( $erro ), 'chamados_atualizador_checksum' );
confere( 'arquivos temporários apagados', count( $GLOBALS['t_apagados'] ) >= 3, true );

// Checksum certo, assinatura de outra chave (servidor comprometido).
t_publicar( '1.1.0', $zip, array( 'secreta' => sodium_crypto_sign_secretkey( sodium_crypto_sign_keypair() ) ) );
confere( 'assinatura de chave estranha: recusado', codigo_de( chamados_atualizador_baixar_conferido( chamados_atualizador_release() ) ), 'chamados_atualizador_assinatura' );

// Assinatura de outra versão reaproveitada.
t_publicar( '1.1.0', $zip, array( 'msg' => chamados_atualizador_mensagem( 'v1.0.9', 'chamados-v1.0.9.zip', hash( 'sha256', $zip ) ) ) );
confere( 'assinatura de outra versão: recusado', codigo_de( chamados_atualizador_baixar_conferido( chamados_atualizador_release() ) ), 'chamados_atualizador_assinatura' );

// Digest da API diferente.
t_publicar( '1.1.0', $zip, array( 'digest' => 'sha256:' . str_repeat( 'd', 64 ) ) );
confere( 'digest da API diferente: recusado', codigo_de( chamados_atualizador_baixar_conferido( chamados_atualizador_release() ) ), 'chamados_atualizador_checksum' );

// Tamanho publicado diferente do baixado.
t_publicar( '1.1.0', $zip, array( 'tamanho' => 2999 ) );
confere( 'tamanho diferente: recusado', codigo_de( chamados_atualizador_baixar_conferido( chamados_atualizador_release() ) ), 'chamados_atualizador_tamanho' );

// Redirecionamento para host estranho.
t_publicar( '1.1.0', $zip, array( 'destino' => 'https://evil.example/zip' ) );
confere( 'redirecionamento estranho: recusado', codigo_de( chamados_atualizador_baixar_conferido( chamados_atualizador_release() ) ), 'chamados_atualizador_endereco' );

// Endereço fora do prefixo nunca é pedido.
$GLOBALS['t_pedidos'] = array();
$erro                 = chamados_atualizador_baixar( 'https://evil.example/chamados.zip', 100 );
confere( 'download fora do prefixo: recusado sem pedido', array( codigo_de( $erro ), count( $GLOBALS['t_pedidos'] ) ), array( 'chamados_atualizador_endereco', 0 ) );

// Leitura forçada reaproveita leitura boa recente (limite da API por IP).
t_publicar( '1.1.0', $zip );
chamados_atualizador_release();
$GLOBALS['t_rede']    = array();
$GLOBALS['t_pedidos'] = array();
confere( 'forçada com leitura boa recente: sem pedido', array( chamados_atualizador_release( true )['ok'], count( $GLOBALS['t_pedidos'] ) ), array( true, 0 ) );
$GLOBALS['t_site']['chamados_atualizador_release']['lido_em'] -= 700;
$mantida = chamados_atualizador_release( true );
confere( 'leitura falhou: mantém a última boa', array( $mantida['ok'], $mantida['versao'], count( $GLOBALS['t_pedidos'] ) ), array( true, '1.1.0', 1 ) );
confere( 'leitura falhou: última boa por mais 30 min', $GLOBALS['t_site_ttl']['chamados_atualizador_release'], 1800 );
$GLOBALS['t_site']['chamados_atualizador_release']['lido_em'] -= 3600;
confere( 'leitura falhou e a boa tem mais de 1 h: some a oferta', chamados_atualizador_release( true )['ok'], false );

// Sem rede e sem leitura anterior: erro, cache curto.
$GLOBALS['t_rede'] = array();
$GLOBALS['t_site'] = array();
confere( 'sem rede: sem versão', chamados_atualizador_release()['ok'], false );
confere( 'sem rede: cache de 30 min', $GLOBALS['t_site_ttl']['chamados_atualizador_release'], 1800 );

// Corte das notas sem partir caractere.
$cortado = chamados_atualizador_cortar( str_repeat( 'a', 9 ) . 'ção', 10 );
confere( 'corte UTF-8 válido', 1 === preg_match( '//u', $cortado ), true );
confere( 'corte no limite', strlen( $cortado ) <= 10, true );

// Espera da atualização automática.
confere( 'espera: 48 h passadas', chamados_atualizador_regra_espera( '2026-11-01T00:00:00Z', strtotime( '2026-11-03T00:00:01Z' ), 172800 ), true );
confere( 'espera: menos de 48 h', chamados_atualizador_regra_espera( '2026-11-01T00:00:00Z', strtotime( '2026-11-02T23:59:59Z' ), 172800 ), false );
confere( 'espera: data inválida', chamados_atualizador_regra_espera( 'ontem', time(), 172800 ), false );

/* 4. Ganchos ------------------------------------------------------------------------- */

t_publicar( '1.1.0', $zip );
$oferta = chamados_atualizador_oferta( false, array(), 'chamados/chamados.php' );
confere( 'oferta: versão e pacote marcado', array( $oferta['version'], $oferta['package'] ), array( '1.1.0', 'chamados-assinado:' . T_DL . 'v1.1.0/chamados-v1.1.0.zip' ) );
confere( 'oferta: outro plugin intacto', chamados_atualizador_oferta( 'x', array(), 'outro/outro.php' ), 'x' );

confere( 'pre_download: pacote de outro plugin intacto', chamados_atualizador_pre_download( false, 'https://x/y.zip' ), false );
confere( 'pre_download: resposta anterior respeitada', chamados_atualizador_pre_download( 'ja', $oferta['package'] ), 'ja' );
confere( 'seleção sem download conferido: recusada', is_wp_error( chamados_atualizador_selecionar_pasta( '/x/chamados/', '/x/', null, array( 'plugin' => 'chamados/chamados.php' ) ) ), true );
$baixado = chamados_atualizador_pre_download( false, $oferta['package'] );
confere( 'pre_download: zip conferido', is_string( $baixado ) && file_get_contents( $baixado ) === $zip, true );
confere( 'pre_download: versão esperada', chamados_atualizador_esperada(), '1.1.0' );
if ( is_string( $baixado ) ) {
	unlink( $baixado );
}
t_publicar( '1.2.0', $zip );
confere( 'pre_download: versão mudou desde a oferta', is_wp_error( chamados_atualizador_pre_download( false, $oferta['package'] ) ), true );
t_publicar( '1.0.0', $zip );
$igual = chamados_atualizador_oferta( false, array(), 'chamados/chamados.php' );
confere( 'pre_download: nunca a mesma versão ou menor', is_wp_error( chamados_atualizador_pre_download( false, $igual['package'] ) ), true );

confere( 'recusa registrada para o painel', in_array( chamados_atualizador_texto_erro( 'versao' ), $GLOBALS['t_falhas'], true ), true );
chamados_atualizador_esperada( '1.1.0' );
chamados_atualizador_pre_download( false, 'https://x/y.zip' );
confere( 'download de outro pacote apaga a conferência anterior', chamados_atualizador_esperada(), '' );
confere( 'download recusado apaga a conferência anterior', chamados_atualizador_esperada(), '' );

// Pasta extraída.
t_publicar( '1.1.0', $zip );
$baixado = chamados_atualizador_pre_download( false, $oferta['package'] );
if ( is_string( $baixado ) ) {
	unlink( $baixado );
}
$extraida = $GLOBALS['t_tmp'] . '/extraida';
mkdir( $extraida . '/chamados-main', 0777, true );
file_put_contents( $extraida . '/chamados-main/chamados.php', "<?php\n/**\n * Plugin Name:       Chamados\n * Version:           1.1.0\n */\n" );
confere( 'seleção: outro plugin intacto', chamados_atualizador_selecionar_pasta( 'S', 'R', null, array( 'plugin' => 'outro/outro.php' ) ), 'S' );
$pasta = chamados_atualizador_selecionar_pasta( $extraida . '/chamados-main', $extraida, null, array( 'plugin' => 'chamados/chamados.php' ) );
confere( 'seleção: pasta vira chamados/', $pasta, $extraida . '/chamados/' );
confere( 'seleção: a conferência vale uma vez só', is_wp_error( chamados_atualizador_selecionar_pasta( $extraida . '/chamados/', $extraida, null, array( 'plugin' => 'chamados/chamados.php' ) ) ), true );
file_put_contents( $extraida . '/chamados/chamados.php', "<?php\n/**\n * Plugin Name:       Chamados\n * Version:           1.0.9\n */\n" );
chamados_atualizador_esperada( '1.1.0' );
confere( 'seleção: versão diferente da conferida', is_wp_error( chamados_atualizador_selecionar_pasta( $extraida . '/chamados/', $extraida, null, array( 'plugin' => 'chamados/chamados.php' ) ) ), true );
file_put_contents( $extraida . '/chamados/chamados.php', "<?php\n/**\n * Plugin Name:       Outro\n * Version:           1.1.0\n */\n" );
chamados_atualizador_esperada( '1.1.0' );
confere( 'seleção: outro plugin no pacote', is_wp_error( chamados_atualizador_selecionar_pasta( $extraida . '/chamados/', $extraida, null, array( 'plugin' => 'chamados/chamados.php' ) ) ), true );
confere( 'seleção: pasta fora da extração', is_wp_error( chamados_atualizador_preparar_pasta( '/outro/lugar/', $extraida, '1.1.0' ) ), true );

$item = (object) array( 'plugin' => 'chamados/chamados.php', 'new_version' => '1.1.0' );
t_publicar( '1.1.0', $zip, array( 'data' => '2026-01-01T00:00:00Z' ) );
confere( 'automática: pergunta se é forçada (null) fica null', chamados_atualizador_auto( null, $item ), null );
confere( 'automática: desligada pelo site fica desligada', chamados_atualizador_auto( false, $item ), false );
confere( 'automática: ligada e versão antiga', chamados_atualizador_auto( true, $item ), true );
t_publicar( '1.1.0', $zip, array( 'data' => gmdate( 'Y-m-d\TH:i:s\Z' ) ) );
confere( 'automática: versão publicada há menos de 48 h espera', chamados_atualizador_auto( true, $item ), false );
t_publicar( '1.1.0', $zip, array( 'data' => '2026-01-01T00:00:00Z', 'data_arquivos' => gmdate( 'Y-m-d\TH:i:s\Z' ) ) );
confere( 'automática: arquivo trocado depois recomeça a espera', chamados_atualizador_auto( true, $item ), false );
t_publicar( '1.1.0', $zip, array( 'data' => '2026-01-01T00:00:00Z' ) );
confere( 'automática: oferta de outra versão espera', chamados_atualizador_auto( true, (object) array( 'plugin' => 'chamados/chamados.php', 'new_version' => '1.2.0' ) ), false );
confere( 'automática: outro plugin intacto', chamados_atualizador_auto( true, (object) array( 'plugin' => 'x/x.php' ) ), true );

$GLOBALS['t_pode'] = array( 'update_plugins' => true );
$GLOBALS['t_opcoes_site'] = array( 'auto_update_plugins' => array( 'outro/outro.php' ) );
chamados_atualizador_auto_padrao();
confere( 'automática: entra na lista do site uma vez', $GLOBALS['t_opcoes_site']['auto_update_plugins'], array( 'outro/outro.php', 'chamados/chamados.php' ) );
$GLOBALS['t_opcoes_site']['auto_update_plugins'] = array( 'outro/outro.php' );
chamados_atualizador_auto_padrao();
confere( 'automática: escolha do site respeitada depois', $GLOBALS['t_opcoes_site']['auto_update_plugins'], array( 'outro/outro.php' ) );

t_publicar( '1.1.0', $zip );
$info = chamados_atualizador_detalhes( false, 'plugin_information', (object) array( 'slug' => 'chamados' ) );
confere( 'detalhes: versão', $info->version, '1.1.0' );
confere( 'detalhes: notas escapadas', false === strpos( $info->sections['changelog'], '<script>' ), true );
confere( 'detalhes: outro slug intacto', chamados_atualizador_detalhes( 'r', 'plugin_information', (object) array( 'slug' => 'outro' ) ), 'r' );

define( 'CHAMADOS_ATUALIZAR_AUTO', false );
confere( 'automática desligada pela constante', chamados_atualizador_auto( true, $item ), false );

/* 5. Textos -------------------------------------------------------------------------- */

foreach ( array( 'versao', 'endereco', 'download', 'tamanho', 'checksum', 'assinatura', 'pacote', 'sodium', 'outro' ) as $codigo ) {
	$texto = chamados_atualizador_texto_erro( $codigo );
	confere( "texto {$codigo} diz que nada foi instalado", false !== strpos( $texto, 'Nada foi instalado' ), true );
}

// Limpeza dos temporários do teste.
foreach ( array_merge( glob( $extraida . '/chamados/*' ) ?: array(), glob( $GLOBALS['t_tmp'] . '/*' ) ?: array() ) as $f ) {
	if ( is_file( $f ) ) {
		unlink( $f );
	}
}
foreach ( array( $extraida . '/chamados', $extraida, $GLOBALS['t_tmp'] ) as $d ) {
	if ( is_dir( $d ) ) {
		rmdir( $d );
	}
}

echo "{$total} conferências do atualizador do Chamados, {$falhas} falha(s).\n";
exit( $falhas > 0 ? 1 : 0 );
