/**
 * Contrato do plugin (docs/CONTRATO.md): privacidade da página do cliente,
 * ligação com o Forminator, travas do painel e independência do site.
 */
const assert = require('node:assert');
const { readFileSync, readdirSync } = require('node:fs');
const { join } = require('node:path');

const raiz = join(__dirname, '..');
const ler = (arquivo) => readFileSync(join(raiz, arquivo), 'utf8').replace(/\r\n/g, '\n');
const base = 'chamados/includes/';
const [dados, configuracoes, formulario, emails, pagina, painel] = ['dados', 'configuracoes', 'formulario', 'emails', 'pagina', 'painel'].map((nome) => ler(`${base}${nome}.php`));
const principal = ler('chamados/chamados.php');

// Versão igual no cabeçalho e na constante.
assert.strictEqual(principal.match(/\* Version:\s+(\S+)/)[1], principal.match(/CHAMADOS_VERSAO = '([^']+)'/)[1]);

// Toda função com o prefixo do plugin.
const php = readdirSync(join(raiz, 'chamados'), { recursive: true }).filter((nome) => /\.(php|css)$/.test(nome));
assert.ok(php.length >= 11, `arquivos do plugin: ${php.length}`);
for (const nome of php) {
  const texto = ler(join('chamados', nome));
  for (const [, funcao] of texto.matchAll(/^function (\w+)/gm)) assert.ok(funcao.startsWith('chamados_'), `${funcao} sem prefixo`);
}

// O chamado só nasce depois de o Forminator gravar as respostas.
const anotar = formulario.slice(formulario.indexOf('function chamados_anotar_envio'), formulario.indexOf("add_action( 'forminator_custom_form_submit_before_set_fields'"));
assert.ok(anotar.includes('chamados_envio_atual(') && !/criar|do_envio|enfileirar/.test(anotar), 'o gancho anterior à gravação só anota o envio');
assert.match(formulario, /add_filter\( 'forminator_custom_form_thankyou_message'/);
assert.match(formulario, /add_action\( 'forminator_after_handle_form'/);
assert.match(formulario, /catch \( \\Throwable/);

// O WordPress recusa tipo de post e situação com mais de 20 letras, e o chamado não grava.
const nomes = [...dados.matchAll(/const CHAMADOS_(?:TIPO|MENSAGEM)\s*=\s*'([^']+)'/g), ...dados.matchAll(/'(chamado-[a-z]+)'\s*=>/g)].map((m) => m[1]);
assert.strictEqual(nomes.length, 6, `nomes encontrados: ${nomes}`);
for (const nome of nomes) assert.ok(nome.length <= 20, `${nome} passa de 20 letras`);

// Dados fora de qualquer tela pública.
assert.match(dados, /'public'\s*=> false,\n\s*'show_ui'\s*=> false,\n\s*'show_in_rest' => false/);
assert.ok(dados.includes('Require all denied'), 'a pasta de fotos nega acesso direto');
assert.match(formulario, /add_filter\( 'wp_unique_filename', 'chamados_sortear_nome'/, 'a foto do formulário ganha nome sorteado');
assert.match(formulario, /add_filter\( 'wp_insert_attachment_data', 'chamados_anexo_privado'/, 'e entra privada na biblioteca');
assert.ok(dados.includes('hash_equals('), 'a chave é comparada em tempo constante');

// Página do cliente: sem cache, sem índice, sem chave vazando por referência.
for (const trecho of ['nocache_headers()', 'litespeed_control_set_nocache', 'DONOTCACHEPAGE', 'noindex', 'Referrer-Policy: no-referrer', "'httponly' => true", "'samesite' => 'Lax'", 'wp_verify_nonce(', 'chamados_limite_excedido(', "'rastro_pagina_privada'"]) {
  assert.ok(pagina.includes(trecho), `página do cliente: ${trecho}`);
}

// Toda ação do wp-admin confere capacidade e nonce.
const telas = painel + configuracoes;
const acoes = [...telas.matchAll(/add_action\( 'admin_post_\w+', '(\w+)' \)/g)].map((m) => m[1]);
assert.strictEqual(acoes.length, 4);
for (const acao of acoes) {
  const corpo = telas.slice(telas.indexOf(`function ${acao}(`)).split('\n}\n')[0];
  assert.ok(corpo.includes('current_user_can( chamados_capacidade() )') && corpo.includes('check_admin_referer('), `${acao} confere capacidade e nonce`);
}
assert.ok(!/admin_post_nopriv/.test(telas));
assert.match(painel, /add_menu_page\(/, 'o painel tem item próprio no menu');

// Funciona sem WooCommerce.
assert.match(configuracoes, /class_exists\( 'WooCommerce' \) \? 'manage_woocommerce' : 'manage_options'/);
assert.match(emails, /chamados_enviar_sem_loja\( \$tipo/);

console.log('validate-chamados-contract: ok');
