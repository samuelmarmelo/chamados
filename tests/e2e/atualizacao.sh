#!/usr/bin/env bash
# Atualização real num WordPress (.github/workflows/atualizacao.yml).
set -euo pipefail
cd "$WP"
plugin=wp-content/plugins/chamados

# Os runners dividem o IP, e a leitura anônima da API tem 60 pedidos por hora.
# Só no teste, só para a API: o pedido leva o token do job.
echo 'leitura anônima da API neste runner:'
curl -sI "https://api.github.com/repos/$REPO/releases/latest" | grep -iE '^(HTTP|x-ratelimit-remaining)' || true
mkdir -p wp-content/mu-plugins
cat > wp-content/mu-plugins/token-do-teste.php <<'PHP'
<?php
add_filter( 'http_request_args', static function ( $args, $url ) {
	if ( 0 === strpos( $url, 'https://api.github.com/' ) ) {
		$args['headers']['Authorization'] = 'Bearer ' . getenv( 'GITHUB_TOKEN' );
	}
	return $args;
}, 10, 2 );
// Falha de conexão do runner aparece no log com o motivo.
add_action( 'http_api_debug', static function ( $resposta, $contexto, $classe, $args, $url ) {
	if ( is_wp_error( $resposta ) ) {
		fwrite( STDERR, 'conexão falhou: ' . wp_parse_url( $url, PHP_URL_HOST ) . ': ' . $resposta->get_error_message() . "\n" );
	}
}, 10, 5 );
PHP

# A versão publicada, só que dizendo ser a 0.0.1, e sem leitura em cache.
antiga() {
  mkdir -p "$plugin" && cp -r /tmp/original/chamados/. "$plugin/"
  sed -i -E "s/(\* Version: +)\S+/\10.0.1/; s/CHAMADOS_VERSAO = '[^']+'/CHAMADOS_VERSAO = '0.0.1'/" "$plugin/chamados.php"
  wp plugin activate chamados --quiet
  wp transient delete update_plugins --network --quiet || true
  wp transient delete chamados_atualizador_release --network --quiet || true
  # O runner às vezes perde a conexão com a API: até 3 leituras, e a falha fica no log.
  for _ in 1 2 3; do
    wp eval 'exit( empty( chamados_atualizador_release( true )["ok"] ) ? 1 : 0 );' && break
    sleep 5
  done
}
versao() { sed -nE 's/^ \* Version: +(\S+)$/\1/p' "$plugin/chamados.php"; }
confere() { [ "$2" = "$3" ] || { echo "FALHOU: $1 (esperado '$3', veio '$2')"; exit 1; }; echo "ok: $1"; }

diff -r /tmp/fonte/chamados /tmp/original/chamados
echo 'ok: pacote público igual ao código da tag'

antiga
wp eval 'echo "leitura da versão: ", wp_json_encode( array_intersect_key( chamados_atualizador_release(), array( "ok" => 1, "erro" => 1, "versao" => 1, "data" => 1 ) ) ), "\n";'
confere 'a versão nova é oferecida' "$(wp plugin list --name=chamados --field=update_version)" "$VERSAO"

# Oferta já guardada e plugin desativado: nada instala sem conferência.
wp plugin list --name=chamados --field=update_version > /dev/null
wp plugin deactivate chamados --quiet
wp plugin update chamados || true
confere 'plugin desativado: nada instalado' "$(versao)" 0.0.1

antiga
wp plugin list --name=chamados --field=update_version > /dev/null
sed -i -E "s/'[0-9a-f]{64}'/'$(openssl rand -hex 32)'/" "$plugin/atualizacao/chaves.php"
wp plugin update chamados > /tmp/recusa.txt 2>&1 || true
cat /tmp/recusa.txt
grep -q 'assinatura do pacote não confere' /tmp/recusa.txt || { echo 'FALHOU: recusa sem o motivo'; exit 1; }
confere 'chave que não assinou: nada instalado' "$(versao)" 0.0.1

antiga
wp plugin update chamados
confere 'atualização pelo botão' "$(versao)" "$VERSAO"
diff -r /tmp/original/chamados "$plugin"
echo 'ok: arquivos iguais aos da versão publicada'
confere 'continua ativo' "$(wp plugin list --name=chamados --field=status)" active

antiga
wp eval-file "$GITHUB_WORKSPACE/tests/e2e/atualizacao-automatica.php" recente
confere 'automática: publicada há menos de 48 h espera' "$(versao)" 0.0.1
confere 'automática: e continua oferecida' "$(wp plugin list --name=chamados --field=update_version)" "$VERSAO"
wp eval-file "$GITHUB_WORKSPACE/tests/e2e/atualizacao-automatica.php" antiga
confere 'automática: publicada há mais de 48 h instala' "$(versao)" "$VERSAO"
confere 'continua ativo depois da automática' "$(wp plugin list --name=chamados --field=status)" active
if [ -d /tmp/anterior ]; then
  antiga
  cp -r /tmp/anterior/chamados/. "$plugin/"
  echo "versão anterior de verdade: $(tr -d '\r' < "$plugin/chamados.php" | sed -nE 's/^ \* Version: +(\S+)$/\1/p')"
  wp plugin update chamados
  confere 'a versão anterior publicada atualiza para a nova' "$(versao)" "$VERSAO"
fi

if grep 'plugins/chamados' wp-content/debug.log 2>/dev/null; then echo 'FALHOU: erro do plugin no debug.log'; exit 1; fi
echo 'ok: debug.log sem erro do plugin'
