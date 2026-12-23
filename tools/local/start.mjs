#!/usr/bin/env node
/**
 * Sobe o WordPress local da Chamados com o WordPress Playground CLI
 * (SQLite, sem Docker nem MySQL). Porte da Consulta Leve.
 *
 * Sessões usam tools/local/central.mjs, que chama este script no worktree
 * central. Este arquivo sozinho só serve para depurar a subida.
 *
 *   CHAMADOS_LOCAL_PORT  porta (padrão 9480, livre entre os projetos)
 *   CHAMADOS_CLI_DIR     pasta de um Playground CLI já instalado
 *   PLAYGROUND_CLI_VERSION    versão a instalar (padrão 3.1.57)
 *
 * Monta chamados/ em wp-content/plugins/chamados, instala o Forminator (ativo)
 * e o WooCommerce (desligado; ative para testar com loja) e roda a semente. debug.log em tools/local/.logs/.
 * Credencial gerada em tools/local/admin.local.json (ignorado pelo git),
 * aplicada ao usuário admin pelo blueprint e nunca impressa.
 */
import { spawn, spawnSync } from 'node:child_process';
import { existsSync, mkdirSync, writeFileSync } from 'node:fs';
import { randomBytes } from 'node:crypto';
import { createServer } from 'node:net';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const PORTA = Number(process.env.CHAMADOS_LOCAL_PORT || 9480);
const CLI_VERSAO = process.env.PLAYGROUND_CLI_VERSION || '3.1.57';
const aqui = dirname(fileURLToPath(import.meta.url));
const raiz = resolve(aqui, '..', '..');
const cliDir = process.env.CHAMADOS_CLI_DIR ? resolve(process.env.CHAMADOS_CLI_DIR) : resolve(aqui, '.cli');
const cliBin = resolve(cliDir, 'node_modules', '@wp-playground', 'cli', 'wp-playground.js');
const credencial = resolve(aqui, 'admin.local.json');
const logs = resolve(aqui, '.logs');
const npmCli = resolve(dirname(process.execPath), 'node_modules', 'npm', 'bin', 'npm-cli.js');

function portaLivre(porta) {
  return new Promise((ok) => {
    const s = createServer();
    s.once('error', () => ok(false));
    s.once('listening', () => s.close(() => ok(true)));
    s.listen(porta, '127.0.0.1');
  });
}

if (!(await portaLivre(PORTA))) {
  console.log(`[chamados-local] a porta ${PORTA} já está em uso. Não subi outro Playground; veja com: node tools/local/central.mjs status`);
  process.exit(0);
}

if (!existsSync(cliBin)) {
  mkdirSync(cliDir, { recursive: true });
  console.log(`[chamados-local] instalando @wp-playground/cli@${CLI_VERSAO} em ${cliDir} ...`);
  const [cmd, pre] = existsSync(npmCli) ? [process.execPath, [npmCli]] : ['npm', []];
  const r = spawnSync(cmd, [...pre, 'install', '--prefix', cliDir, '--ignore-scripts', '--no-audit', '--no-fund', '--loglevel=error', `@wp-playground/cli@${CLI_VERSAO}`], { stdio: 'inherit' });
  if (r.status !== 0 || !existsSync(cliBin)) {
    console.error('[chamados-local] falha ao instalar o Playground CLI.');
    process.exit(1);
  }
}

if (!existsSync(credencial)) {
  writeFileSync(credencial, `${JSON.stringify({ user: 'admin', password: randomBytes(18).toString('base64url'), email: 'admin@chamados.test' }, null, 2)}\n`, { mode: 0o600 });
  console.log('[chamados-local] credencial local gerada em tools/local/admin.local.json (não é impressa).');
}

mkdirSync(logs, { recursive: true });

// Caminhos relativos no --mount: o "C:" do Windows quebraria o separador ":".
const args = [
  cliBin,
  'server',
  `--port=${PORTA}`,
  '--php=8.3',
  '--wp=latest',
  '--workers=6', // Com 3 (padrão em 4 CPUs) o Playground trava em arquivo ocupado.
  '--mount=chamados:/wordpress/wp-content/plugins/chamados',
  '--mount=tools/local:/chamados-local',
  '--blueprint=tools/local/blueprint.json',
  `--site-url=http://127.0.0.1:${PORTA}`,
];

console.log(`[chamados-local] http://127.0.0.1:${PORTA}/  (wp-admin: /wp-admin/)`);
const filho = spawn(process.execPath, args, { cwd: raiz, stdio: 'inherit' });
const parar = () => filho.kill('SIGINT');
process.on('SIGINT', parar);
process.on('SIGTERM', parar);
filho.on('exit', (codigo) => process.exit(codigo ?? 0));
