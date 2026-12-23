#!/usr/bin/env node
/**
 * Release do Chamados: zip do plugin, checksum e assinatura, publicados como
 * versão do repositório. Sem dependências: git 2.40+ e Node 18+.
 *
 *   node tools/release.mjs            publica a versão (main limpa = origin/main)
 *   node tools/release.mjs --dry-run  monta, assina e confere, sem escrever na rede
 *
 * Passos (qualquer falha para tudo antes de publicar):
 *  1. Confere a árvore: branch main, sem mudança local, HEAD igual a
 *     origin/main, tag vX.Y.Z ainda livre (local e remota).
 *  2. Confere a versão: cabeçalho `Version` de chamados/chamados.php, constante
 *     CHAMADOS_VERSAO e seção `## [X.Y.Z]`
 *     do CHANGELOG.md, todos iguais.
 *  3. Roda a suíte (node tests/run.js).
 *  4. Monta chamados-vX.Y.Z.zip com `git archive` do HEAD (pasta chamados/ na
 *     raiz), confere a lista de arquivos (só a pasta do plugin, nada de dev)
 *     e o tamanho (até 5 MB).
 *  5. Escreve chamados-vX.Y.Z.zip.sha256 (`<hex>  chamados-vX.Y.Z.zip`) e
 *     chamados-vX.Y.Z.zip.sig (assinatura Ed25519 em hex da mensagem da
 *     seção 2 de docs/RELEASE.md). A chave pública da chave usada precisa
 *     estar em chamados/atualizacao/chaves.php, senão os sites recusariam.
 *  6. Cria a versão em rascunho, envia os três arquivos, confere nome,
 *     tamanho e SHA-256 de cada um e só então publica como a mais recente.
 *     Rascunho da mesma tag deixado por falha anterior é reaproveitado.
 *
 * Token (nunca impresso nem gravado): GITHUB_TOKEN ou GH_TOKEN; sem elas, o
 * do Git para github.com (`git credential fill`). Precisa de escrita em
 * Contents do repositório. Chave privada: ver tools/chave.mjs.
 *
 * Contrato: docs/RELEASE.md.
 */
import { spawnSync } from 'node:child_process';
import { createHash, createPublicKey, sign, verify } from 'node:crypto';
import { mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { lerChavePrivada, publicaEmHex } from './chave.mjs';

const raiz = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const REPO = 'samuelmarmelo/chamados';
const API = 'https://api.github.com';
const UPLOADS = 'https://uploads.github.com';
const SLUG = 'chamados';
const NOME = 'Chamados';
// Igual a CHAMADOS_ATUALIZADOR_LIMITE (chamados/atualizacao/atualizador.php).
const LIMITE = 5 * 1024 * 1024;

/** Mensagem assinada (docs/RELEASE.md, seção 2). */
export function mensagemAssinada(tag, arquivo, hex) {
  return `chamados-release-v1\ntag: ${tag}\narquivo: ${arquivo}\nsha256: ${hex}\n`;
}

/** Chaves públicas confiáveis declaradas em chamados/atualizacao/chaves.php. */
export function chavesConfiaveis(php) {
  const corpo = /function chamados_atualizador_chaves\(\)[^{]*\{([\s\S]*?)\n\}/.exec(php);
  if (!corpo) return [];
  return [...corpo[1].matchAll(/'([0-9a-f]{64})'/g)].map((m) => m[1]);
}

/** Versão X.Y.Z no mesmo formato que o plugin aceita (chamados_atualizador_versao_valida). */
export function versaoValida(v) {
  return typeof v === 'string' && /^(?:0|[1-9]\d{0,3})\.(?:0|[1-9]\d{0,3})\.(?:0|[1-9]\d{0,3})$/.test(v);
}

/** Host aceito para o link assinado de um arquivo de versão. */
export const DESTINO = /^https:\/\/(?:release-assets|objects|github-releases)\.githubusercontent\.com\//;

/**
 * Nomes das entradas de um zip (diretório central), recusando link. Serve
 * para conferir o zip gerado, não a árvore do Git.
 */
export function entradasDoZip(zip) {
  let fim = -1;
  for (let i = zip.length - 22; i >= Math.max(0, zip.length - 65557); i--) {
    if (zip.readUInt32LE(i) === 0x06054b50) { fim = i; break; }
  }
  if (fim < 0) throw new Error('zip sem diretório central');
  const total = zip.readUInt16LE(fim + 10);
  let p = zip.readUInt32LE(fim + 16);
  const nomes = [];
  for (let n = 0; n < total; n++) {
    if (zip.readUInt32LE(p) !== 0x02014b50) throw new Error('entrada do zip inválida');
    const lenNome = zip.readUInt16LE(p + 28);
    const lenExtra = zip.readUInt16LE(p + 30);
    const lenComent = zip.readUInt16LE(p + 32);
    const tipo = (zip.readUInt32LE(p + 38) >>> 16) & 0o170000;
    const nome = zip.subarray(p + 46, p + 46 + lenNome).toString('utf8');
    if (tipo === 0o120000) throw new Error(`link no zip: ${nome}`);
    nomes.push(nome);
    p += 46 + lenNome + lenExtra + lenComent;
  }
  return nomes;
}

/** Arquivo do repositório que não pode ir no zip (caminho a partir de chamados/). */
export function proibidoNoZip(relativo) {
  return /(^|\/)(tests?|node_modules|\.github|docs|tools)\//.test(relativo)
    || /\.(pem|key|env|zip|sh|ps1|map|log)$/i.test(relativo)
    || /(^|\/)\.[^/]+$/.test(relativo);
}

function falhar(msg) {
  console.error(`release: ${msg}`);
  process.exit(1);
}

/** Ambiente dos processos filhos: sem senha da chave e sem token. */
export function ambienteLimpo(env = process.env) {
  const limpo = { ...env };
  for (const k of ['CHAMADOS_CHAVE_SENHA', 'GITHUB_TOKEN', 'GH_TOKEN']) delete limpo[k];
  return limpo;
}

function git(args) {
  const r = spawnSync('git', args, { cwd: raiz, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, env: ambienteLimpo() });
  if (r.status !== 0) falhar(`git ${args.join(' ')} falhou: ${(r.stderr || '').trim()}`);
  return (r.stdout || '').trim();
}

const ler = (p) => readFileSync(join(raiz, p), 'utf8').replace(/\r\n/g, '\n');

async function principal() {
  const SECO = process.argv.includes('--dry-run');

  // 1. Árvore.
  const branch = git(['rev-parse', '--abbrev-ref', 'HEAD']);
  if (branch !== 'main') falhar(`release só sai da main (agora: ${branch})`);
  if (git(['status', '--porcelain'])) falhar('há mudanças locais; commite ou guarde antes');
  const busca = spawnSync('git', ['fetch', '-q', 'origin', '--tags'], { cwd: raiz, encoding: 'utf8', env: ambienteLimpo() });
  if (busca.status !== 0 && !SECO) falhar('git fetch falhou: sem rede não há release');
  const head = git(['rev-parse', 'HEAD']);
  if (!SECO && head !== git(['rev-parse', 'origin/main'])) falhar('HEAD diferente de origin/main: faça o push antes');

  // 2. Versão.
  const plugin = ler('chamados/chamados.php');
  const versao = (/^ \* Version:\s+(\S+)$/m.exec(plugin) || [])[1] || '';
  if (!versaoValida(versao)) falhar(`Version inválida em chamados/chamados.php: "${versao}"`);
  const constante = (/const CHAMADOS_VERSAO = '([^']+)';/.exec(plugin) || [])[1];
  if (constante !== versao) falhar(`CHAMADOS_VERSAO (${constante}) diferente de Version (${versao})`);
  const changelog = ler('CHANGELOG.md');
  const inicio = changelog.indexOf(`## [${versao}]`);
  if (inicio < 0) falhar(`CHANGELOG.md sem a seção ## [${versao}]`);
  const resto = changelog.slice(changelog.indexOf('\n', inicio) + 1);
  const fim = resto.search(/^## \[/m);
  const notas = (fim < 0 ? resto : resto.slice(0, fim)).trim();
  if (!notas) falhar(`seção ## [${versao}] do CHANGELOG.md vazia`);
  const tag = `v${versao}`;
  if (git(['tag', '--list', tag])) falhar(`a tag ${tag} já existe: suba a versão`);
  const remota = spawnSync('git', ['ls-remote', '--tags', 'origin', `refs/tags/${tag}`], { cwd: raiz, encoding: 'utf8', env: ambienteLimpo() });
  if ((remota.stdout || '').trim()) falhar(`a tag ${tag} já existe no repositório: suba a versão`);

  const numero = (v) => v.replace(/^v/, '').split('.').reduce((soma, parte) => soma * 10000 + Number(parte), 0);
  const maior = git(['tag', '--list', 'v*']).split('\n').filter((t) => versaoValida(t.slice(1)) && numero(t) > numero(tag));
  if (maior.length) falhar(`já existe versão maior que ${tag}: ${maior.join(', ')}`);

  // 3. Suíte.
  const suite = spawnSync(process.execPath, [join(raiz, 'tests', 'run.js')], { cwd: raiz, encoding: 'utf8', env: ambienteLimpo() });
  process.stdout.write(suite.stdout || '');
  if (suite.status !== 0) falhar('a suíte falhou; nada foi publicado');

  // 4. Zip.
  const arquivos = git(['ls-tree', '-r', '--name-only', 'HEAD', 'chamados']).split('\n').filter(Boolean);
  // export-ignore e export-subst de qualquer origem (.gitattributes de qualquer pasta, .git/info/attributes).
  const atributos = spawnSync('git', ['check-attr', '--stdin', 'export-ignore', 'export-subst'], { cwd: raiz, encoding: 'utf8', input: arquivos.join('\n') + '\n', env: ambienteLimpo() }).stdout || '';
  if (/: export-(?:ignore|subst): (?!unspecified)/.test(atributos)) falhar('atributo export-ignore ou export-subst em arquivo de chamados/: o zip sairia diferente da árvore');
  if (git(['ls-tree', '-r', 'HEAD', 'chamados']).split('\n').some((l) => l.startsWith('120000 '))) falhar('link simbólico dentro de chamados/');
  for (const a of arquivos) {
    if (!a.startsWith('chamados/')) falhar(`arquivo fora da pasta do plugin: ${a}`);
    if (proibidoNoZip(a.slice('chamados/'.length))) falhar(`arquivo proibido no zip: ${a}`);
  }
  for (const obrigatorio of ['chamados/chamados.php', 'chamados/atualizacao/atualizador.php', 'chamados/atualizacao/chaves.php']) {
    if (!arquivos.includes(obrigatorio)) falhar(`falta no zip: ${obrigatorio}`);
  }
  const pasta = mkdtempSync(join(tmpdir(), 'chamados-release-'));
  const nomeZip = `${SLUG}-${tag}.zip`;
  const caminhoZip = join(pasta, nomeZip);
  // Na subpasta o .gitattributes da raiz não vale: sem isto o Windows troca LF por CRLF.
  git(['-c', 'core.autocrlf=false', '-c', 'core.eol=lf', 'archive', '--format=zip', `--prefix=${SLUG}/`, '-o', caminhoZip, 'HEAD:chamados']);
  const zip = readFileSync(caminhoZip);
  if (zip.length > LIMITE) falhar(`zip com ${zip.length} bytes passa do limite de ${LIMITE}`);
  if (zip.length < 1024) falhar('zip pequeno demais');
  const doZip = entradasDoZip(zip).filter((n) => !n.endsWith('/')).sort();
  if (JSON.stringify(doZip) !== JSON.stringify([...arquivos].sort())) falhar('a lista de arquivos do zip gerado é diferente da árvore chamados/');

  // 5. Checksum e assinatura.
  const hex = createHash('sha256').update(zip).digest('hex');
  const conteudoHash = Buffer.from(`${hex}  ${nomeZip}\n`, 'utf8');
  const chave = lerChavePrivada();
  const publica = publicaEmHex(chave);
  if (!chavesConfiaveis(ler('chamados/atualizacao/chaves.php')).includes(publica)) {
    falhar('a chave pública desta chave privada não está em chamados/atualizacao/chaves.php; os sites recusariam a versão');
  }
  const mensagem = Buffer.from(mensagemAssinada(tag, nomeZip, hex), 'utf8');
  const assinatura = sign(null, mensagem, chave);
  if (!verify(null, mensagem, createPublicKey(chave), assinatura)) falhar('a assinatura não confere com a própria chave');
  const conteudoSig = Buffer.from(`${assinatura.toString('hex')}\n`, 'utf8');
  writeFileSync(join(pasta, `${nomeZip}.sha256`), conteudoHash);
  writeFileSync(join(pasta, `${nomeZip}.sig`), conteudoSig);
  console.log(`release: ${nomeZip} ${zip.length} bytes, ${arquivos.length} arquivos`);
  console.log(`release: sha256 ${hex}`);
  console.log(`release: assinado com a chave ${publica}`);

  if (SECO) {
    console.log(`release: --dry-run, nada publicado. Arquivos em ${pasta}`);
    return;
  }

  // 6. Publicação.
  const TOKEN = (() => {
    if (process.env.GITHUB_TOKEN) return process.env.GITHUB_TOKEN.trim();
    if (process.env.GH_TOKEN) return process.env.GH_TOKEN.trim();
    const r = spawnSync('git', ['credential', 'fill'], { input: 'protocol=https\nhost=github.com\n\n', encoding: 'utf8', env: ambienteLimpo() });
    const m = /^password=(.+)$/m.exec(r.stdout || '');
    if (!m) falhar('sem token: defina GITHUB_TOKEN');
    return m[1].trim();
  })();

  async function api(metodo, url, corpo, cabecalhos = {}) {
    const r = await fetch(url.startsWith('http') ? url : API + url, {
      method: metodo,
      headers: { Authorization: `Bearer ${TOKEN}`, Accept: 'application/vnd.github+json', 'X-GitHub-Api-Version': '2022-11-28', 'User-Agent': 'chamados-release', ...cabecalhos },
      body: corpo,
    });
    const texto = await r.text();
    let json = null;
    try { json = texto ? JSON.parse(texto) : null; } catch { json = null; }
    if (!r.ok) falhar(`${metodo} ${url.split('?')[0]} respondeu ${r.status}: ${(json && json.message) || ''}`);
    return json;
  }

  const lista = await api('GET', `/repos/${REPO}/releases?per_page=100`);
  let release = (lista || []).find((x) => x.tag_name === tag);
  if (release && !release.draft) falhar(`a versão ${tag} já foi publicada`);
  if (!release) {
    release = await api('POST', `/repos/${REPO}/releases`, JSON.stringify({ tag_name: tag, target_commitish: head, name: `${NOME} ${versao}`, body: notas, draft: true, prerelease: false }), { 'Content-Type': 'application/json' });
  }

  const digestDe = (a) => (a && typeof a.digest === 'string' ? a.digest : '');

  /** Baixa um arquivo do rascunho: token só para a API, o link assinado sem token. */
  async function baixarDoRascunho(id) {
    const r = await fetch(`${API}/repos/${REPO}/releases/assets/${id}`, { redirect: 'manual', headers: { Authorization: `Bearer ${TOKEN}`, Accept: 'application/octet-stream', 'User-Agent': 'chamados-release' } });
    if (r.status === 200) return Buffer.from(await r.arrayBuffer());
    const local = r.headers.get('location') || '';
    if (!DESTINO.test(local)) falhar('download do rascunho com redirecionamento inesperado');
    const d = await fetch(local, { redirect: 'error', headers: { 'User-Agent': 'chamados-release' } });
    if (!d.ok) falhar(`download do rascunho respondeu ${d.status}`);
    return Buffer.from(await d.arrayBuffer());
  }
  async function enviar(nome, conteudo, tipo) {
    const esperado = `sha256:${createHash('sha256').update(conteudo).digest('hex')}`;
    const atual = (release.assets || []).find((a) => a.name === nome);
    if (atual) {
      if (atual.size === conteudo.length && digestDe(atual) === esperado) return;
      if (atual.size === conteudo.length && !digestDe(atual) && (await baixarDoRascunho(atual.id)).equals(conteudo)) return;
      falhar(`o rascunho ${tag} já tem ${nome} diferente do local; confira no GitHub antes de tentar de novo`);
    }
    const asset = await api('POST', `${UPLOADS}/repos/${REPO}/releases/${release.id}/assets?name=${encodeURIComponent(nome)}`, conteudo, { 'Content-Type': tipo, 'Content-Length': String(conteudo.length) });
    if (!asset || asset.name !== nome || asset.size !== conteudo.length) falhar(`envio de ${nome} não conferiu (nome ou tamanho)`);
    if (digestDe(asset) && digestDe(asset) !== esperado) falhar(`${nome} subiu com SHA-256 diferente; a versão ficou em rascunho`);
  }
  await enviar(nomeZip, zip, 'application/zip');
  await enviar(`${nomeZip}.sha256`, conteudoHash, 'text/plain');
  await enviar(`${nomeZip}.sig`, conteudoSig, 'text/plain');

  const conferida = await api('GET', `/repos/${REPO}/releases/${release.id}`);
  const locais = { [nomeZip]: zip, [`${nomeZip}.sha256`]: conteudoHash, [`${nomeZip}.sig`]: conteudoSig };
  for (const [nome, conteudo] of Object.entries(locais)) {
    const a = (conferida.assets || []).find((x) => x.name === nome && x.state === 'uploaded');
    if (!a) falhar(`falta ${nome} no rascunho; nada foi publicado`);
    if (a.size !== conteudo.length) falhar(`${nome} no rascunho com tamanho diferente; nada foi publicado`);
    const esperado = `sha256:${createHash('sha256').update(conteudo).digest('hex')}`;
    const igual = digestDe(a) ? digestDe(a) === esperado : (await baixarDoRascunho(a.id)).equals(conteudo);
    if (!igual) falhar(`${nome} no rascunho diferente do local; nada foi publicado`);
  }
  const publicada = await api('PATCH', `/repos/${REPO}/releases/${release.id}`, JSON.stringify({ draft: false, make_latest: 'true', tag_name: tag, target_commitish: head }), { 'Content-Type': 'application/json' });
  console.log(`release: publicada ${publicada.html_url}`);

  // 7. Conferência pública: o que os sites vão baixar, sem token. Até 3
  // tentativas com espera: logo depois de publicar a API pode demorar.
  let ultimoErro = null;
  for (let tentativa = 1; tentativa <= 3; tentativa++) {
    if (tentativa > 1) await new Promise((ok) => setTimeout(ok, 10000));
    try {
      await conferirPublica();
      console.log('release: conferida como os sites vão baixar (SHA-256 e assinatura)');
      return;
    } catch (erro) {
      ultimoErro = erro;
      console.warn(`release: conferência pública, tentativa ${tentativa} de 3: ${erro.message}`);
    }
  }
  falhar(`ATENÇÃO: a versão ${tag} foi publicada mas não passou na conferência pública (${ultimoErro.message}). Os sites recusam um pacote que não confere, então nada ruim é instalado. Confira no GitHub; se o pacote estiver errado, apague a versão ${tag} (a tag fica reservada) e publique uma versão maior.`);

  async function conferirPublica() {
    const resposta = await fetch(`${API}/repos/${REPO}/releases/tags/${tag}`, { headers: { Accept: 'application/vnd.github+json', 'User-Agent': 'chamados-release' } });
    if (!resposta.ok) throw new Error(`a API respondeu ${resposta.status}`);
    const publica = await resposta.json();
    const baixarPublico = async (nome) => {
      const url = `https://github.com/${REPO}/releases/download/${tag}/${nome}`;
      const a = (publica.assets || []).find((x) => x.name === nome);
      if (!a || a.browser_download_url !== url) throw new Error(`${nome} fora do endereço público esperado`);
      const r = await fetch(url, { redirect: 'manual', headers: { 'User-Agent': 'chamados-release' } });
      const destino = r.headers.get('location') || '';
      if (!DESTINO.test(destino)) throw new Error(`${nome} redireciona para host inesperado`);
      const d = await fetch(destino, { redirect: 'error', headers: { 'User-Agent': 'chamados-release' } });
      if (!d.ok) throw new Error(`${nome} respondeu ${d.status}`);
      return Buffer.from(await d.arrayBuffer());
    };
    const zipPublico = await baixarPublico(nomeZip);
    const hexPublico = createHash('sha256').update(zipPublico).digest('hex');
    const shaPublico = (await baixarPublico(`${nomeZip}.sha256`)).toString('utf8');
    const sigPublica = (await baixarPublico(`${nomeZip}.sig`)).toString('utf8').trim();
    if (hexPublico !== hex || shaPublico !== conteudoHash.toString('utf8')) throw new Error('SHA-256 público diferente do local');
    if (!verify(null, Buffer.from(mensagemAssinada(tag, nomeZip, hexPublico), 'utf8'), createPublicKey(chave), Buffer.from(sigPublica, 'hex'))) throw new Error('assinatura pública não confere');
  }
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
  principal().catch((erro) => falhar(erro && erro.message ? erro.message : String(erro)));
}
