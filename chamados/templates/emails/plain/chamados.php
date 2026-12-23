<?php
/**
 * E-mails do atendimento (texto puro). Um modelo para todos os tipos.
 *
 * Para trocar no tema, copie para woocommerce/emails/plain/chamados.php.
 *
 * @package Chamados
 */

defined( 'ABSPATH' ) || exit;

echo '= ' . wp_strip_all_tags( $email_heading ) . " =\n\n";

foreach ( $conteudo['frases'] as $frase ) {
	echo wp_strip_all_tags( $frase ) . "\n\n";
}
foreach ( $conteudo['dados'] as $rotulo => $valor ) {
	echo wp_strip_all_tags( $rotulo . ': ' . $valor ) . "\n";
}
if ( '' !== $conteudo['citacao'] ) {
	// O WooCommerce tira as tags depois e devolve o "<" no fim: sem isto, "< 10 mm" cortaria a mensagem.
	echo "\n" . str_replace( '<', '&lt;', $conteudo['citacao'] ) . "\n";
}
if ( $conteudo['url'] ) {
	echo "\n" . wp_strip_all_tags( $conteudo['botao'] ) . ': ' . esc_url_raw( $conteudo['url'] ) . "\n";
}
if ( $additional_content ) {
	echo "\n" . wp_strip_all_tags( wptexturize( $additional_content ) ) . "\n";
}

echo "\n----------------------------------------\n\n";
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
