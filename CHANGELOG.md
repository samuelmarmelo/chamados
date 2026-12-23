# Mudanças

## [1.1.1] - 2026-12-23

- Arquivos do pacote idênticos aos do repositório: na 1.1.0 só o fim de linha era
  outro. Nada muda no uso.

## [1.1.0] - 2026-12-23

- Atualização automática pelas versões públicas do GitHub, com tamanho, SHA-256 e
  assinatura Ed25519 conferidos antes de instalar. Sem token e sem enviar o
  endereço do site.
- A cópia ao cliente não repete endereço de site digitado no formulário, e há
  limite de cópias por IP.
- Quem está na 1.0.x envia este zip à mão uma vez; depois as atualizações chegam
  sozinhas.

## [1.0.1] - 2026-12-22

- A foto do formulário não é mais copiada: o atendimento aponta para a do Forminator.
- Proteção das fotos sem depender de `.htaccess`, igual em Apache e nginx: nome
  sorteado desde o envio e item privado na biblioteca de mídia.

## [1.0.0] - 2026-12-22

- Primeira versão.
- Tela Suporte → Configurações, com ligação automática dos campos do Forminator.
- Funciona sem WooCommerce: e-mails por `wp_mail()` e fila no WP-Cron.
