# Chamados

Plugin de WordPress que transforma cada envio de um formulário do Forminator em
atendimento: protocolo, conversa com fotos, prazo, e-mails, página do cliente e
painel da equipe. Funciona com ou sem WooCommerce.

## O que faz

- **Cliente envia o formulário** e vê o protocolo na hora (`AT-261222-7K4Q`),
  com a data limite da resposta. Recebe uma cópia por e-mail, com link.
- **Página do cliente** no mesmo endereço do formulário, com `?atendimento=1`:
  conversa, fotos, resposta e reabertura. Sem senha e sem conta.
- **Painel da equipe** no menu Suporte: filas, busca, resposta, nota interna,
  situação, reenvio do link e falhas de e-mail.
- **E-mails** em fila, com três tentativas. Com o WooCommerce, aparecem em
  WooCommerce → Configurações → E-mails. Sem ele, saem por `wp_mail()`.
- **Rotina de hora em hora**: envio gravado sem atendimento ganha o seu, e a
  equipe recebe de manhã o resumo do que vence.

## Instalar num projeto

Precisa de WordPress 6.4+, PHP 7.4+ e Forminator. WooCommerce é opcional.

1. Baixe `chamados-vX.Y.Z.zip` da
   [última versão](https://github.com/samuelmarmelo/chamados/releases/latest) e
   envie em Plugins → Adicionar plugin → Enviar plugin.
2. Publique no Forminator um formulário com campo de e-mail e coloque-o numa
   página.
3. Em **Suporte → Configurações**, escolha o formulário e salve. Os campos são
   ligados sozinhos pelo tipo e pelo rótulo; confira e ajuste.
4. Escolha a página do formulário, o e-mail da equipe, o prazo, as letras do
   protocolo e a cor dos botões.
5. Faça um envio de teste e responda pelo painel.

O site precisa enviar e-mail de verdade (SMTP) e ter o WP-Cron rodando.

## Atenção

- Um formulário só pode alimentar um sistema de chamados.
- O formulário é público e responde ao e-mail digitado. Ligue o captcha do
  Forminator; o plugin já limita a 5 cópias por hora para o mesmo e-mail.
- As fotos não dependem de `.htaccess`, então nada muda no nginx: o nome é
  sorteado (ninguém adivinha o endereço) e, na biblioteca de mídia, elas são
  privadas. Quem recebe o endereço direto, como no aviso por e-mail do próprio
  Forminator, consegue abrir. Salvar as configurações também torna privadas as
  fotos que o formulário já tinha recebido; o nome dos arquivos antigos não muda.
- A foto do formulário existe uma vez só, no Forminator. Excluir o envio por lá,
  ou deixar a retenção de envios apagar, remove a foto do atendimento.
- Atrás de proxy (Cloudflare), configure o servidor para entregar o IP real em
  `REMOTE_ADDR`; o limite de tentativas depende dele.
- Desativar ou excluir o plugin não apaga atendimento, foto nem configuração.

## Atualizações

O plugin se atualiza sozinho pelas versões publicadas neste repositório, como
qualquer plugin da tela Plugins. Antes de instalar, confere tamanho, SHA-256 e
assinatura Ed25519; se algo não bate, nada é instalado. A atualização automática
espera 48 h depois da publicação; o botão "Atualizar agora" não espera. Para
desligar: link na tela Plugins ou `define( 'CHAMADOS_ATUALIZAR_AUTO', false );`.
Detalhes em [docs/ATUALIZADOR.md](docs/ATUALIZADOR.md).

Até a 1.0.1 o plugin não se atualizava: envie o zip da versão nova uma vez.

## Desenvolver

```bash
node tests/run.js                                    # suíte sem WordPress
node tools/local/central.mjs subir --quem minha-sessao   # WordPress local, porta 9480
```

O fluxo completo num WordPress real, com e sem WooCommerce, roda no GitHub
Actions (`e2e`). Regras e ganchos: [docs/CONTRATO.md](docs/CONTRATO.md).

Licença GPL-2.0-or-later.
