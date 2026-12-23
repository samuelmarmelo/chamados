<?php
/**
 * Plugin Name:       Chamados
 * Plugin URI:        https://github.com/samuelmarmelo/chamados
 * Description:       Transforma cada envio de um formulário do Forminator em atendimento com protocolo, conversa, prazo, e-mails, página do cliente e painel da equipe. Funciona com ou sem WooCommerce.
 * Version:           1.1.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Samuel Neves
 * Author URI:        https://samuelneves.com.br/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       chamados
 * Update URI:        https://github.com/samuelmarmelo/chamados
 *
 * Contrato: docs/CONTRATO.md.
 *
 * @package Chamados
 */

defined( 'ABSPATH' ) || exit;

const CHAMADOS_VERSAO = '1.1.1';

define( 'CHAMADOS_ARQUIVO', __FILE__ );
define( 'CHAMADOS_DIR', plugin_dir_path( __FILE__ ) );
define( 'CHAMADOS_URL', plugin_dir_url( __FILE__ ) );

foreach ( array( 'dados', 'configuracoes', 'formulario', 'emails', 'pagina', 'painel' ) as $chamados_parte ) {
	require_once CHAMADOS_DIR . 'includes/' . $chamados_parte . '.php';
}
unset( $chamados_parte );
require_once CHAMADOS_DIR . 'atualizacao/chaves.php';
require_once CHAMADOS_DIR . 'atualizacao/atualizador.php';

// Desativar só para a rotina. Atendimentos, fotos e configurações ficam.
register_deactivation_hook(
	__FILE__,
	static function () {
		wp_clear_scheduled_hook( 'chamados_rotina' );
	}
);
