<?php
/**
 * Classes dos e-mails do atendimento. Uma base e um nome por tipo, porque o
 * WooCommerce identifica cada e-mail pela classe.
 *
 * @package Chamados
 */

defined( 'ABSPATH' ) || exit;

/** Base dos e-mails do atendimento. */
abstract class Chamados_Email extends WC_Email {

	/** Tipo em chamados_email_tipos(). */
	const TIPO = '';

	/**
	 * Chamado e mensagem do envio atual.
	 *
	 * @var int[]
	 */
	private $alvo = array( 0, 0 );

	/** Configura o e-mail. */
	public function __construct() {
		$tipo                 = chamados_email_tipos()[ static::TIPO ];
		$this->id             = 'chamados_' . static::TIPO;
		$this->customer_email = ! $tipo['equipe'];
		$this->title          = $tipo['titulo'];
		$this->description    = $tipo['descricao'];
		$this->template_html  = 'emails/chamados.php';
		$this->template_plain = 'emails/plain/chamados.php';
		$this->template_base  = CHAMADOS_DIR . 'templates/';
		$this->placeholders   = array( '{protocolo}' => '' );

		parent::__construct();

		if ( $tipo['equipe'] ) {
			$this->recipient = chamados_equipe_email();
		}
	}

	/**
	 * Envia.
	 *
	 * @param int $chamado  ID do chamado.
	 * @param int $mensagem ID da mensagem citada.
	 * @return bool false quando vale tentar de novo.
	 */
	public function trigger( $chamado, $mensagem = 0 ) {
		// Desligado no WooCommerce é escolha do site, não falha.
		if ( ! $this->is_enabled() ) {
			return true;
		}
		$this->alvo = array( (int) $chamado, (int) $mensagem );
		if ( $chamado ) {
			$this->placeholders['{protocolo}'] = get_the_title( $chamado );
		}
		if ( $this->customer_email ) {
			$this->recipient = (string) get_post_meta( $chamado, '_email', true );
			if ( ! $this->recipient ) {
				return true; // Anonimizado a pedido do titular.
			}
		}

		$this->setup_locale();
		$enviado = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$this->restore_locale();

		return (bool) $enviado;
	}

	/** @return string Assunto padrão. */
	public function get_default_subject() {
		return chamados_email_tipos()[ static::TIPO ]['assunto'];
	}

	/** @return string Título padrão. */
	public function get_default_heading() {
		return chamados_email_tipos()[ static::TIPO ]['cabecalho'];
	}

	/** @return string Cabeçalhos: quem responder o e-mail cai na caixa da equipe. */
	public function get_headers() {
		return 'Content-Type: ' . $this->get_content_type() . "\r\nReply-To: " . chamados_equipe_email() . "\r\n";
	}

	/** @return string Corpo em HTML. */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->argumentos(), '', $this->template_base );
	}

	/** @return string Corpo em texto puro. */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->argumentos(), '', $this->template_base );
	}

	/** @return array Variáveis dos modelos. */
	private function argumentos() {
		return array(
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'conteudo'           => chamados_email_conteudo( static::TIPO, $this->alvo[0], $this->alvo[1] ),
			'email'              => $this,
		);
	}
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile, Squiz.Commenting.ClassComment
class Chamados_Email_Recebido extends Chamados_Email {
	const TIPO = 'recebido';
}
class Chamados_Email_Resposta extends Chamados_Email {
	const TIPO = 'resposta';
}
class Chamados_Email_Resolvido extends Chamados_Email {
	const TIPO = 'resolvido';
}
class Chamados_Email_Link extends Chamados_Email {
	const TIPO = 'link';
}
class Chamados_Email_Equipe extends Chamados_Email {
	const TIPO = 'equipe';
}
class Chamados_Email_Prazos extends Chamados_Email {
	const TIPO = 'prazos';
}
