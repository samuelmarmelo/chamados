<?php
/**
 * E-mails do atendimento (HTML). Um modelo para todos os tipos.
 *
 * Para trocar no tema, copie para woocommerce/emails/chamados.php.
 *
 * @package Chamados
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email );

foreach ( $conteudo['frases'] as $frase ) {
	echo '<p>' . esc_html( $frase ) . '</p>';
}
if ( $conteudo['dados'] ) {
	echo '<table cellspacing="0" cellpadding="0" border="0" style="margin:0 0 16px;">';
	foreach ( $conteudo['dados'] as $rotulo => $valor ) {
		echo '<tr><th scope="row" style="text-align:left;vertical-align:top;padding:4px 16px 4px 0;font-weight:normal;">' . esc_html( $rotulo ) . '</th><td style="padding:4px 0;"><strong>' . esc_html( $valor ) . '</strong></td></tr>';
	}
	echo '</table>';
}
if ( '' !== $conteudo['citacao'] ) {
	echo '<div style="margin:0 0 20px;padding:12px 16px;background:#f7f7f7;color:#171717;">' . nl2br( esc_html( $conteudo['citacao'] ) ) . '</div>';
}
if ( $conteudo['url'] ) {
	echo '<p style="margin:0 0 20px;"><a href="' . esc_url( $conteudo['url'] ) . '" style="display:inline-block;padding:12px 24px;background:' . esc_attr( chamados_cor() ) . ';color:' . esc_attr( chamados_cor_do_texto( chamados_cor() ) ) . ';font-weight:bold;text-decoration:none;border-radius:999px;">' . esc_html( $conteudo['botao'] ) . '</a></p>';
}
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email );
