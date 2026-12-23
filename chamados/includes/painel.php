<?php
/**
 * Suporte: painel interno da equipe, com item próprio no menu do wp-admin.
 *
 * Fila do que espera resposta (o prazo mais antigo primeiro), conversa, fotos,
 * pedido do cliente, notas internas e mudança de situação.
 *
 * @package Chamados
 */

defined( 'ABSPATH' ) || exit;

/**
 * Filas do painel.
 *
 * @return array<string,array{0:string,1:string[]}> fila => rótulo e situações.
 */
function chamados_filas() {
	return array(
		'responder' => array( __( 'Precisa de resposta', 'chamados' ), array( 'chamado-recebido', 'chamado-andamento' ) ),
		'andamento' => array( __( 'Em atendimento', 'chamados' ), array( 'chamado-andamento' ) ),
		'cliente'   => array( __( 'Aguardando cliente', 'chamados' ), array( 'chamado-cliente' ) ),
		'resolvido' => array( __( 'Resolvidos', 'chamados' ), array( 'chamado-resolvido' ) ),
		'todos'     => array( __( 'Todos', 'chamados' ), array_keys( chamados_situacoes() ) ),
	);
}

/**
 * Consulta de uma fila.
 *
 * @param string $fila   Fila.
 * @param string $busca  Protocolo, e-mail, nome ou pedido.
 * @param int    $pagina Página.
 * @return WP_Query
 */
function chamados_consulta( $fila, $busca = '', $pagina = 1 ) {
	$filas = chamados_filas();
	$args  = array(
		'post_type'      => CHAMADOS_TIPO,
		'post_status'    => $filas[ $fila ][1],
		'posts_per_page' => 30,
		'paged'          => max( 1, (int) $pagina ),
		'orderby'        => 'modified',
		'order'          => 'DESC',
	);

	// phpcs:disable WordPress.DB.SlowDBQuery -- tela da equipe, poucas linhas.
	if ( '' !== $busca ) {
		$protocolo = chamados_por_protocolo( $busca );
		if ( $protocolo ) {
			$args['post__in'] = array( $protocolo );
		} else {
			$args['meta_query'] = array( 'relation' => 'OR' );
			foreach ( array( '_email', '_nome', '_pedido' ) as $meta ) {
				$args['meta_query'][] = array( 'key' => $meta, 'value' => $busca, 'compare' => 'LIKE' );
			}
		}
	} elseif ( 'responder' === $fila ) {
		$args['meta_key'] = '_prazo';
		$args['orderby']  = 'meta_value_num';
		$args['order']    = 'ASC';
	} elseif ( 'andamento' === $fila ) {
		// Já respondidos: a equipe ficou de agir. Os que esperam resposta estão na primeira fila.
		$args['meta_query'] = array( array( 'key' => '_prazo', 'compare' => 'NOT EXISTS' ) );
	}
	// phpcs:enable

	return new WP_Query( $args );
}

/**
 * Quantos esperam resposta e quantos venceram (uma consulta por requisição).
 *
 * @return array{responder:int,vencidos:int}
 */
function chamados_contagem() {
	static $contagem = null;
	if ( null === $contagem ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$linha    = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS responder, COALESCE( SUM( CAST( m.meta_value AS UNSIGNED ) < %d ), 0 ) AS vencidos FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_prazo' WHERE p.post_type = %s AND p.post_status IN ( 'chamado-recebido', 'chamado-andamento' )", time(), CHAMADOS_TIPO ) );
		$contagem = array( 'responder' => $linha ? (int) $linha->responder : 0, 'vencidos' => $linha ? (int) $linha->vencidos : 0 );
	}

	return $contagem;
}

/**
 * Endereço do painel.
 *
 * @param array $args Parâmetros.
 * @return string
 */
function chamados_painel_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'chamados' ), $args ), admin_url( 'admin.php' ) );
}

/**
 * Item Suporte no menu principal, com o número dos que esperam resposta.
 */
function chamados_menu() {
	$esperam = current_user_can( chamados_capacidade() ) ? chamados_contagem()['responder'] : 0;
	$gancho  = add_menu_page(
		__( 'Suporte', 'chamados' ),
		esc_html__( 'Suporte', 'chamados' ) . ( $esperam ? ' <span class="awaiting-mod">' . esc_html( number_format_i18n( $esperam ) ) . '</span>' : '' ),
		chamados_capacidade(),
		'chamados',
		'chamados_painel',
		'dashicons-format-chat',
		58.3
	);
	if ( $gancho ) {
		add_action(
			'admin_print_styles-' . $gancho,
			static function () {
				wp_enqueue_style( 'chamados', CHAMADOS_URL . 'assets/painel.css', array(), CHAMADOS_VERSAO );
			}
		);
	}
}
add_action( 'admin_menu', 'chamados_menu' );

/* Telas ---------------------------------------------------------------------- */

/** Decide entre a fila e um chamado. */
function chamados_painel() {
	if ( ! current_user_can( chamados_capacidade() ) ) {
		wp_die( esc_html__( 'Acesso negado.', 'chamados' ), '', array( 'response' => 403 ) );
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- só leitura.
	$id    = isset( $_GET['chamado'] ) && is_scalar( $_GET['chamado'] ) ? absint( $_GET['chamado'] ) : 0;
	$aviso = isset( $_GET['aviso'] ) && is_string( $_GET['aviso'] ) ? sanitize_key( $_GET['aviso'] ) : '';
	// phpcs:enable
	$avisos = array(
		'respondido' => array( 'success', __( 'Resposta gravada. O cliente recebe um e-mail em instantes.', 'chamados' ) ),
		'resolvido'  => array( 'success', __( 'Atendimento encerrado. O cliente recebe um e-mail em instantes.', 'chamados' ) ),
		'nota'       => array( 'success', __( 'Nota interna gravada. O cliente não vê.', 'chamados' ) ),
		'situacao'   => array( 'success', __( 'Situação alterada. Nenhum e-mail foi enviado.', 'chamados' ) ),
		'link'       => array( 'success', __( 'O link de acompanhamento foi para a fila de e-mail.', 'chamados' ) ),
		'nova'       => array( 'warning', __( 'O cliente escreveu enquanto você atendia. Leia a mensagem nova: o atendimento continua na fila, com o prazo.', 'chamados' ) ),
		'falhas'     => array( 'success', __( 'Lista de falhas limpa.', 'chamados' ) ),
		'vazio'      => array( 'error', __( 'Escreva a mensagem. Nada foi gravado.', 'chamados' ) ),
		'foto'       => array( 'error', __( 'A mensagem foi gravada, mas alguma foto foi recusada. Use JPG, PNG, WebP ou HEIC de até 10 MB.', 'chamados' ) ),
		'erro'       => array( 'error', __( 'Não foi possível gravar. Tente de novo.', 'chamados' ) ),
	);

	echo '<div class="wrap chamados">';
	$chamado = chamados_obter( $id );
	if ( isset( $avisos[ $aviso ] ) ) {
		echo '<div class="notice notice-' . esc_attr( $avisos[ $aviso ][0] ) . '"><p>' . esc_html( $avisos[ $aviso ][1] ) . '</p></div>';
	}
	if ( $chamado ) {
		chamados_painel_chamado( $chamado );
	} else {
		chamados_painel_fila();
	}
	echo '</div>';
}

/**
 * Texto do prazo.
 *
 * @param int $id ID do chamado.
 * @return string HTML escapado.
 */
function chamados_prazo_html( $id ) {
	$prazo = (int) get_post_meta( $id, '_prazo', true );
	if ( ! $prazo ) {
		return '<span aria-hidden="true">-</span><span class="screen-reader-text">' . esc_html__( 'Sem prazo', 'chamados' ) . '</span>';
	}
	$data = wp_date( 'd/m/Y', $prazo );
	if ( $prazo < time() ) {
		return '<strong class="chamados__vencido">' . esc_html( sprintf( /* translators: %s: data. */ __( 'Venceu em %s', 'chamados' ), $data ) ) . '</strong>';
	}

	return esc_html( wp_date( 'd/m/Y' ) === $data ? __( 'Vence hoje', 'chamados' ) : $data );
}

/** Fila de atendimentos. */
function chamados_painel_fila() {
	$filas = chamados_filas();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- só leitura.
	$busca  = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
	$fila   = isset( $_GET['fila'] ) && is_string( $_GET['fila'] ) && isset( $filas[ $_GET['fila'] ] ) ? sanitize_key( $_GET['fila'] ) : ( '' !== $busca ? 'todos' : 'responder' );
	$pagina = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
	// phpcs:enable
	$consulta = chamados_consulta( $fila, $busca, $pagina );
	$nomes    = chamados_situacoes();
	$falhas   = array_filter( (array) get_option( 'chamados_falhas', array() ), 'is_array' );

	echo '<h1 class="wp-heading-inline">' . esc_html__( 'Suporte', 'chamados' ) . '</h1> ';
	echo '<a class="page-title-action" href="' . esc_url( chamados_config_url() ) . '">' . esc_html__( 'Configurações', 'chamados' ) . '</a><hr class="wp-header-end">';

	if ( ! chamados_form_id() ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Nenhum formulário ligado ao suporte. Escolha um nas configurações.', 'chamados' ) . '</p></div>';
	}
	if ( $falhas ) {
		echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'Falhas para conferir', 'chamados' ) . '</strong></p><ul class="ul-disc">';
		foreach ( array_reverse( $falhas ) as $falha ) {
			echo '<li>' . esc_html( wp_date( 'd/m/Y H:i', (int) $falha['em'] ) . ': ' . $falha['texto'] ) . '</li>';
		}
		echo '</ul><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="chamados_falhas">';
		wp_nonce_field( 'chamados_falhas' );
		submit_button( __( 'Já conferi', 'chamados' ), 'secondary', 'submit', false );
		echo '</form><br></div>';
	}

	echo '<ul class="subsubsub">';
	$itens = array();
	foreach ( $filas as $chave => $dados ) {
		$total   = chamados_consulta( $chave )->found_posts;
		$itens[] = '<li><a href="' . esc_url( chamados_painel_url( array( 'fila' => $chave ) ) ) . '"' . ( $chave === $fila && '' === $busca ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $dados[0] ) . ' <span class="count">(' . esc_html( number_format_i18n( $total ) ) . ')</span></a>';
	}
	echo implode( ' |</li>', $itens ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado acima.
	?>
	<form method="get">
		<input type="hidden" name="page" value="chamados">
		<p class="search-box">
			<label class="screen-reader-text" for="chamados-busca"><?php esc_html_e( 'Buscar atendimento', 'chamados' ); ?></label>
			<input type="search" id="chamados-busca" name="s" value="<?php echo esc_attr( $busca ); ?>" placeholder="<?php esc_attr_e( 'Protocolo, e-mail, nome ou pedido', 'chamados' ); ?>">
			<?php submit_button( __( 'Buscar', 'chamados' ), '', '', false ); ?>
		</p>
	</form>
	<table class="wp-list-table widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Protocolo', 'chamados' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Cliente', 'chamados' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Motivo', 'chamados' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Pedido', 'chamados' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Situação', 'chamados' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Responder até', 'chamados' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Última atividade', 'chamados' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( ! $consulta->posts ) : ?>
				<tr><td colspan="7"><?php echo esc_html( '' !== $busca ? __( 'Nada encontrado para esta busca.', 'chamados' ) : ( 'responder' === $fila ? __( 'Ninguém espera resposta agora.', 'chamados' ) : __( 'Nenhum atendimento aqui.', 'chamados' ) ) ); ?></td></tr>
			<?php endif; ?>
			<?php foreach ( $consulta->posts as $post ) : ?>
				<tr>
					<th scope="row" data-rotulo="<?php esc_attr_e( 'Protocolo', 'chamados' ); ?>"><a class="row-title" href="<?php echo esc_url( chamados_painel_url( array( 'chamado' => $post->ID ) ) ); ?>"><?php echo esc_html( $post->post_title ); ?></a></th>
					<td data-rotulo="<?php esc_attr_e( 'Cliente', 'chamados' ); ?>"><?php echo esc_html( get_post_meta( $post->ID, '_nome', true ) ); ?><br><?php echo esc_html( get_post_meta( $post->ID, '_email', true ) ); ?></td>
					<td data-rotulo="<?php esc_attr_e( 'Motivo', 'chamados' ); ?>"><?php echo esc_html( get_post_meta( $post->ID, '_motivo', true ) ); ?></td>
					<td data-rotulo="<?php esc_attr_e( 'Pedido', 'chamados' ); ?>"><?php echo esc_html( get_post_meta( $post->ID, '_pedido', true ) ); ?></td>
					<td data-rotulo="<?php esc_attr_e( 'Situação', 'chamados' ); ?>"><?php echo esc_html( isset( $nomes[ $post->post_status ] ) ? $nomes[ $post->post_status ] : '' ); ?></td>
					<td data-rotulo="<?php esc_attr_e( 'Responder até', 'chamados' ); ?>"><?php echo chamados_prazo_html( $post->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na função. ?></td>
					<td data-rotulo="<?php esc_attr_e( 'Última atividade', 'chamados' ); ?>"><?php echo esc_html( get_the_modified_date( 'd/m/Y', $post ) . ' ' . get_the_modified_time( 'H:i', $post ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	$paginas = paginate_links(
		array(
			'base'    => chamados_painel_url( array_filter( array( 'fila' => $fila, 's' => rawurlencode( $busca ) ) ) ) . '&paged=%#%',
			'format'  => '',
			'current' => $pagina,
			'total'   => max( 1, $consulta->max_num_pages ),
		)
	);
	if ( $paginas ) {
		echo '<div class="tablenav bottom"><div class="tablenav-pages">' . $paginas . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- HTML do WordPress.
	}
}

/**
 * Um chamado: conversa, resposta, dados e pedido.
 *
 * @param WP_Post $chamado Chamado.
 */
function chamados_painel_chamado( $chamado ) {
	$id     = $chamado->ID;
	$nomes  = chamados_situacoes();
	$email  = (string) get_post_meta( $id, '_email', true );
	$numero = (string) get_post_meta( $id, '_pedido', true );
	$pedido = chamados_pedido( $id );
	$falhou = (int) get_post_meta( $id, '_email_falhou', true );
	$ultima = chamados_ultima_do_cliente( $id );
	$fotos  = add_query_arg( array( 'action' => 'chamados_foto', 'chamado' => $id, '_wpnonce' => wp_create_nonce( 'chamados_foto_' . $id ) ), admin_url( 'admin-post.php' ) );
	?>
	<p><a href="<?php echo esc_url( chamados_painel_url() ); ?>">&larr; <?php esc_html_e( 'Voltar à fila', 'chamados' ); ?></a></p>
	<h1><?php echo esc_html( $chamado->post_title ); ?></h1>
	<hr class="wp-header-end">
	<?php if ( $falhou ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( sprintf( /* translators: %s: data e hora. */ __( 'Um e-mail deste atendimento não saiu em %s. Fale com o cliente por outro meio.', 'chamados' ), wp_date( 'd/m/Y H:i', $falhou ) ) ); ?></p></div>
	<?php endif; ?>
	<div class="chamados__colunas">
		<div>
			<h2><?php esc_html_e( 'Conversa', 'chamados' ); ?></h2>
			<ol class="chamados__conversa">
				<?php foreach ( chamados_mensagens( $id, true ) as $mensagem ) : ?>
					<?php
					$interna = (bool) get_post_meta( $mensagem->ID, '_interna', true );
					$equipe  = 'equipe' === get_post_meta( $mensagem->ID, '_autor', true );
					$pessoa  = $equipe ? get_the_author_meta( 'display_name', $mensagem->post_author ) : __( 'Cliente', 'chamados' );
					?>
					<li class="<?php echo esc_attr( $interna ? 'e-nota' : ( $equipe ? 'e-equipe' : 'e-cliente' ) ); ?>">
						<p class="chamados__autor"><strong><?php echo esc_html( $pessoa . ( $interna ? ' (' . __( 'nota interna', 'chamados' ) . ')' : '' ) ); ?></strong> <?php echo esc_html( get_the_date( 'd/m/Y', $mensagem ) . ' ' . get_the_time( 'H:i', $mensagem ) ); ?></p>
						<p><?php echo nl2br( esc_html( chamados_texto( $mensagem ) ) ); ?></p>
						<?php echo chamados_fotos_html( $mensagem->ID, $fotos ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na função. ?>
					</li>
				<?php endforeach; ?>
			</ol>

			<?php if ( $email ) : ?>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="chamados__resposta">
					<input type="hidden" name="action" value="chamados_responder">
					<input type="hidden" name="chamado" value="<?php echo esc_attr( $id ); ?>">
					<input type="hidden" name="ultima" value="<?php echo esc_attr( $ultima ); ?>">
					<?php wp_nonce_field( 'chamados_' . $id ); ?>
					<h2><label for="chamados-texto"><?php esc_html_e( 'Responder', 'chamados' ); ?></label></h2>
					<textarea id="chamados-texto" name="texto" rows="7" class="large-text"></textarea>
					<p><label for="chamados-fotos"><?php esc_html_e( 'Fotos (opcional, até 5)', 'chamados' ); ?></label><br><input type="file" id="chamados-fotos" name="fotos[]" multiple accept=".jpg,.jpeg,.png,.webp,.heic,.heif"></p>
					<fieldset>
						<legend><?php esc_html_e( 'Depois de enviar, o atendimento fica', 'chamados' ); ?></legend>
						<label><input type="radio" name="situacao" value="chamado-cliente" checked> <?php esc_html_e( 'Aguardando cliente: precisamos de uma resposta', 'chamados' ); ?></label><br>
						<label><input type="radio" name="situacao" value="chamado-andamento"> <?php esc_html_e( 'Em atendimento: a equipe ainda vai agir', 'chamados' ); ?></label><br>
						<label><input type="radio" name="situacao" value="chamado-resolvido"> <?php esc_html_e( 'Resolvido', 'chamados' ); ?></label>
					</fieldset>
					<p>
						<button type="submit" name="tipo" value="resposta" class="button button-primary"><?php esc_html_e( 'Enviar ao cliente', 'chamados' ); ?></button>
						<button type="submit" name="tipo" value="nota" class="button"><?php esc_html_e( 'Guardar como nota interna', 'chamados' ); ?></button>
						<button type="submit" name="tipo" value="situacao" class="button"><?php esc_html_e( 'Só mudar a situação', 'chamados' ); ?></button>
					</p>
					<p class="description"><?php esc_html_e( 'O cliente recebe um e-mail a cada resposta e quando o atendimento é resolvido. Nota interna nunca aparece para o cliente.', 'chamados' ); ?></p>
				</form>
				<?php chamados_script_fotos( 'chamados-fotos' ); ?>
			<?php else : ?>
				<p><?php esc_html_e( 'Os dados do cliente foram removidos a pedido dele. Não é possível responder.', 'chamados' ); ?></p>
			<?php endif; ?>
		</div>
		<div>
			<h2><?php esc_html_e( 'Dados', 'chamados' ); ?></h2>
			<table class="widefat">
				<tbody>
					<tr><th scope="row"><?php esc_html_e( 'Situação', 'chamados' ); ?></th><td><?php echo esc_html( isset( $nomes[ $chamado->post_status ] ) ? $nomes[ $chamado->post_status ] : '' ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Responder até', 'chamados' ); ?></th><td><?php echo chamados_prazo_html( $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escapado na função. ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Cliente', 'chamados' ); ?></th><td><?php echo esc_html( get_post_meta( $id, '_nome', true ) ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'E-mail', 'chamados' ); ?></th><td><?php echo esc_html( $email ); ?></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Motivo', 'chamados' ); ?></th><td><?php echo esc_html( get_post_meta( $id, '_motivo', true ) ); ?></td></tr>
					<?php if ( '' !== $numero ) : ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Pedido', 'chamados' ); ?></th>
						<td>
							<?php if ( $pedido ) : ?>
								<a href="<?php echo esc_url( $pedido->get_edit_order_url() ); ?>">#<?php echo esc_html( $pedido->get_order_number() ); ?></a><br>
								<?php echo esc_html( wc_get_order_status_name( $pedido->get_status() ) . ', ' . wc_format_datetime( $pedido->get_date_created(), 'd/m/Y' ) ); ?><br>
								<?php echo wp_kses_post( $pedido->get_formatted_order_total() ); ?>
							<?php else : ?>
								<?php echo esc_html( $numero ); ?>
								<?php if ( function_exists( 'wc_get_order' ) ) : ?>
									<br><em><?php esc_html_e( 'Não confirmado: não há pedido com este número e este e-mail.', 'chamados' ); ?></em>
								<?php endif; ?>
							<?php endif; ?>
						</td>
					</tr>
					<?php endif; ?>
				</tbody>
			</table>
			<?php if ( $email ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="chamados_responder">
					<input type="hidden" name="chamado" value="<?php echo esc_attr( $id ); ?>">
					<?php wp_nonce_field( 'chamados_' . $id, '_wpnonce', false ); ?>
					<p><button type="submit" name="tipo" value="link" class="button"><?php esc_html_e( 'Reenviar o link ao cliente', 'chamados' ); ?></button></p>
				</form>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/* Ações ---------------------------------------------------------------------- */

/** Resposta, nota, situação ou reenvio do link. */
function chamados_painel_responder() {
	$id = isset( $_POST['chamado'] ) && is_scalar( $_POST['chamado'] ) ? absint( $_POST['chamado'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- o nonce leva o ID, conferido abaixo.
	if ( ! current_user_can( chamados_capacidade() ) ) {
		wp_die( esc_html__( 'Acesso negado.', 'chamados' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'chamados_' . $id );
	if ( ! chamados_obter( $id ) || ! get_post_meta( $id, '_email', true ) ) {
		wp_die( esc_html__( 'Atendimento não encontrado.', 'chamados' ), '', array( 'response' => 404 ) );
	}

	$tipo     = isset( $_POST['tipo'] ) && is_string( $_POST['tipo'] ) ? sanitize_key( $_POST['tipo'] ) : '';
	$situacao = isset( $_POST['situacao'] ) && is_string( $_POST['situacao'] ) ? sanitize_key( $_POST['situacao'] ) : '';
	$situacao = in_array( $situacao, array( 'chamado-cliente', 'chamado-andamento', 'chamado-resolvido' ), true ) ? $situacao : 'chamado-andamento';
	$texto    = isset( $_POST['texto'] ) && is_string( $_POST['texto'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['texto'] ) ) ) : '';

	$ultima   = isset( $_POST['ultima'] ) && is_scalar( $_POST['ultima'] ) ? absint( $_POST['ultima'] ) : 0;
	$chegou   = chamados_ultima_do_cliente( $id ) > $ultima;

	$aviso = 'erro';
	try {
		if ( 'link' === $tipo ) {
			chamados_enfileirar( 'link', $id );
			$aviso = 'link';
		} elseif ( 'situacao' === $tipo ) {
			$aviso = $chegou ? 'nova' : chamados_painel_mudar_situacao( $id, $situacao );
		} elseif ( in_array( $tipo, array( 'nota', 'resposta' ), true ) ) {
			$aviso = chamados_painel_escrever( $id, $tipo, $situacao, $texto, $chegou );
		}
	} catch ( \Throwable $erro ) {
		chamados_falha( $erro->getMessage() );
	}

	wp_safe_redirect( chamados_painel_url( array( 'chamado' => $id, 'aviso' => $aviso ) ) );
	exit;
}
add_action( 'admin_post_chamados_responder', 'chamados_painel_responder' );

/**
 * Última mensagem do cliente, para saber se chegou outra com o painel aberto.
 *
 * @param int $id ID do chamado.
 * @return int ID da mensagem.
 */
function chamados_ultima_do_cliente( $id ) {
	$ultima = 0;
	foreach ( chamados_mensagens( $id ) as $mensagem ) {
		$ultima = 'cliente' === get_post_meta( $mensagem->ID, '_autor', true ) ? (int) $mensagem->ID : $ultima;
	}

	return $ultima;
}

/**
 * Muda só a situação. O cliente que espera resposta continua com o prazo.
 *
 * @param int    $id       ID do chamado.
 * @param string $situacao Situação nova.
 * @return string Código do aviso.
 */
function chamados_painel_mudar_situacao( $id, $situacao ) {
	if ( get_post_status( $id ) === $situacao ) {
		return 'situacao';
	}
	$prazo = (int) get_post_meta( $id, '_prazo', true );
	chamados_mudar( $id, $situacao );
	if ( 'chamado-resolvido' === $situacao ) {
		chamados_enfileirar( 'resolvido', $id );
		return 'resolvido';
	}
	if ( $prazo && 'chamado-andamento' === $situacao ) {
		update_post_meta( $id, '_prazo', $prazo );
	}

	return 'situacao';
}

/**
 * Grava nota interna ou resposta ao cliente.
 *
 * @param int    $id       ID do chamado.
 * @param string $tipo     nota ou resposta.
 * @param string $situacao Situação depois da resposta.
 * @param string $texto    Texto.
 * @param bool   $chegou   O cliente escreveu depois que a tela abriu? A resposta sai, mas o atendimento segue na fila.
 * @return string Código do aviso.
 */
function chamados_painel_escrever( $id, $tipo, $situacao, $texto, $chegou = false ) {
	if ( '' === $texto ) {
		return 'vazio';
	}
	$recebida = chamados_fotos_enviadas();
	$mensagem = chamados_mensagem( $id, 'equipe', $texto, $recebida['fotos'], 'nota' === $tipo );
	if ( 'nota' === $tipo ) {
		return $recebida['recusadas'] ? 'foto' : 'nota';
	}

	if ( $chegou ) {
		chamados_enfileirar( 'resposta', $id, $mensagem );
		return $recebida['recusadas'] ? 'foto' : 'nova';
	}

	chamados_mudar( $id, $situacao );
	chamados_enfileirar( 'chamado-resolvido' === $situacao ? 'resolvido' : 'resposta', $id, $mensagem );

	return $recebida['recusadas'] ? 'foto' : ( 'chamado-resolvido' === $situacao ? 'resolvido' : 'respondido' );
}

/** Entrega uma foto à equipe. */
function chamados_painel_foto() {
	$id = isset( $_GET['chamado'] ) && is_scalar( $_GET['chamado'] ) ? absint( $_GET['chamado'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- o nonce leva o ID, conferido abaixo.
	if ( ! current_user_can( chamados_capacidade() ) ) {
		wp_die( esc_html__( 'Acesso negado.', 'chamados' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'chamados_foto_' . $id );
	chamados_servir_foto( $id, isset( $_GET['foto'] ) && is_string( $_GET['foto'] ) ? sanitize_text_field( wp_unslash( $_GET['foto'] ) ) : '', true );
}
add_action( 'admin_post_chamados_foto', 'chamados_painel_foto' );

/** Limpa a lista de falhas já conferidas. */
function chamados_painel_falhas() {
	if ( ! current_user_can( chamados_capacidade() ) ) {
		wp_die( esc_html__( 'Acesso negado.', 'chamados' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'chamados_falhas' );
	delete_option( 'chamados_falhas' );
	wp_safe_redirect( chamados_painel_url( array( 'aviso' => 'falhas' ) ) );
	exit;
}
add_action( 'admin_post_chamados_falhas', 'chamados_painel_falhas' );
