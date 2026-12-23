# Contrato do Chamados

Fonte da verdade de nomes, dados, ganchos e regras. Mudou um deles, mude aqui no
mesmo PR. `tests/validate-chamados-contract.js` confere os pontos críticos.

## 1. Origem

Nasceu como módulo de suporte de uma loja e virou plugin próprio. O código não
cita nenhum site.

## 2. Arquivos

| Arquivo | Papel |
|---|---|
| `chamados.php` | Cabeçalho, constantes e carga |
| `includes/dados.php` | Tipos de post, regras, leitura, escrita, fotos, limite e privacidade |
| `includes/configuracoes.php` | Opções, campos do Forminator e tela |
| `includes/formulario.php` | Ligação com o Forminator e rotina |
| `includes/emails.php`, `emails-classe.php` | Fila, conteúdo e envio |
| `includes/pagina.php` | Página do cliente |
| `includes/painel.php` | Painel da equipe |
| `templates/emails/` | Modelos HTML e texto |
| `atualizacao/` | Atualização pelas versões assinadas do GitHub ([ATUALIZADOR.md](ATUALIZADOR.md), [RELEASE.md](RELEASE.md)) |

## 3. Dados

- Atendimento: post `chamados_chamado`, título = protocolo. Situações:
  `chamado-recebido`, `chamado-andamento`, `chamado-cliente`,
  `chamado-resolvido`. Metas: `_email`, `_nome`, `_pedido`, `_motivo`, `_prazo`,
  `_resolvido_em`, `_entry_id`, `_impressao`, `_email_falhou`.
- Mensagem: post `chamados_mensagem`, situação `private`, `post_parent` = atendimento.
  Metas: `_autor` (`cliente` ou `equipe`), `_fotos`, `_interna`.
- Os dois tipos são privados: sem URL, REST, busca, feed ou exportação. As
  permissões deles (`chamados_registro`) não pertencem a nenhum papel, então nem
  o XML-RPC abre.
- Foto do formulário: `_fotos` guarda o caminho do arquivo do Forminator (relativo
  a `uploads`) e o item da biblioteca, sem cópia. O nome ganha 128 bits sorteados
  (`wp_unique_filename`) e o item da biblioteca nasce `private`.
  Salvar as configurações torna `private` os itens antigos do mesmo formulário.
- Foto de resposta: em `uploads/chamados/`, com nome sorteado que nenhuma tela mostra.
- Nenhuma proteção depende de `.htaccess`. Até 5 fotos por mensagem, 10 MB cada;
  JPG, PNG, WebP, HEIC e HEIF.

## 4. Opções

| Opção | Conteúdo |
|---|---|
| `chamados_form_id` | Formulário do Forminator |
| `chamados_campos` | Mapa dado => campo |
| `chamados_pagina_id` | Página do formulário; 0 = página inicial |
| `chamados_equipe_email` | E-mail da equipe; vazio = e-mail do administrador |
| `chamados_dias` | Prazo em dias úteis, 1 a 5 (padrão 2) |
| `chamados_prefixo` | 2 a 4 letras (padrão `AT`) |
| `chamados_cor` | Cor dos botões |
| `chamados_desde` | Envios anteriores a esta data não viram atendimento |
| `chamados_falhas`, `chamados_envios_falhos`, `chamados_resumo`, `chamados_atualizador_auto_padrao` | Controle interno |

## 5. Regras

- Protocolo: `PREFIXO-AAMMDD-XXXX`, sorteado, sem 0, O, 1, I e L.
- Prazo: fim do enésimo dia útil, nunca além de 5 dias corridos (Decreto
  7.962/2013). Feriado não é considerado.
- O atendimento nasce depois de o Forminator gravar as respostas. Falha não
  derruba o envio: fica registrada, a equipe é avisada e a rotina tenta de novo.
- Envio igual, com as mesmas fotos, em 10 minutos devolve o mesmo protocolo. Uma
  trava do MySQL por e-mail faz envios simultâneos entrarem um de cada vez.
- Se o cliente escreve com o painel aberto, a resposta da equipe sai, mas o
  atendimento continua na fila e com prazo.
- O cliente reabre até 30 dias depois do encerramento; o link vale até 90.
- E-mail: três tentativas, com 10 e 20 minutos de espera; depois, alerta no painel.
- Nada é apagado pelo plugin, exceto as fotos de um atendimento anonimizado pela
  ferramenta de dados pessoais do WordPress e o registro incompleto quando a
  criação falha no meio.

## 6. Segurança

- Link com HMAC-SHA256 de protocolo e e-mail, com os salts do site. Nada secreto
  no banco. A chave sai do endereço no primeiro acesso e vai para o cookie
  `chamados_atendimento` (HttpOnly, SameSite=Lax, Secure em HTTPS).
- Página do cliente: sem cache, `noindex`, `Referrer-Policy: no-referrer`, nonce
  em todo envio. A resposta ao pedido de link é igual exista ou não o atendimento.
- Limites por IP em 15 minutos: 5 pedidos de link e 10 respostas. Por
  atendimento: 3 links por hora. Por e-mail digitado: 5 cópias por hora, e 20 por IP.
- A cópia ao cliente não repete texto, pedido ou motivo com endereço de site: o
  formulário aberto não vira meio de propaganda.
- Painel e configurações: capacidade de `chamados_capacidade()` e nonce em toda ação.

## 7. Ganchos

| Gancho | Uso |
|---|---|
| filtro `chamados_capacidade` | Permissão da equipe. Padrão `manage_woocommerce` com loja, `manage_options` sem |
| filtro `chamados_campos` | Mapa dado => campo |
| filtro `rastro_pagina_privada` | O plugin avisa o Rastro de que a página é privada |
| ação `chamados_rotina` | Rotina de hora em hora |
| ação `chamados_email` | Item da fila de e-mails |
| constante `CHAMADOS_ATUALIZAR_AUTO` | `false` desliga a atualização automática |

Dependências do Forminator (conferidas na 1.59.0):
`forminator_custom_form_submit_before_set_fields`,
`forminator_custom_form_thankyou_message`, `forminator_after_handle_form`,
`forminator_after_form_render`, `Forminator_API::get_entry()`,
`Forminator_API::get_form_fields()` e a tabela `frmt_form_entry`.
