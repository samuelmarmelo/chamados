<?php
/**
 * Chaves públicas que assinam as versões publicadas do Chamados (Ed25519, 32
 * bytes em hex minúsculo). Só versão assinada por uma destas chaves é
 * instalada pelo atualizador (atualizacao/atualizador.php).
 *
 * Troca de chave (docs/RELEASE.md, seção 3): uma versão assinada pela chave
 * antiga traz a nova nesta lista; a seguinte já sai assinada pela nova e
 * tira a antiga. Sem filtro de propósito: nenhum código de fora acrescenta
 * chave.
 *
 * @package Chamados
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'chamados_atualizador_chaves' ) ) {

	/**
	 * Chaves públicas confiáveis.
	 *
	 * @return string[] Hex minúsculo, 64 caracteres cada.
	 */
	function chamados_atualizador_chaves(): array {
		return array(
			// Chave 1, criada em 2026-12-23.
			'487d9417ca773121626329bf89cd6af3f68ab28cd3d91f309e2d0b28cf1a82e2',
		);
	}
}
