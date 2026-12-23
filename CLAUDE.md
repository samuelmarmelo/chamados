# Chamados: regras para quem mexe no repositório

- Fonte da verdade: `docs/CONTRATO.md`. Mudou nome, dado, gancho ou regra, mude
  o contrato no mesmo PR.
- Uma branch por frente, commit por assunto (Conventional Commits em
  português). Nada direto na `main`.
- Prefixo `chamados_` / `CHAMADOS_`, text domain `chamados`. Textos em português
  do Brasil com acentos corretos; sem travessão longo.
- O plugin serve a qualquer site: nenhum ID, nome, cor ou endereço de projeto no código.
- Precisa funcionar com e sem WooCommerce.
- Soft delete: nunca apagar atendimento, mensagem, foto ou opção.
- Escrita: capacidade (ou chave do cliente) + nonce. Saída escapada.
- Só PHP do WordPress, HTML, CSS e JS puro. Sem biblioteca, pacote externo, CDN,
  build ou TypeScript no plugin. O `playwright-core` é só do teste no CI, em
  versão fixa, e não entra no zip.
- Antes de commitar: `node tests/run.js` verde. O job `e2e` do GitHub Actions
  cobre o fluxo num WordPress real.
- WordPress local: um só Playground central
  (`node tools/local/central.mjs subir --quem <sessão>`, porta 9480). Encerre com
  `parar` ao terminar.
- Release: `node tools/release.mjs`, só da `main` limpa (`docs/RELEASE.md`). A chave
  de assinatura fica fora do repositório.
- Repositório público: segredo, nome ou dado de cliente nunca entram aqui, nem em
  commit, PR ou issue.
