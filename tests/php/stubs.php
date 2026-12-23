<?php
/**
 * Stubs mínimos do WordPress para testar o plugin na linha de comando
 * (sem WordPress, sem banco, sem rede). Só o que os testes usam.
 *
 * Estado global em $GLOBALS['wpstub']: opções, transients, ganchos, chamadas
 * HTTP registradas e o tratador de respostas HTTP de cada teste.
 *
 * @package Chamados
 */
defined( 'ABSPATH' ) || exit;

const HOUR_IN_SECONDS   = 3600;
const MINUTE_IN_SECONDS = 60;
const KB_IN_BYTES       = 1024;
const MB_IN_BYTES       = 1048576;

$GLOBALS['wpstub'] = array();

/** Zera o estado entre testes. */
function wpstub_reset() {
	$GLOBALS['wpstub'] = array(
		'options'    => array(),
		'transients' => array(),
		'filters'    => array(),
		'http'       => array(),
		'responder'  => null,
		'download'   => array(),
		'salts'      => array( 'auth' => 'sal-auth-teste', 'secure_auth' => 'sal-secure-teste' ),
		'themes'     => array( 'tema-de-teste' => '0.2.0' ),
	);
}
wpstub_reset();

function wp_doing_cron() { return false; }

class WP_Error {
	private $erros = array();

	public function __construct( $code = '', $message = '' ) {
		if ( '' !== $code ) {
			$this->add( $code, $message );
		}
	}

	public function add( $code, $message ) {
		$this->erros[ $code ][] = $message;
	}

	public function get_error_code() {
		$codigos = array_keys( $this->erros );
		return $codigos ? $codigos[0] : '';
	}

	public function get_error_codes() {
		return array_keys( $this->erros );
	}

	public function get_error_message() {
		$codigo = $this->get_error_code();
		return '' !== $codigo ? $this->erros[ $codigo ][0] : '';
	}
}

function is_wp_error( $thing ) {
	return $thing instanceof WP_Error;
}

function __( $text, $domain = 'default' ) {
	unset( $domain );
	return $text;
}

function esc_url_raw( $url ) {
	return (string) $url;
}

function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- stub do próprio wp_parse_url.
}

function trailingslashit( $value ) {
	return rtrim( (string) $value, '/\\' ) . '/';
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['wpstub']['filters'][ $hook ][] = array( $callback, $priority, $args );
	return true;
}

function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	return add_filter( $hook, $callback, $priority, $args );
}

function remove_filter( $hook, $callback, $priority = 10 ) {
	foreach ( $GLOBALS['wpstub']['filters'][ $hook ] ?? array() as $index => $item ) {
		if ( $item[0] === $callback && $item[1] === $priority ) {
			unset( $GLOBALS['wpstub']['filters'][ $hook ][ $index ] );
			return true;
		}
	}
	return false;
}

function apply_filters( $hook, $value, ...$args ) {
	foreach ( $GLOBALS['wpstub']['filters'][ $hook ] ?? array() as $item ) {
		$value = call_user_func_array( $item[0], array_slice( array_merge( array( $value ), $args ), 0, $item[2] ) );
	}
	return $value;
}

function has_filter( $hook, $callback ) {
	foreach ( $GLOBALS['wpstub']['filters'][ $hook ] ?? array() as $item ) {
		if ( $item[0] === $callback ) {
			return true;
		}
	}
	return false;
}

function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['wpstub']['options'] ) ? $GLOBALS['wpstub']['options'][ $name ] : $default;
}

function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	$GLOBALS['wpstub']['options'][ $name ] = $value;
	return true;
}

function get_site_transient( $name ) {
	return $GLOBALS['wpstub']['transients'][ $name ] ?? false;
}

function set_site_transient( $name, $value, $expiration = 0 ) {
	unset( $expiration );
	$GLOBALS['wpstub']['transients'][ $name ] = $value;
	return true;
}

function delete_site_transient( $name ) {
	unset( $GLOBALS['wpstub']['transients'][ $name ] );
	return true;
}

function wp_salt( $scheme = 'auth' ) {
	return $GLOBALS['wpstub']['salts'][ $scheme ] ?? '';
}

/** Tema falso: só exists() e get( 'Version' ). */
class WPStub_Theme {
	private $version;

	public function __construct( $version ) {
		$this->version = $version;
	}

	public function exists() {
		return null !== $this->version;
	}

	public function get( $header ) {
		return 'Version' === $header ? $this->version : '';
	}
}

function wp_get_theme( $stylesheet = '' ) {
	return new WPStub_Theme( $GLOBALS['wpstub']['themes'][ $stylesheet ] ?? null );
}

/** Registra a chamada e devolve o que o tratador do teste decidir. */
function wp_remote_get( $url, $args = array() ) {
	$GLOBALS['wpstub']['http'][] = array( 'url' => $url, 'args' => $args );
	$responder                   = $GLOBALS['wpstub']['responder'];
	return is_callable( $responder ) ? $responder( $url, $args ) : new WP_Error( 'http_request_failed', 'sem tratador' );
}

/** Resposta HTTP falsa. */
function wpstub_resposta( $code, $body = '', $headers = array() ) {
	return array(
		'response' => array( 'code' => $code ),
		'body'     => is_string( $body ) ? $body : json_encode( $body ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- stub.
		'headers'  => $headers,
	);
}

function wp_remote_retrieve_response_code( $response ) {
	return is_array( $response ) ? (int) ( $response['response']['code'] ?? 0 ) : '';
}

function wp_remote_retrieve_body( $response ) {
	return is_array( $response ) ? (string) ( $response['body'] ?? '' ) : '';
}

function wp_remote_retrieve_header( $response, $header ) {
	if ( ! is_array( $response ) ) {
		return '';
	}
	foreach ( (array) ( $response['headers'] ?? array() ) as $name => $value ) {
		if ( strtolower( $name ) === strtolower( $header ) ) {
			return $value;
		}
	}
	return '';
}

/**
 * Download falso: passa os argumentos pelo filtro http_request_args (como o
 * core), registra o que iria na requisição e grava um arquivo do tamanho
 * configurado em $GLOBALS['wpstub']['download']['tamanho'].
 */
function download_url( $url, $timeout = 300 ) {
	$args = apply_filters(
		'http_request_args',
		array(
			'timeout' => $timeout,
			'headers' => array( 'Authorization' => 'Bearer nao-pode-ir' ),
		),
		$url
	);
	$GLOBALS['wpstub']['download'][] = array( 'url' => $url, 'args' => $args );
	if ( ! empty( $GLOBALS['wpstub']['download_erro'] ) ) {
		return new WP_Error( 'http_404', 'falhou' );
	}
	$arquivo = tempnam( sys_get_temp_dir(), 'wpstub' );
	file_put_contents( $arquivo, str_repeat( 'z', (int) ( $GLOBALS['wpstub']['download_tamanho'] ?? 10 ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- stub de teste.
	return $arquivo;
}

function wp_delete_file( $file ) {
	if ( is_string( $file ) && is_file( $file ) ) {
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- stub do próprio wp_delete_file (arquivo temporário do teste).
	}
}

/** Lê cabeçalhos "Nome: valor" do início do arquivo, como o core. */
function get_file_data( $file, $headers ) {
	$texto = (string) file_get_contents( $file, false, null, 0, 8192 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- stub de teste.
	$saida = array();
	foreach ( $headers as $chave => $nome ) {
		$saida[ $chave ] = preg_match( '/^[ \t\/*#@]*' . preg_quote( $nome, '/' ) . ':(.*)$/mi', $texto, $m ) ? trim( $m[1] ) : '';
	}
	return $saida;
}

/** $wp_filesystem falso: só move(). */
class WPStub_Filesystem {
	public function move( $source, $destination, $overwrite = false ) {
		unset( $overwrite );
		return rename( rtrim( $source, '/' ), rtrim( $destination, '/' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- stub de teste.
	}
}
$GLOBALS['wp_filesystem'] = new WPStub_Filesystem();
