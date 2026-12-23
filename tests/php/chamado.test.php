<?php
/**
 * Testes do atendimento com protocolo, sem WordPress: banco de mentira em memória.
 * Uso: php tests/php/chamado.test.php (sai com 1 se falhar).
 *
 * @package Chamados
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'COOKIEPATH', '/' );
define( 'DB_NAME', 'teste' );

require __DIR__ . '/stubs.php';

class WP_Post {
	public $ID, $post_type, $post_status, $post_title = '', $post_content = '', $post_parent = 0, $criado;
}
class Forminator_API {
	public static function get_entry( $form, $id ) {
		return (object) array( 'meta_data' => $GLOBALS['envios'][ $id ] );
	}
}

$GLOBALS['travas'] = 0;
$GLOBALS['wpdb']   = new class() {
	public $prefix = 'wp_';
	public function suppress_errors( $v = true ) { return false; }
	public function prepare( $sql ) { return $sql; }
	public function get_var( $sql ) { $GLOBALS['travas'] += false !== strpos( $sql, 'GET_LOCK' ) ? 1 : -1; return 1; }
};
$GLOBALS['posts']  = array();
$GLOBALS['metas']  = array();
$GLOBALS['envios'] = array();
$GLOBALS['fila']   = array();
$GLOBALS['avisos'] = 0;
$GLOBALS['quebrar_insert'] = false;

function wp_timezone() { return new DateTimeZone( 'America/Sao_Paulo' ); }
function wp_date( $f, $t = null ) { return ( new DateTimeImmutable( '@' . ( $t ?? time() ) ) )->setTimezone( wp_timezone() )->format( $f ); }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_textarea_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_email( $v ) { return is_email( $v ) ? $v : ''; }
function is_email( $v ) { return (bool) filter_var( $v, FILTER_VALIDATE_EMAIL ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_slash( $v ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES ); }
function esc_html__( $v ) { return esc_html( $v ); }
function esc_url( $v ) { return $v; }
function admin_url( $v ) { return 'https://loja.test/wp-admin/' . $v; }
function home_url( $v ) { return 'https://loja.test' . $v; }
function add_query_arg( $a, $u ) { return $u . '?' . http_build_query( $a ); }
function is_ssl() { return true; }
function wp_mail() { ++$GLOBALS['avisos']; return true; }
function get_post_type( $id ) { return 4321 === $id ? 'forminator_forms' : false; }
function get_permalink( $id ) { return 'https://site.test/suporte/'; }
function wp_hash( $v ) { return hash( 'sha256', $v ); }
function get_transient( $k ) { return $GLOBALS['wpstub']['transients'][ $k ] ?? false; }
function set_transient( $k, $v ) { $GLOBALS['wpstub']['transients'][ $k ] = $v; }
function wp_unslash( $v ) { return $v; }
function wp_check_filetype_and_ext( $arquivo, $nome ) { return '.png' === substr( $nome, -4 ) ? array( 'ext' => 'png', 'type' => 'image/png' ) : array( 'ext' => false, 'type' => false ); }
function wp_normalize_path( $v ) { return str_replace( '\\', '/', $v ); }
function untrailingslashit( $v ) { return rtrim( $v, '/' ); }
function wp_upload_dir() { return array( 'basedir' => $GLOBALS['uploads'] ); }
function sanitize_file_name( $v ) { return $v; }
function forminator_get_upload_path( $form, $sub ) { return $GLOBALS['uploads'] . '/forminator/' . $form . '_x/' . $sub; }
function forminator_get_upload_url( $form, $sub ) { return 'https://site.test/uploads/forminator/' . $form . '_x/' . $sub; }
function forminator_upload_root_temp() { return $GLOBALS['uploads'] . '/forminator/temp'; }
function as_schedule_single_action( $q, $g, $args ) { $GLOBALS['fila'][] = $args; return 1; }
function wp_insert_post( $d ) {
	if ( $GLOBALS['quebrar_insert'] ) {
		throw new Error( 'banco fora do ar' );
	}
	$p     = new WP_Post();
	$p->ID = count( $GLOBALS['posts'] ) + 1;
	foreach ( array( 'post_type', 'post_status', 'post_title', 'post_content', 'post_parent' ) as $c ) {
		$p->$c = $d[ $c ] ?? $p->$c;
	}
	$p->criado = time();
	$GLOBALS['posts'][ $p->ID ] = $p;
	$GLOBALS['metas'][ $p->ID ] = array_map( static function ( $v ) { return array( $v ); }, $d['meta_input'] ?? array() );
	return $p->ID;
}
function wp_update_post( $d ) { foreach ( $d as $c => $v ) { if ( 'ID' !== $c ) { $GLOBALS['posts'][ $d['ID'] ]->$c = $v; } } }
function wp_delete_post( $id ) { unset( $GLOBALS['posts'][ $id ] ); }
function get_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
function get_post_status( $id ) { return 4321 === $id ? 'publish' : get_post( $id )->post_status; }
function get_the_title( $id ) { return get_post( $id )->post_title; }
function get_post_meta( $id, $k, $u = false ) { return $GLOBALS['metas'][ $id ][ $k ][0] ?? ''; }
function add_post_meta( $id, $k, $v ) { $GLOBALS['metas'][ $id ][ $k ][] = $v; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['metas'][ $id ][ $k ] = array( $v ); }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['metas'][ $id ][ $k ] ); }
function get_posts( $a ) {
	$r = array();
	foreach ( $GLOBALS['posts'] as $p ) {
		if ( $p->post_type !== $a['post_type'] || ! in_array( $p->post_status, (array) $a['post_status'], true )
			|| ( isset( $a['title'] ) && $a['title'] !== $p->post_title )
			|| ( isset( $a['post_parent'] ) && $a['post_parent'] !== $p->post_parent )
			|| ( isset( $a['meta_key'] ) && ! in_array( $a['meta_value'], $GLOBALS['metas'][ $p->ID ][ $a['meta_key'] ] ?? array(), false ) )
			|| ( isset( $a['date_query'] ) && $p->criado < time() - 600 ) ) {
			continue;
		}
		$r[] = 'ids' === ( $a['fields'] ?? '' ) ? $p->ID : $p;
	}
	return $r;
}

foreach ( array( 'dados', 'configuracoes', 'formulario', 'emails', 'pagina' ) as $parte ) {
	require dirname( __DIR__, 2 ) . '/chamados/includes/' . $parte . '.php';
}
update_option( 'chamados_form_id', 4321 );
update_option( 'chamados_campos', array( 'pedido' => 'text-1', 'nome' => 'name-1', 'email' => 'email-1', 'motivo' => 'select-1', 'devolucao' => 'text-2', 'texto' => 'textarea-1', 'fotos' => 'upload-1' ) );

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

/* Prazo. */
$em    = static function ( $data ) { return ( new DateTimeImmutable( $data, wp_timezone() ) )->getTimestamp(); };
$prazo = static function ( $data, $dias ) use ( $em ) { return wp_date( 'Y-m-d H:i', chamados_prazo( $em( $data ), $dias ) ); };
$igual( '2026-12-18 23:59', $prazo( '2026-12-16 10:00', 2 ), 'quarta + 2 dias úteis = sexta' );
$igual( '2026-12-22 23:59', $prazo( '2026-12-18 22:00', 2 ), 'sexta + 2 dias úteis pula o fim de semana' );
$igual( '2026-12-23 23:59', $prazo( '2026-12-18 10:00', 5 ), '5 dias úteis param no teto de 5 dias corridos' );

/* Envio do formulário. */
$resposta = static function ( $texto, $email = 'marina@exemplo.com' ) {
	return array(
		'text-1'     => array( 'value' => '15234' ),
		'name-1'     => array( 'value' => 'Marina' ),
		'email-1'    => array( 'value' => $email ),
		'select-1'   => array( 'value' => 'Devolução' ),
		'text-2'     => array( 'value' => 'Arrependimento' ),
		'textarea-1' => array( 'value' => $texto ),
	);
};
$enviar = static function ( $id, $situacao = 'active', $form = 4321 ) {
	chamados_envio_atual( array( 'entry_id' => 0, 'chamado' => null ) );
	chamados_anotar_envio( (object) array( 'entry_id' => $id, 'status' => $situacao ), $form );
	$html = @chamados_mensagem_de_sucesso( 'Solicitação recebida', (object) array( 'id' => $form ) );
	chamados_chamado_atual(); // forminator_after_handle_form.
	return $html;
};
$chamados = static function () { return count( get_posts( array( 'post_type' => CHAMADOS_TIPO, 'post_status' => array_keys( chamados_situacoes() ) ) ) ); };

$GLOBALS['envios'][10] = $resposta( 'A base &amp; a tampa vieram &quot;trincadas&quot;.' );
chamados_anotar_envio( (object) array( 'entry_id' => 10, 'status' => 'active' ), 4321 );
$igual( 0, $chamados(), 'antes de gravar as respostas, nada é criado' );
$html = $enviar( 10 );
$id   = chamados_por_envio( 10 );
$igual( 1, $chamados(), 'um envio cria um atendimento' );
$igual( 1, preg_match( '/^AT-\d{6}-[2-9A-HJKMNP-Z]{4}$/', get_the_title( $id ) ), 'formato do protocolo' );
$igual( true, false !== strpos( $html, get_the_title( $id ) ), 'a mensagem de sucesso mostra o protocolo' );
$igual( array( 'recebido', 'equipe' ), array_column( $GLOBALS['fila'], 0 ), 'e-mails do cliente e da equipe entram na fila' );
$igual( "Motivo da devolução: Arrependimento\n\nA base & a tampa vieram \"trincadas\".", chamados_texto( chamados_mensagens( $id )[0] ), 'a conversa começa com o texto do cliente' );

$GLOBALS['envios'][11] = $GLOBALS['envios'][10];
$html = $enviar( 11 );
$igual( 1, $chamados(), 'reenvio igual em 10 minutos não cria outro' );
$igual( $id, chamados_por_envio( 11 ), 'o reenvio fica ligado ao mesmo atendimento' );
$igual( true, false !== strpos( $html, get_the_title( $id ) ), 'o reenvio devolve o mesmo protocolo' );
$igual( false, strpos( $html, 'Acompanhar atendimento' ), 'o reenvio não dá acesso direto' );

$GLOBALS['envios'][12] = $resposta( 'Compre barato' );
$igual( 'Solicitação recebida', $enviar( 12, 'spam' ), 'spam não mostra protocolo' );
$enviar( 12, 'active', 999 );
$igual( 1, $chamados(), 'spam e outro formulário não criam atendimento' );

update_option( 'chamados_prefixo', 'xyz' );
$igual( 'XYZ-', substr( chamados_sortear_protocolo(), 0, 4 ), 'o início do protocolo vem das configurações' );
$igual( $id, chamados_por_protocolo( strtolower( get_the_title( $id ) ) ), 'trocar o início não perde os protocolos antigos' );
update_option( 'chamados_prefixo', "A'1" );
$igual( 'AT', chamados_prefixo(), 'início inválido volta ao padrão' );

/* Falha nunca derruba o envio. */
$GLOBALS['envios'][13]     = $resposta( 'Outro problema' );
$GLOBALS['quebrar_insert'] = true;
$igual( 'Solicitação recebida', $enviar( 13 ), 'erro ao criar mantém a mensagem do Forminator, sem prometer protocolo' );
$enviar( 13 );
$igual( 1, $GLOBALS['avisos'], 'a equipe é avisada uma vez por envio' );
$igual( true, get_option( 'chamados_falhas' ) !== array(), 'a falha fica registrada para o painel' );
$GLOBALS['quebrar_insert'] = false;
$igual( true, chamados_do_envio( 13 )['novo'], 'a rotina cria o atendimento depois' );
$GLOBALS['envios'][14] = $resposta( 'Sem e-mail', '' );
$igual( 0, chamados_do_envio( 14 )['id'], 'envio sem e-mail não vira atendimento' );

/* Acesso. */
$outro = chamados_por_envio( 13 );
$igual( $id, chamados_por_chave( get_the_title( $id ), chamados_chave( $id ) ), 'a chave certa abre' );
$igual( 0, chamados_por_chave( get_the_title( $id ), chamados_chave( $outro ) ), 'a chave de outro atendimento não abre' );
$igual( 0, chamados_por_chave( get_the_title( $id ), '' ), 'sem chave não abre' );
chamados_mudar( $id, 'chamado-resolvido' );
$igual( $id, chamados_por_chave( get_the_title( $id ), chamados_chave( $id ) ), 'encerrado hoje ainda abre' );
update_post_meta( $id, '_resolvido_em', time() - 91 * DAY_IN_SECONDS );
$igual( 0, chamados_por_chave( get_the_title( $id ), chamados_chave( $id ) ), '91 dias depois de encerrar não abre' );
update_post_meta( $id, '_resolvido_em', time() );
chamados_anonimizar( 'marina@exemplo.com' );
$igual( '', get_post_meta( $id, '_email', true ), 'a exclusão de dados limpa o encerrado' );
$igual( 'marina@exemplo.com', get_post_meta( $outro, '_email', true ), 'e mantém o que está em aberto' );
$igual( 0, chamados_por_chave( get_the_title( $id ), chamados_calcular_chave( get_the_title( $id ), '' ) ), 'anonimizado não abre com chave de e-mail vazio' );

/* Conteúdo repetido e limite por destinatário. */
$dados = array( 'pedido' => '', 'nome' => 'Rui', 'email' => 'rui@exemplo.com', 'motivo' => '', 'texto' => 'Sem as fotos', 'fotos' => array() );
$sem   = chamados_criar( $dados + array( 'entry_id' => 50 ) );
$com   = chamados_criar( array( 'fotos' => array( __FILE__ ) ) + $dados + array( 'entry_id' => 51 ) );
$igual( array( true, true ), array( $sem['novo'], $com['novo'] ), 'reenvio com foto nova não é clique repetido' );

/* Foto do formulário: sem cópia, nome sorteado, privada na biblioteca. */
$GLOBALS['uploads'] = wp_normalize_path( sys_get_temp_dir() ) . '/chamados-teste-' . getmypid();
$pasta              = forminator_get_upload_path( 4321, 'uploads' );
mkdir( $pasta, 0777, true );
$sorteado = chamados_sortear_nome( 'foto.png', '.png', $pasta );
$igual( 1, preg_match( '/^foto-[0-9a-f]{32}\.png$/', $sorteado ), 'nome sorteado na pasta do formulário' );
$igual( $sorteado, chamados_sortear_nome( $sorteado, '.png', $pasta ), 'não sorteia duas vezes' );
$igual( 'foto.png', chamados_sortear_nome( 'foto.png', '.png', $GLOBALS['uploads'] . '/2026/12' ), 'os outros envios do site não mudam' );
$igual( 'foto.png', chamados_sortear_nome( 'foto.png', '.png', forminator_upload_root_temp() ), 'nem os temporários de outro formulário' );
$_POST['form_id'] = '4321';
$igual( 1, preg_match( '/^foto-[0-9a-f]{32}\.png$/', chamados_sortear_nome( 'foto.png', '.png', forminator_upload_root_temp() ) ), 'o temporário do nosso formulário também é sorteado' );
unset( $_POST['form_id'] );
file_put_contents( $pasta . '/' . $sorteado, 'x' );
file_put_contents( $GLOBALS['uploads'] . '-fora.png', 'x' );
$igual( array( 'arquivo' => 'forminator/4321_x/uploads/' . $sorteado, 'nome' => 'foto.png', 'mime' => 'image/png', 'anexo' => 7 ), chamados_apontar_foto( $pasta . '/' . $sorteado, 7 ), 'aponta para o arquivo do Forminator' );
$igual( array(), chamados_apontar_foto( $GLOBALS['uploads'] . '/../' . basename( $GLOBALS['uploads'] ) . '-fora.png', 0 ), 'arquivo fora de uploads é recusado' );
$igual( 'private', chamados_anexo_privado( array( 'post_status' => 'inherit', 'guid' => forminator_get_upload_url( 4321, 'uploads' ) . '/a.png' ) )['post_status'], 'foto do formulário entra privada' );
$igual( 'inherit', chamados_anexo_privado( array( 'post_status' => 'inherit', 'guid' => 'https://site.test/uploads/2026/12/a.png' ) )['post_status'], 'o resto da biblioteca não muda' );

$GLOBALS['fila'] = array();
for ( $i = 60; $i < 67; $i++ ) {
	$GLOBALS['envios'][ $i ] = $resposta( 'Mensagem ' . $i, 'vitima@exemplo.com' );
	chamados_do_envio( $i );
}
$igual( array( 'equipe' => 7, 'recebido' => 5 ), ( static function ( $t ) { ksort( $t ); return $t; } )( array_count_values( array_column( $GLOBALS['fila'], 0 ) ) ), 'no máximo 5 cópias por hora ao mesmo e-mail; a equipe recebe todas' );

$GLOBALS['fila'] = array();
for ( $i = 100; $i < 125; $i++ ) {
	$GLOBALS['envios'][ $i ] = $resposta( 'Mensagem ' . $i, 'pessoa' . $i . '@exemplo.com' );
	chamados_do_envio( $i );
}
$igual( 13, array_count_values( array_column( $GLOBALS['fila'], 0 ) )['recebido'], 'no máximo 20 cópias por hora do mesmo IP (7 já usadas acima)' );
$igual( array( true, true, true, false, false ), array_map( 'chamados_tem_link', array( 'veja https://x.test', 'ganhe em promo.com', "ruim\xff", 'Custou R$ 1.500,00. Não ligou.', 'Pedido 1234' ) ), 'reconhece texto com link' );
$igual( 0, $GLOBALS['travas'], 'toda trava é solta' );

/* Limite de tentativas. */
$limites = array();
for ( $i = 0; $i < 4; $i++ ) {
	$limites[] = chamados_limite_excedido( 'teste', 3, 900 );
}
$igual( array( false, false, false, true ), $limites, 'a quarta tentativa passa do limite de 3' );

echo "\n{$total} verificações, {$falhas} falha(s)\n";
exit( $falhas ? 1 : 0 );
