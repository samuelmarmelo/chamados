# Segurança

## Como relatar uma falha

Não abra issue pública. Use **Security, Report a vulnerability** neste
repositório (relato privado). Diga a versão, o passo a passo e o impacto.

## Versões com correção

Só a última versão publicada recebe correção.

## O que o plugin promete

- Atendimento e mensagem fora de qualquer tela pública, da REST e do XML-RPC.
- Página do cliente aberta só por link assinado (HMAC-SHA256), sem cache e sem
  indexação. Limite de tentativas por IP, por atendimento e por e-mail.
- Painel: permissão e nonce em toda ação; saída escapada.
- Fotos com nome sorteado (128 bits) e privadas na biblioteca de mídia, sem
  depender de `.htaccess`. Quem recebe o endereço direto do arquivo consegue abrir.
- Nenhuma chamada externa além do atualizador, que lê o GitHub sem token e sem o
  endereço do site.

## Cadeia de entrega

- Cada versão tem zip, `.sha256` e assinatura Ed25519 (`.sig`). O plugin só instala
  o que confere com `chamados/atualizacao/chaves.php`.
- A chave privada fica fora do repositório e de pasta sincronizada.
- A atualização automática espera 48 h depois da publicação.
- O CI tem permissão só de leitura e ações fixadas por commit.
