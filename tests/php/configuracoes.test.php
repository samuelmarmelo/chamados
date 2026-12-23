<?php
/**
 * Testes das configurações: ligação dos campos, cor e gravação, sem WordPress.
 * Uso: php tests/php/configuracoes.test.php (sai com 1 se falhar).
 *
 * @package Chamados
 */

define( 'ABSPATH', __DIR__ . '/' );
require __DIR__ . '/stubs.php';
function chamados_proteger_fotos_antigas() { $GLOBALS['protegidas'] = ( $GLOBALS['protegidas'] ?? 0 ) + 1; } // Exercida no e2e.

final class Teste_Parada extends Exception {}
class Forminator_API {
	public static function get_form_fields( $id ) {
		$campos = array();
		foreach ( $GLOBALS['campos'][ $id ] ?? array() as $slug => $info ) {
			$campos[] = (object) array( 'slug' => $slug, 'type' => $info[0], 'field_label' => $info[1] );
		}
		return $campos;
	}
}
$GLOBALS['forms'] = array( 7 => array( 'forminator_forms', 'publish' ), 8 => array( 'forminator_forms', 'publish' ), 9 => array( 'forminator_forms', 'draft' ), 50 => array( 'page', 'publish' ) );
function absint( $v ) { return abs( (int) $v ); }
function get_post_type( $id ) { return $GLOBALS['forms'][ $id ][0] ?? false; }
function get_post_status( $id ) { return $GLOBALS['forms'][ $id ][1] ?? false; }
function wp_strip_all_tags( $v ) { return strip_tags( $v ); }
function wp_unslash( $v ) { return $v; }
function map_deep( $v, $f ) { return is_array( $v ) ? array_map( static function ( $i ) use ( $f ) { return map_deep( $i, $f ); }, $v ) : $f( $v ); }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_email( $v ) { return is_email( $v ) ? $v : ''; }
function is_email( $v ) { return (bool) filter_var( $v, FILTER_VALIDATE_EMAIL ); }
function sanitize_hex_color( $v ) { return preg_match( '/^#([0-9a-f]{3}){1,2}$/i', $v ) ? $v : null; }
function current_time( $f ) { return '2026-12-22 10:00:00'; }
function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_html__( $v ) { return $v; }
function admin_url( $v ) { return 'https://site.test/wp-admin/' . $v; }
function current_user_can( $c ) { return 'manage_options' === $c && $GLOBALS['pode']; }
function check_admin_referer() { if ( ! $GLOBALS['nonce'] ) { throw new Teste_Parada( 'nonce' ); } }
function wp_die( $m = '', $t = '', $a = array() ) { throw new Teste_Parada( (string) $a['response'] ); }
function wp_safe_redirect( $url ) { throw new Teste_Parada( 'salvo=1' === substr( $url, -7 ) ? 'salvo' : $url ); }

require dirname( __DIR__, 2 ) . '/chamados/includes/configuracoes.php';

$falhas = 0;
$total  = 0;
$igual  = static function ( $esperado, $obtido, $descricao ) use ( &$falhas, &$total ) {
	++$total;
	if ( $esperado === $obtido ) {
		echo "ok    {$descricao}\n";
		return;
	}
	++$falhas;
	echo "FALHA {$descricao}\n      esperado: " . var_export( $esperado, true ) . "\n      obtido:   " . var_export( $obtido, true ) . "\n";
};

// O formulário 7 tem os campos da loja de origem; o 8 é um contato simples.
$GLOBALS['campos'] = array(
	7 => array(
		'text-1'     => array( 'text', 'Número do <b>pedido</b>' ),
		'name-1'     => array( 'name', 'Nome' ),
		'email-1'    => array( 'email', 'E-mail' ),
		'select-1'   => array( 'select', 'Motivo do contato' ),
		'text-2'     => array( 'text', 'Motivo da devolução' ),
		'textarea-1' => array( 'textarea', 'Observações' ),
		'upload-1'   => array( 'upload', 'Foto' ),
	),
	8 => array( 'text-1' => array( 'text', 'Cidade' ), 'email-1' => array( 'email', '' ), 'textarea-1' => array( 'textarea', 'Mensagem' ) ),
);
$igual(
	array( 'email' => 'email-1', 'nome' => 'name-1', 'devolucao' => 'text-2', 'pedido' => 'text-1', 'motivo' => 'select-1', 'texto' => 'textarea-1', 'fotos' => 'upload-1' ),
	chamados_campos_detectar( chamados_form_campos( 7 ) ),
	'liga os sete campos do formulário completo'
);
$igual( array( 'email' => 'email-1', 'texto' => 'textarea-1' ), chamados_campos_detectar( chamados_form_campos( 8 ) ), 'no contato simples, não inventa campo' );

$igual( array( 'texto' => 'textarea-1' ), chamados_campos_detectar( array( 'textarea-1' => array( 'tipo' => 'textarea', 'rotulo' => 'Problema ou motivo da devolução' ) ) ), 'a única mensagem não vira motivo da devolução' );
$igual( '#000000', chamados_cor_do_texto( '#ffcd00' ), 'texto preto no amarelo' );
$igual( '#ffffff', chamados_cor_do_texto( '#1f2937' ), 'texto branco no azul-escuro' );
$igual( '#ffffff', chamados_cor_do_texto( '#00f' ), 'aceita cor de três dígitos' );
$igual( 0, chamados_form_id(), 'sem escolha, nenhum formulário ligado' );

$salvar = static function ( $troca = array(), $pode = true, $nonce = true ) {
	$GLOBALS['pode']  = $pode;
	$GLOBALS['nonce'] = $nonce;
	$_POST            = $troca + array( 'formulario' => '7', 'pagina' => '50', 'equipe' => 'equipe@exemplo.com', 'dias' => '9', 'prefixo' => 'ab', 'cor' => '#ffcd00' );
	try {
		chamados_config_salvar();
	} catch ( Teste_Parada $parada ) {
		return $parada->getMessage();
	}
	return 'não parou';
};
$igual( '403', $salvar( array(), false ), 'recusa quem não tem permissão' );
$igual( 'nonce', $salvar( array(), true, false ), 'recusa sem nonce válido' );
foreach ( array( 'inexistente' => '999', 'em rascunho' => '9', 'que é página' => '50', 'vazio' => '', 'em lista' => array( '7' ) ) as $caso => $id ) {
	$igual( '400', $salvar( array( 'formulario' => $id ) ), "recusa formulário {$caso}" );
}
$igual( '400', $salvar( array( 'equipe' => 'x' ) ), 'recusa e-mail inválido' );
$igual( '400', $salvar( array( 'prefixo' => 'A1' ) ), 'recusa início de protocolo com número' );
$igual( false, get_option( 'chamados_form_id', false ), 'recusa não grava nada' );

$igual( 'salvo', $salvar(), 'salva' );
$igual( 7, chamados_form_id(), 'liga o formulário' );
$igual( 'email-1', chamados_campos()['email'], 'liga os campos sozinho' );
$igual( '2026-12-22 10:00:00', get_option( 'chamados_desde' ), 'envios anteriores à escolha ficam de fora' );
$igual( array( 5, 'AB', '#ffcd00' ), array( get_option( 'chamados_dias' ), get_option( 'chamados_prefixo' ), chamados_cor() ), 'limita o prazo e grava prefixo e cor' );

update_option( 'chamados_desde', 'antes' );
$salvar( array( 'campos' => array( 'email' => 'email-1', 'texto' => 'textarea-1', 'motivo' => 'nao-existe', 'nome' => array( 'x' ), 'outro' => 'text-1' ) ) );
$igual( array( 'email' => 'email-1', 'texto' => 'textarea-1' ), chamados_campos(), 'o ajuste manual só aceita dado e campo que existem' );
$igual( 'antes', get_option( 'chamados_desde' ), 'salvar sem trocar o formulário não mexe na data de início' );
$salvar( array( 'formulario' => '8', 'campos' => array( 'email' => 'text-1' ) ) );
$igual( array( 'email' => 'email-1', 'texto' => 'textarea-1' ), chamados_campos(), 'trocar o formulário liga os campos do novo' );

echo "\n{$total} verificações, {$falhas} falha(s)\n";
exit( $falhas ? 1 : 0 );
