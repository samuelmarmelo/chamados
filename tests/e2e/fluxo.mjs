/**
 * Fluxo completo num WordPress real (.github/workflows/e2e.yml). Precisa de
 * WP (pasta do WordPress), SENHA (do admin) e do site em 127.0.0.1:8080, com a
 * semente de tools/local/semente.php. Os e-mails são capturados por ela.
 */
import assert from 'node:assert';
import { execFile, execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync } from 'node:fs';
import { promisify } from 'node:util';
import { deflateSync, crc32 } from 'node:zlib';
import { chromium } from 'playwright-core';

const SITE = 'http://127.0.0.1:8080';
const TELAS = 'tests/e2e/telas';
mkdirSync(TELAS, { recursive: true });

const wp = (...args) => execFileSync('wp', [`--path=${process.env.WP}`, ...args], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'inherit'] }).trim();
const php = (codigo) => wp('eval', codigo);
const passo = (texto) => console.log(`ok    ${texto}`);

/** Roda a fila de e-mails e devolve os que saíram desde a última chamada. */
function emails() {
  wp('cron', 'event', 'run', '--due-now', '--quiet');
  if (php("echo function_exists('as_schedule_single_action') ? 1 : 0;") === '1') wp('action-scheduler', 'run', '--quiet');
  const lista = JSON.parse(php("echo wp_json_encode( array_values( array_filter( (array) get_option( 'chamados_local_emails', array() ) ) ) );"));
  php("delete_option( 'chamados_local_emails' );");
  return lista;
}

/** PNG liso de 60×60. */
function png() {
  const bloco = (tipo, dados) => {
    const corpo = Buffer.concat([Buffer.from(tipo), dados]);
    const saida = Buffer.alloc(corpo.length + 8);
    saida.writeUInt32BE(dados.length, 0);
    corpo.copy(saida, 4);
    saida.writeUInt32BE(crc32(corpo), corpo.length + 4);
    return saida;
  };
  const ihdr = Buffer.from([0, 0, 0, 60, 0, 0, 0, 60, 8, 2, 0, 0, 0]);
  const linhas = Buffer.alloc(60 * 181, 120);
  for (let i = 0; i < 60; i++) linhas[i * 181] = 0;
  return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), bloco('IHDR', ihdr), bloco('IDAT', deflateSync(linhas)), bloco('IEND', Buffer.alloc(0))]);
}

const navegador = await chromium.launch({ channel: 'chrome' });
const equipe = await (await navegador.newContext({ viewport: { width: 1280, height: 900 } })).newPage();

async function enviarFormulario(pagina, texto) {
  await pagina.goto(`${SITE}/semente-chamados/`);
  await pagina.fill('input[name="text-1"]', '15234');
  await pagina.fill('input[name="name-1"]', 'Marina Conceição');
  await pagina.fill('input[name="email-1"]', 'marina@exemplo.com');
  await pagina.selectOption('select[name="select-1"]', { label: 'Devolução' }, { force: true });
  await pagina.fill('input[name="text-2"]', 'Arrependimento');
  await pagina.fill('textarea[name="textarea-1"]', texto);
  await pagina.setInputFiles('input[type="file"]', { name: 'foto.png', mimeType: 'image/png', buffer: png() });
  await pagina.waitForTimeout(2500); // O Forminator sobe a foto assim que ela é escolhida.
  await pagina.click('button.forminator-button-submit');
  await pagina.waitForSelector('.chamados-protocolo', { timeout: 30000 });
  return (await pagina.textContent('.chamados-protocolo strong')).trim();
}

try {
  /* Configuração ----------------------------------------------------------- */
  await equipe.goto(`${SITE}/wp-login.php`);
  await equipe.fill('#user_login', 'admin');
  await equipe.fill('#user_pass', process.env.SENHA);
  await Promise.all([equipe.waitForURL(/wp-admin/), equipe.click('#wp-submit')]);

  const form = php("echo get_option( 'chamados_semente' );");
  const config = `${SITE}/wp-admin/admin.php?page=chamados-configuracoes`;
  await equipe.goto(config);
  assert.match(await equipe.textContent('.notice-error'), /Nenhum formulário ligado/);
  await equipe.selectOption('#chamados-form', form);
  await equipe.selectOption('#chamados-pagina', { label: 'Suporte' });
  await equipe.fill('#chamados-equipe', 'equipe@exemplo.com');
  await equipe.fill('#chamados-prefixo', 'st');
  await equipe.fill('#chamados-cor', '#ffcd00');
  await equipe.click('#submit');
  await equipe.waitForURL(/salvo=1/);
  const mapa = {};
  for (const dado of ['email', 'nome', 'motivo', 'texto', 'pedido', 'devolucao', 'fotos']) mapa[dado] = await equipe.inputValue(`#chamados-campo-${dado}`);
  assert.deepStrictEqual(mapa, { email: 'email-1', nome: 'name-1', motivo: 'select-1', texto: 'textarea-1', pedido: 'text-1', devolucao: 'text-2', fotos: 'upload-1' });
  await equipe.screenshot({ path: `${TELAS}/configuracoes.png`, fullPage: true });
  passo('configurações ligam o formulário e os sete campos sozinhas');

  for (const loja of [false, true]) {
    const nome = loja ? 'com WooCommerce' : 'sem WooCommerce';
    if (loja) {
      wp('plugin', 'activate', 'woocommerce', '--quiet');
      php("$p = wc_create_order(); $p->set_billing_email( 'marina@exemplo.com' ); $p->save(); update_option( 'pedido_teste', $p->get_id() );");
      php("delete_transient( '_wc_activation_redirect' ); update_option( 'woocommerce_onboarding_profile', array( 'skipped' => true ) );"); // Sem o assistente inicial da loja.
      emails();
    }

    /* Cliente envia -------------------------------------------------------- */
    const contexto = await navegador.newContext({ viewport: { width: 390, height: 844 } });
    const cliente = await contexto.newPage();
    const protocolo = await enviarFormulario(cliente, `A base & a tampa vieram "trincadas" <b>${nome}</b>.`);
    assert.match(protocolo, /^ST-\d{6}-[2-9A-HJKMNP-Z]{4}$/);
    assert.match(await cliente.textContent('.chamados-protocolo'), /Fotos recebidas: 1\./);
    await cliente.waitForTimeout(7000);
    assert.ok(await cliente.isVisible('.chamados-protocolo'), 'o protocolo continua na tela');
    await cliente.screenshot({ path: `${TELAS}/protocolo-${loja ? 'loja' : 'site'}.png` });
    await cliente.click('.chamados-protocolo a');
    await cliente.waitForSelector('.chamados-pagina__conversa');
    assert.match(await cliente.textContent('.chamados-pagina__conversa'), /A base & a tampa vieram "trincadas"/);
    assert.ok(await cliente.locator('.chamados-fotos img').evaluate((img) => img.decode().then(() => img.naturalWidth === 60)), 'a foto abre para o cliente');
    assert.strictEqual(await cliente.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, 'sem rolagem lateral no celular');
    assert.strictEqual(await cliente.locator('.chamados-pagina').evaluate((el) => getComputedStyle(el).maxWidth), '800px', 'o estilo da página carregou');
    await cliente.waitForTimeout(1000); // Fim da transição entre páginas do tema.
    await cliente.screenshot({ path: `${TELAS}/cliente-${loja ? 'loja' : 'site'}.png`, fullPage: true });
    assert.strictEqual(await cliente.locator('meta[name="viewport"]').count(), 1);
    assert.ok(await cliente.locator('header').first().isVisible() && await cliente.locator('footer').first().isVisible(), 'cabeçalho e rodapé do tema');
    passo(`${nome}: envio vira atendimento, com protocolo, foto e página do cliente`);

    let lista = emails();
    const recebido = lista.find((e) => e.to === 'marina@exemplo.com' && e.subject.includes('Recebemos'));
    const aviso = lista.find((e) => e.to === 'equipe@exemplo.com');
    assert.ok(recebido && aviso, `e-mails: ${JSON.stringify(lista.map((e) => [e.to, e.subject]))}`);
    assert.ok(recebido.subject.includes(protocolo) && recebido.message.includes('trincadas') && /devolução ou cancelamento em/.test(recebido.message));
    assert.match(recebido.message, /ffcd00/i);
    assert.ok(!recebido.message.includes('<b>'), 'o texto do cliente sai escapado');
    assert.strictEqual(/template_container/.test(recebido.message), loja, 'com a loja, usa o visual dos e-mails do WooCommerce');
    passo(`${nome}: cópia ao cliente e aviso à equipe`);

    /* Acesso ---------------------------------------------------------------- */
    const link = recebido.message.match(/href="([^"]*atendimento=[^"]*)"/)[1].replace(/&#0?38;|&amp;/g, '&');
    const foto = await cliente.getAttribute('.chamados-fotos a', 'href');
    const outro = await (await navegador.newContext()).newPage();
    // O servidor do teste ignora .htaccess, como o nginx: a proteção não pode depender dele.
    const guardada = JSON.parse(php("$m = get_posts( array( 'post_type' => 'chamados_mensagem', 'post_status' => 'private', 'numberposts' => 1, 'meta_key' => '_fotos' ) ); $f = chamados_fotos( $m[0]->ID )[0]; echo wp_json_encode( $f + array( 'status' => get_post_status( $f['anexo'] ), 'url' => wp_get_attachment_url( $f['anexo'] ), 'copias' => count( (array) glob( wp_upload_dir()['basedir'] . '/chamados/*.png' ) ) ) );"));
    assert.match(guardada.arquivo, /^forminator\/.+\/uploads\/([A-Za-z0-9]+-)?foto-[0-9a-f]{32}\.png$/, 'nome sorteado na pasta do Forminator');
    assert.match(guardada.nome, /foto\.png$/, 'o sorteio não aparece para o cliente');
    assert.deepStrictEqual([guardada.status, guardada.copias], ['private', 0], 'privada na biblioteca e sem cópia');
    const visitante = (await navegador.newContext()).request;
    const adivinhada = await visitante.get(guardada.url.replace(/-[0-9a-f]{32}/, ''));
    assert.ok(!(adivinhada.headers()['content-type'] || '').startsWith('image/'), 'o nome original não abre a foto');
    const sorteio = guardada.arquivo.match(/[0-9a-f]{32}(?=\.png)/)[0];
    for (const caminho of ['/wp-json/wp/v2/media?per_page=100', `/wp-json/wp/v2/media/${guardada.anexo}`, `/?attachment_id=${guardada.anexo}`, `/?p=${guardada.anexo}`, '/?s=foto', '/wp-content/uploads/chamados/']) {
      const r = await visitante.get(`${SITE}${caminho}`);
      assert.ok(!r.url().includes(sorteio) && !(await r.text()).includes(sorteio), `${caminho} não revela a foto`);
    }
    assert.strictEqual((await outro.goto(new URL(foto, SITE).href)).status(), 404, 'sem acesso, a foto não abre');
    await outro.goto(link.replace(/k=.{6}/, 'k=000000'));
    assert.match(await outro.textContent('.chamados-pagina__aviso'), /não vale mais/);
    const resposta = await outro.goto(link);
    assert.ok(!outro.url().includes('k='), 'a chave sai do endereço');
    assert.match(resposta.headers()['x-robots-tag'] || '', /noindex/);
    assert.match(await outro.textContent('.chamados-pagina h1'), new RegExp(protocolo));
    await outro.click('.chamados-pagina__sair button');
    await outro.fill('#atendimento-protocolo', protocolo);
    await outro.fill('#atendimento-email', 'marina@exemplo.com');
    await outro.click('.chamados-pagina form button');
    assert.match(await outro.textContent('.chamados-pagina__aviso'), /Se os dados estiverem certos/);
    lista = emails();
    assert.ok(lista.some((e) => e.to === 'marina@exemplo.com' && e.subject.includes('Link')), 'o link é reenviado');
    passo(`${nome}: só a chave certa abre, e o link é reenviado`);

    /* Equipe ----------------------------------------------------------------- */
    await equipe.goto(`${SITE}/wp-admin/admin.php?page=chamados`);
    await equipe.screenshot({ path: `${TELAS}/fila-${loja ? 'loja' : 'site'}.png` });
    await equipe.click(`a.row-title:has-text("${protocolo}")`);
    await equipe.fill('#chamados-texto', 'Nota só da equipe');
    await equipe.click('button[value="nota"]');
    await equipe.waitForURL(/aviso=nota/);
    await equipe.fill('#chamados-texto', 'Vamos trocar a base. Pode mandar o endereço?');
    await equipe.click('button[value="resposta"]');
    await equipe.waitForURL(/aviso=respondido/);
    assert.strictEqual(await equipe.locator('.chamados__conversa li').count(), 3);
    const dados = await equipe.textContent('.chamados__colunas .widefat');
    assert.ok(dados.includes('15234'));
    assert.strictEqual(dados.includes('Não confirmado'), loja, 'só a loja confere o pedido');
    if (loja) {
      php(`update_post_meta( chamados_por_protocolo( '${protocolo}' ), '_pedido', get_option( 'pedido_teste' ) );`);
      await equipe.reload();
      assert.ok(await equipe.locator('.chamados__colunas .widefat a').count(), 'pedido do mesmo e-mail vira link');
    }
    assert.strictEqual(await equipe.locator('.chamados__colunas').evaluate((el) => getComputedStyle(el).display), 'grid', 'o estilo do painel carregou');
    await equipe.screenshot({ path: `${TELAS}/atendimento-${loja ? 'loja' : 'site'}.png`, fullPage: true });
    lista = emails();
    assert.ok(lista.some((e) => e.to === 'marina@exemplo.com' && e.message.includes('Vamos trocar a base')) && !lista.some((e) => e.message.includes('Nota só')));
    passo(`${nome}: equipe responde, e a nota interna não sai`);

    /* Conversa e encerramento ------------------------------------------------ */
    await cliente.goto(`${SITE}/semente-chamados/?atendimento=1`);
    const conversa = await cliente.textContent('.chamados-pagina__conversa');
    assert.ok(conversa.includes('Vamos trocar a base') && conversa.includes('Site de Teste') && !conversa.includes('Nota só'));
    await cliente.fill('#atendimento-texto', 'A peça tem < 10 mm. Rua das Flores, 10');
    await cliente.click('.chamados-pagina form button');
    assert.match(await cliente.textContent('.chamados-pagina__aviso'), /Recebemos sua mensagem/);
    lista = emails();
    assert.ok(lista.some((e) => e.to === 'equipe@exemplo.com' && e.message.includes('Rua das Flores')));
    if (loja) {
      php(`$id = chamados_por_protocolo( '${protocolo}' ); $e = WC()->mailer()->get_emails()['Chamados_Email_Equipe']; $e->email_type = 'plain'; $e->trigger( $id, chamados_ultima_do_cliente( $id ) );`);
      const puro = emails()[0].message;
      assert.ok(puro.includes('< 10 mm. Rua das Flores') && !puro.includes('&lt;'), `texto puro inteiro: ${puro}`);
    }

    // O painel estava aberto antes da mensagem do cliente: o atendimento não pode sair da fila.
    await equipe.check('input[value="chamado-cliente"]');
    await equipe.fill('#chamados-texto', 'Resposta cruzada');
    await equipe.click('button[value="resposta"]');
    await equipe.waitForURL(/aviso=nova/);
    assert.strictEqual(php(`$id = chamados_por_protocolo( '${protocolo}' ); echo get_post_status( $id ) . ( get_post_meta( $id, '_prazo', true ) ? ' com prazo' : '' );`), 'chamado-andamento com prazo');
    emails();
    await equipe.reload();
    await equipe.check('input[value="chamado-resolvido"]');
    await equipe.click('button[value="situacao"]');
    await equipe.waitForURL(/aviso=resolvido/);
    lista = emails();
    assert.ok(lista.some((e) => e.subject.includes('resolvido')));
    await cliente.goto(`${SITE}/semente-chamados/?atendimento=1`);
    assert.match(await cliente.textContent('.chamados-pagina__situacao'), /Encerrado em/);
    await cliente.fill('#atendimento-texto', 'Chegou errado de novo');
    await cliente.click('.chamados-pagina form button');
    assert.strictEqual(php(`echo get_post_status( chamados_por_protocolo( '${protocolo}' ) );`), 'chamado-andamento');
    emails();
    passo(`${nome}: cliente responde, equipe encerra, cliente reabre`);

    /* E-mail que não sai ------------------------------------------------------ */
    php(`update_option( 'chamados_local_email_quebrado', 1 ); $id = chamados_por_protocolo( '${protocolo}' ); foreach ( array( 1, 2, 3 ) as $t ) { chamados_enviar_da_fila( 'link', $id, 0, $t ); } delete_option( 'chamados_local_email_quebrado' );`);
    await equipe.goto(`${SITE}/wp-admin/admin.php?page=chamados`);
    assert.match(await equipe.textContent('.notice-error'), /não saiu em 3 tentativas/);
    await equipe.click('.notice-error input[type="submit"]');
    await equipe.waitForURL(/aviso=falhas/);
    emails();
    passo(`${nome}: e-mail recusado 3 vezes aparece no painel`);
    await contexto.close();
  }

  /* Tema clássico ----------------------------------------------------------- */
  assert.strictEqual(php('echo wp_is_block_theme() ? 1 : 0;'), '1', 'o fluxo acima rodou num tema de blocos');
  wp('theme', 'install', 'twentytwentyone', '--activate', '--quiet');
  const classico = await (await navegador.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  await classico.goto(`${SITE}/semente-chamados/?atendimento=1`);
  assert.ok(await classico.isVisible('#atendimento-protocolo') && await classico.isVisible('#masthead') && await classico.locator('#colophon').count());
  await classico.screenshot({ path: `${TELAS}/tema-classico.png`, fullPage: true });
  passo('página do cliente também no tema clássico');

  /* Cliques simultâneos ----------------------------------------------------- */
  const criar = (n) => promisify(execFile)('wp', [`--path=${process.env.WP}`, 'eval', `while ( microtime( true ) < ${Date.now() / 1000 + 6} ) { usleep( 1000 ); } echo chamados_criar( array( 'pedido' => '', 'nome' => '', 'email' => 'junto@exemplo.com', 'motivo' => '', 'texto' => 'Clique duplo', 'fotos' => array(), 'entry_id' => ${900000 + n} ) )['id'];`]);
  const juntos = (await Promise.all([1, 2, 3, 4].map(criar))).map((r) => r.stdout.trim());
  assert.ok(Number(juntos[0]) > 0 && new Set(juntos).size === 1, `4 criações simultâneas, 1 atendimento: ${juntos}`);
  passo('4 envios iguais e simultâneos viram um atendimento');

  /* Fotos de antes do plugin ------------------------------------------------ */
  const fotoVelha = Number(php(`remove_filter( 'wp_insert_attachment_data', 'chamados_anexo_privado' ); echo wp_insert_attachment( array( 'post_title' => 'antiga', 'post_mime_type' => 'image/png', 'guid' => forminator_get_upload_url( ${form}, 'uploads' ) . '/antiga.png' ) );`));
  const imagemDoSite = Number(php("echo wp_insert_attachment( array( 'post_title' => 'logo', 'post_mime_type' => 'image/png', 'guid' => wp_upload_dir()['url'] . '/logo.png' ) );"));
  const midia = async (id) => (await (await navegador.newContext()).request.get(`${SITE}/wp-json/wp/v2/media/${id}`)).status();
  assert.strictEqual(await midia(fotoVelha), 200, 'antes, a foto antiga era pública');
  await equipe.goto(config);
  await Promise.all([equipe.waitForURL(/salvo=1/), equipe.click('#submit')]);
  assert.deepStrictEqual([await midia(fotoVelha), await midia(imagemDoSite)], [401, 200], 'salvar esconde a foto antiga e não mexe no resto da biblioteca');
  passo('salvar as configurações torna privadas as fotos antigas do formulário');

  /* Permissões e reparo ---------------------------------------------------- */
  assert.strictEqual(php("$e = wp_insert_user( array( 'user_login' => 'editora', 'user_pass' => wp_generate_password(), 'user_email' => 'editora@exemplo.com', 'role' => 'editor' ) ); $m = get_posts( array( 'post_type' => 'chamados_mensagem', 'post_status' => 'private', 'numberposts' => 1 ) )[0]; $t = get_post_type_object( 'chamados_mensagem' ); foreach ( array( $e, 1 ) as $u ) { echo (int) user_can( $u, $t->cap->edit_posts ), (int) user_can( $u, 'read_post', $m->ID ), (int) user_can( $u, 'edit_post', $m->ID ), (int) user_can( $u, 'delete_post', $m->ID ); }"), '00000000', 'XML-RPC e outros editores não alcançam as mensagens');
  const anonimo = (await navegador.newContext()).request;
  assert.strictEqual((await anonimo.get(`${SITE}/wp-json/wp/v2/types/chamados_chamado`)).status(), 401, 'a REST nega o tipo');
  for (const tipo of ['chamados_chamado', 'chamados_mensagem']) assert.strictEqual((await anonimo.get(`${SITE}/wp-json/wp/v2/${tipo}`)).status(), 404, 'a REST não tem rota do conteúdo');
  const semChamado = Number(php(`$e = new Forminator_Form_Entry_Model(); $e->entry_type = 'custom-forms'; $e->form_id = ${form}; $e->save(); $e->set_fields( array( array( 'name' => 'email-1', 'value' => 'joao@exemplo.com' ), array( 'name' => 'textarea-1', 'value' => 'Envio sem chamado' ) ) ); global $wpdb; $wpdb->update( $wpdb->prefix . 'frmt_form_entry', array( 'date_created' => wp_date( 'Y-m-d H:i:s', time() - 1200 ) ), array( 'entry_id' => $e->entry_id ) ); update_option( 'chamados_desde', wp_date( 'Y-m-d H:i:s', time() - 3600 ) ); echo $e->entry_id;`));
  php("do_action( 'chamados_rotina' );");
  assert.notStrictEqual(php(`echo chamados_por_envio( ${semChamado} );`), '0');
  passo('a rotina cria o atendimento de um envio que ficou sem');

  const log = `${process.env.WP}/wp-content/debug.log`;
  const erros = existsSync(log) ? readFileSync(log, 'utf8').split('\n').filter((linha) => /plugins\/chamados\/|repo\/chamados|chamados_/.test(linha) && /PHP (Fatal|Warning|Notice|Deprecated)/.test(linha)) : [];
  assert.deepStrictEqual(erros, [], 'debug.log sem erro do plugin');
  passo('debug.log sem erro do plugin');
} catch (erro) {
  for (const [i, pagina] of navegador.contexts().flatMap((c) => c.pages()).entries()) await pagina.screenshot({ path: `${TELAS}/falha-${i}.png`, fullPage: true }).catch(() => {});
  throw erro;
} finally {
  await navegador.close();
}
