# Escopo — Moedas Horizonte / Gestor Moedas

Escopo aprovado pela TI e pelo RH da empresa (fictícia: Construtora Horizonte) em 26/11/2026. Sistema em produção desde dezembro de 2026.

---

## 1. Visão geral

Os colaboradores ganham e perdem moedas por ações definidas pelo RH e as trocam por produtos de uma loja interna.

| Item | Definição |
|---|---|
| Endereço | Subdomínio próprio, acessível fora da empresa, responsivo, pensado primeiro para celular |
| Nome para os colaboradores | **Moedas Horizonte** |
| Nome do painel administrativo | **Gestor Moedas** |
| Login | CPF. O sistema leva cada perfil ao seu painel |
| Administradores | 6 (5 do RH + 1 da TI). Todos também são colaboradores e têm moedas |
| Colaboradores | Todos os ativos da planilha do RH |

**Perfis.** O colaborador vê apenas o Moedas Horizonte. O admin entra no Gestor Moedas e tem o botão "Meu painel", que abre o Moedas Horizonte com as próprias moedas. É a mesma conta (mesmo CPF).

---

## 2. Regras de negócio

### 2.1 Saldo funciona como extrato

- O saldo é a soma das movimentações. Não existe coluna de saldo editável.
- Nenhuma movimentação é apagada ou editada. Um erro se corrige com um **estorno**: uma movimentação de valor oposto, ligada à original (`estorno_de_id`). Uma movimentação só pode ser estornada uma vez.
- Cada movimentação guarda o valor da época. Alterar a tabela de valores ou o preço de um produto não muda o passado.
- Números por colaborador:
  - **Acumulado:** soma de todas as entradas (valores positivos), sem contar estornos de saídas.
  - **Usado:** soma de todas as saídas (valores negativos, em módulo), sem contar estornos de entradas.
  - **Atual:** soma de tudo.
  - **Reservado:** soma do preço em moedas dos pedidos abertos e ainda não aprovados.
  - **Disponível para trocar:** atual − reservado.
  - Estornos: um estorno é exibido no histórico junto da movimentação original, e o par não entra no acumulado nem no usado.
- Não há teto de moedas.
- O saldo **pode ficar negativo** (por exemplo, após uma advertência). Com o disponível menor que o preço, a pessoa não consegue trocar moedas.
- As moedas **não expiram**. A tabela de movimentações já nasce com a coluna `expira_em` (nula), para uma regra de validade futura.

### 2.2 Entrada no sistema

- Todo colaborador cadastrado (manualmente ou pela importação de **novos colaboradores**) recebe as moedas da ação **Boas-vindas** (valor inicial: 50).
- Exceção (decisão de 27/11/2026): na **migração da planilha antiga** (seção 6), quem já tinha moedas entra com o saldo informado e **não recebe** Boas-vindas nem Aniversário, porque esses créditos já estão no saldo trazido.
- Se o aniversário de nascimento do ano corrente já passou na data do cadastro (o dia do cadastro conta como passado), recebe também a ação **Aniversário** (valor inicial: 20) na hora.
- Se o aniversário ainda não chegou, recebe no dia do aniversário, pelo crédito automático.
- Os créditos de cadastro e o automático usam a mesma trava anual (2.3): o mesmo aniversário nunca é pago duas vezes.

### 2.3 Créditos automáticos

- Rodam todos os dias às 06:00 (comando agendado).
  - **Aniversário:** quem faz aniversário de nascimento no dia.
  - **Tempo de empresa:** quem completa ano de admissão no dia, com o valor da faixa de anos de casa (2.4).
- Cada tipo de crédito acontece **no máximo uma vez por ano** por pessoa. Isso é garantido por um índice único no banco (`user_id`, `chave_automatica`, `ano_referencia`), não só por código.
- Nascidos em 29/02 (ou admitidos em 29/02) recebem em 28/02 nos anos não bissextos.
- Inativos não recebem.
- Se o comando deixar de rodar em algum dia (servidor fora do ar), na execução seguinte ele paga os créditos atrasados dos últimos 7 dias, sempre respeitando a trava anual.
- Datas anteriores à entrada da pessoa no sistema (data do cadastro ou da importação) nunca são pagas pelo comando: o que aconteceu antes já está no saldo importado ou foi pago no cadastro.
- Cada automação pode ser ligada ou desligada pelo admin na tela Valores.
- Tudo é registrado na auditoria com o autor "Sistema" e gera um aviso no painel do colaborador.
- O interruptor do Aniversário desligado também impede o crédito de Aniversário no cadastro e na importação (decisão de 27/11/2026).
- Tempo de empresa no ano da admissão: não há crédito (0 anos completos).

### 2.4 Tabela de valores

- Cada ação tem nome, tipo (crédito ou débito), valor em moedas (sempre positivo; o tipo define o sinal) e situação (ativa ou inativa). Exemplos: Aniversário = +20, Advertência verbal = −15.
- O valor pode ser alterado a qualquer momento e vale dali em diante. A alteração vai para a auditoria (valor anterior e novo).
- Ações do sistema (chaves `boas_vindas`, `aniversario`, `tempo_empresa`) não podem ser excluídas nem inativadas; só o valor muda. "Tempo de empresa" usa a tabela de faixas abaixo, e não um valor único.
- Uma ação já usada em movimentações não pode ser excluída, só inativada.
- **Faixas de Tempo de empresa:** tabela própria e editável, no formato "a partir de N anos = X moedas" (por exemplo: 1 ano, 2 anos, 5 anos, 10 anos ou mais). No dia do aniversário de admissão, o sistema paga o valor da maior faixa com N ≤ anos completos. Sem faixa aplicável, nada é pago. Os valores são cadastrados pelo RH.

### 2.5 Movimentações manuais

- O admin escolhe uma ação ativa da tabela (o valor e o sinal aparecem na tela antes de confirmar) ou **"Outro motivo"**, informando tipo, valor e motivo, todos obrigatórios. Observação opcional em qualquer caso.
- Pode ser para um colaborador ou **em lote** (vários selecionados, um setor inteiro ou todos os ativos), com prévia de quem vai receber antes de confirmar. As movimentações do lote compartilham um `lote_id`.
- Um admin **não movimenta o próprio saldo**. No lote, o próprio admin é retirado automaticamente, com aviso na prévia.
- Movimentações só para colaboradores ativos.
- Estorno: a partir do histórico, com motivo obrigatório. Também não vale para o próprio saldo.

### 2.6 Resgates (trocas de moedas)

1. **Pedido.** O colaborador escolhe um produto ativo na loja. O sistema confere:
   - disponível ≥ preço em moedas;
   - nenhum outro pedido aberto (pendente);
   - o limite de 1 resgate a cada 3 meses;
   - estoque, se o produto controla estoque.
   Passando, o pedido é criado como **pendente** e o preço fica **reservado**. Se controla estoque, uma unidade fica reservada.
2. **Limite de 3 meses.** Conta a partir da data de **aprovação** do último resgate aprovado (incluindo os entregues). Resgates reprovados ou cancelados (antes da aprovação ou por desligamento) não contam. Exemplo: aprovado em 10/01, pode pedir de novo a partir de 10/04. Fim de mês: aprovado em 30/11 → livre a partir de 28/02 ou 29/02 (sem pular de mês). A loja mostra ao colaborador a partir de quando ele pode pedir.
3. **Fila.** Os pedidos pendentes ficam numa fila ordenada pela data e hora do pedido.
4. **Orçamento.** O orçamento é mensal, em R$, e é consumido **na aprovação** pelo **valor real** congelado no pedido. O mês consumido é o mês da data de aprovação. O que sobra no mês **não passa** para o seguinte. Mês sem orçamento cadastrado = orçamento zero.
5. **Fila flexível.** A situação "Aguardando orçamento" é calculada na hora: é um pedido pendente cujo valor real não cabe no disponível do orçamento do mês atual. Um pedido mais novo que caiba pode ser aprovado antes de um mais antigo que não cabe. A tela sugere o mais antigo que cabe. Na virada do mês, os pedidos voltam a ser avaliados com o novo orçamento, sem precisar de nenhuma ação.
6. **Aprovação.** Só se couber no orçamento do mês (conferido dentro de transação com bloqueio). O preço em moedas vira uma movimentação de débito definitiva, o valor real entra no consumo do mês, e o resgate recebe as etapas do modelo de fluxo do fornecedor. O colaborador recebe um aviso.
7. **Reprovação.** Motivo obrigatório, visível ao colaborador. A reserva é liberada (o preço volta ao disponível) e o estoque reservado volta.
8. **Cancelamento pelo colaborador.** Permitido enquanto o pedido estiver pendente. A reserva e o estoque voltam.
9. **Entrega.** O resgate aprovado passa pelas etapas do fornecedor, em ordem. Todo fluxo tem a etapa **"Entregue ao colaborador"**, que pode estar em qualquer posição (decisão de 28/11/2026). Por exemplo, num voucher a entrega vem antes da emissão da nota.
   - Ao concluir "Entregue ao colaborador", o colaborador é avisado e passa a ver o pedido como **Entregue**.
   - **Todas as etapas são internas do RH** (decisão do RH em 01/12/2026). O colaborador não vê o fluxo do fornecedor nem recebe aviso de etapa. Ele acompanha só a situação: Esperando o RH → Aprovado pelo RH → Entregue (ou Não aprovado, com o motivo, ou Cancelado).
   - O pedido é **encerrado** quando a última etapa é concluída. Até lá, fica em "Em entrega" no kanban, com o selo "Já entregue ao colaborador".
   - Só naquele resgate, o admin pode incluir uma etapa (antes da entrega, se ela ainda não aconteceu; senão, no fim), renomear ou pular uma etapa não concluída. "Entregue ao colaborador" não pode ser renomeada nem pulada, e a última etapa não pode ser pulada.
   - Cada etapa concluída guarda quem concluiu e quando.
   - **Desfazer:** a última etapa concluída (ou pulada) pode ser desfeita para corrigir um engano, com registro na auditoria. Se for a de entrega, o pedido volta a "Aprovado: o RH está providenciando"; se o pedido estava encerrado, volta para em entrega.
9a. **Cancelamento de pedido aprovado** (decisão de 28/11/2026). Serve, por exemplo, para quando o colaborador desistiu. Só vale **antes** da entrega ao colaborador.
   - O admin informa o motivo (o colaborador vê) e se a compra já foi feita.
   - As moedas voltam (estorno do débito).
   - Compra não feita: o valor real deixa de contar no orçamento do mês da aprovação e o estoque volta. Compra feita: continua contando.
   - Cancelado não conta no limite de 3 meses: o colaborador pode pedir de novo na hora.
   - Depois da entrega não há cancelamento. Se precisar devolver moedas, o caminho é um lançamento de "Outro motivo".
10. **Comentários.** Em qualquer momento, o admin pode comentar no resgate, ligado ou não a uma etapa. Cada comentário é **visível ao colaborador** (padrão) ou **nota interna** (só admins).
11. **Conflito de interesse.** Um admin não aprova, reprova, cancela, avança ou desfaz etapas nem comenta no próprio resgate.
12. **Preço congelado.** O pedido guarda o preço em moedas e o valor real do momento do pedido.

### 2.7 Inativação (desligamento)

- Ninguém é excluído: o colaborador desligado é **inativado** (com data e motivo).
- O login é bloqueado, as sessões abertas são encerradas e o saldo fica **congelado** (não zera).
- **Todos os pedidos em aberto são cancelados**, inclusive os aprovados e ainda em entrega:
  - Pedido pendente: a reserva é liberada.
  - Pedido aprovado e ainda não entregue ao colaborador (etapa "Entregue ao colaborador" não concluída): é feito o estorno do débito (as moedas voltam ao saldo congelado). O admin informa se a compra chegou a ser feita. Se **não** foi feita, o valor real deixa de contar no orçamento do mês da aprovação. Se foi feita, continua contando.
  - O estoque reservado ou baixado volta quando a compra não foi feita.
- Pedidos já entregues ao colaborador não mudam, mesmo que ainda falte uma etapa interna (como a nota fiscal), que o RH conclui normalmente.
- O histórico é mantido. Na recontratação, o admin reativa o cadastro (atualizando a data de admissão, se for o caso), o login volta a funcionar e o saldo volta a valer. A reativação não paga Boas-vindas de novo.

---

## 3. Acesso e login

| Perfil | Login | Senha |
|---|---|---|
| Colaborador | CPF, aceito com ou sem pontos e traço | `@` + os 11 números do CPF (exemplo: `@12345678909`). Pode trocar no perfil se quiser, nunca é obrigado |
| Admin | CPF | Senha própria e forte (mínimo 12 caracteres, com letras e números), definida pelo link de primeiro acesso enviado ao e-mail corporativo (validade de 7 dias). O @CPF **nunca** é aceito para quem é admin |

- O colaborador não precisa de e-mail. O admin precisa de e-mail corporativo.
- **Proteções:**
  - Bloqueio de 15 minutos após 5 senhas erradas no mesmo CPF; limite de 20 tentativas por minuto por IP. Tudo na auditoria.
  - Mensagem de erro sempre igual ("CPF ou senha incorretos"), sem revelar se o CPF existe.
  - "Me mantenha conectado" (30 dias; nome da opção definido em 27/11/2026). Não vale para admins (S-24). Sem a opção, a sessão termina ao fechar o navegador.
  - Sessão do admin expira após 30 minutos sem uso.
  - Todo resgate passa pela aprovação do RH e é entregue em mãos.
  - O colaborador vê cada pedido feito em seu nome e pode cancelar os pendentes.
  - Botão "Voltar a senha para @CPF" no Gestor Moedas, para quem trocou e esqueceu (não vale para admins: para eles, reenviar o link).
- Depois do login: admin → Gestor Moedas; colaborador → Moedas Horizonte. O admin alterna pelo botão "Meu painel" / "Gestor Moedas".
- Admin inativado perde o acesso aos dois painéis.
- Marcar ou desmarcar alguém como admin é feito por outro admin, e ninguém retira o próprio perfil de admin. Precisa sempre haver pelo menos 1 admin ativo.

---

## 4. Painel administrativo (Gestor Moedas)

São 13 telas (a tela Parceiros entrou em 30/11/2026). As listas de dados têm filtros e exportação para .xlsx (com CPF mascarado).

| Tela | O que faz |
|---|---|
| Dashboard | Cards: resgates em processo (contagem por coluna do kanban), orçamento do mês (total, usado e disponível em R$), aniversariantes do mês (nascimento e tempo de empresa, com o dia) e colaboradores ativos |
| Colaboradores | Lista, cadastro, edição, inativar e reativar, marcar como admin, voltar senha para @CPF, reenviar link de admin. CPF mascarado na lista |
| Importação | Envio da planilha .xlsx com prévia e relatório de erros antes de gravar (seção 6) |
| Cargos e setores | Listas usadas no cadastro e nos filtros. Item em uso não pode ser excluído |
| Valores | Tabela de ações; faixas de Tempo de empresa; liga e desliga os créditos automáticos |
| Movimentações | Um colaborador (a busca mostra nome, CPF mascarado e **cargo**, a pedido do RH em 01/12/2026; ao escolher, mostra nome, cargo, setor, CPF mascarado e saldo) ou lote; ação ou "Outro motivo"; prévia com o valor antes de confirmar |
| Saldos | Todos os colaboradores com acumulado, usado, reservado, atual e disponível. Clicar abre o histórico completo da pessoa, com filtros por período, tipo (entrada ou saída), ação e autor, e o botão de estorno |
| Resgates (kanban) | Colunas: Pendentes, Aguardando orçamento, Em entrega, Entregues, Reprovados e cancelados. Card: colaborador, produto, preço em moedas, valor real, data do pedido, posição na fila, etapa atual com barra de progresso e indicação "cabe / não cabe no orçamento". Ações: aprovar, reprovar com motivo, concluir etapa, incluir, renomear ou pular etapa, comentar. Topo: orçamento disponível do mês |
| Loja | Produtos: nome, descrição curta, foto, fornecedor, valor real (R$), valor em moedas, estoque (opcional) e situação |
| Fornecedores | Nome, contato (nome, telefone, e-mail, opcionais) e o **modelo de fluxo** de entrega: etapas em ordem, sempre com a etapa obrigatória "Entregue ao colaborador" em qualquer posição. Exemplos: Solicitado ao fornecedor → Encaminhado ao financeiro → Entregue ao colaborador; Solicitação do voucher → Entregue ao colaborador → Emissão da nota. Mudar o modelo não altera resgates já aprovados |
| Parceiros | Cadastro dos parceiros (convênios e benefícios), **só informativo**, sem ligação com moedas: nome, frase curta do benefício e informações da parceria (opcional). Ativar, inativar, editar e excluir, com auditoria. Os ativos aparecem para os colaboradores |
| Orçamento | Valor em R$ para cada mês do ano, com o usado e o disponível de cada mês e o total do ano. Navegação por ano |
| Auditoria | Tudo o que foi feito no Gestor Moedas e pelo sistema: quem, o quê, data e hora, IP, valor anterior e novo. Somente leitura, com filtros |

As colunas do kanban são fixas porque cada fornecedor tem etapas diferentes. A etapa de entrega aparece dentro do card.

---

## 5. Painel do colaborador (Moedas Horizonte)

Três telas, com o menu fixo no rodapé do celular (e no topo no computador): **Início**, **Loja** e **Meus pedidos** (o menu "Trocar moedas" passou a se chamar "Loja" em 27/11/2026). Mais o sino de avisos e o menu "Minha conta" (trocar senha opcional e sair).

| Tela | O que mostra |
|---|---|
| Início | Saldo atual bem grande, com o reservado e o disponível logo abaixo. Avisos novos em destaque. Card **"Nossos parceiros"** com os 3 parceiros cadastrados mais recentemente (nome e frase curta) e o botão "Ver todos os parceiros". Extrato com entradas em verde "+" e saídas em vermelho "−", data e motivo, filtrado por **duas caixas de seleção lado a lado**, Período (este mês, últimos 3 meses, últimos 12 meses, tudo) e Mostrar (entradas e saídas, só entradas, só saídas), com o resumo "Neste período: +X · −Y" (decisão de 30/11/2026) |
| Nossos parceiros | Todos os parceiros ativos. Tocar no parceiro abre as informações da parceria. Acesso pelo card do Início (não entra no menu do rodapé) |
| Loja | Produtos ativos com foto grande, nome e preço em moedas. Produto que a pessoa não pode pedir aparece com o motivo em linguagem simples ("Faltam 30 moedas", "Você pode pedir de novo a partir de 15/03", "Você já tem um pedido esperando o RH", "Esgotado"). Antes de enviar, tela de confirmação com o saldo antes e depois |
| Meus pedidos | Cada pedido com a situação em palavras simples e um andamento só com os marcos: Pedido enviado → Esperando o RH / Aprovado pelo RH → Entregue (ou Não aprovado). **Sem as etapas do fornecedor** (decisão do RH em 01/12/2026). Comentários visíveis do RH e o motivo se não foi aprovado. Botão "Cancelar pedido" enquanto estiver pendente |

**Avisos dentro do painel** (o colaborador não recebe e-mail): moedas recebidas ou descontadas, pedido aprovado, reprovado, mudou de etapa, entregue ou cancelado, novo comentário visível. Contador no sino com os não lidos; abrir a lista marca como lidos.

### Glossário do painel do colaborador

| Termo interno | O que o colaborador lê |
|---|---|
| Resgate / solicitar resgate | Loja / Pedir |
| Resgates em processo | Meus pedidos |
| Pendente | Esperando o RH |
| Aguardando orçamento | Esperando o RH (o colaborador não vê a questão do orçamento) |
| Aprovado / em entrega | Aprovado: o RH está providenciando |
| Entregue | Entregue |
| Reprovado | Não aprovado |
| Cancelado | Cancelado |
| Crédito / débito | Você ganhou / Foi descontado |
| Saldo reservado | Separado para seu pedido |

**Estilo:** letra base de 18 px no celular, botões grandes (mínimo de 48 px de altura), ícones junto do texto, contraste alto, nenhuma informação só por cor (sempre "+" e "−" também). Cores e logo da marca.

---

## 6. Importação inicial

**Colunas da planilha .xlsx:** nome completo, data de nascimento, data de admissão, cargo, celular, CPF e setor; na migração, também **saldo** (opcional). O sistema reconhece os cabeçalhos sem diferenciar maiúsculas, acentos ou ordem.

**Dois tipos de importação** (decisão de 27/11/2026), escolhidos na tela antes do envio:

| Tipo | Para quem | Saldo | Créditos de entrada |
|---|---|---|---|
| **Migração da planilha antiga** | Quem já tem moedas na planilha usada hoje | Coluna "Saldo": número inteiro, pode ser negativo, vazio = 0. Vira uma única linha "Saldo importado" no extrato (saldo zero não gera linha; no máximo uma por pessoa) | Não recebe Boas-vindas nem Aniversário |
| **Novos colaboradores** | Contratados depois que o sistema entrou no ar | Não usa a coluna Saldo (se vier preenchida, o arquivo é recusado) | Boas-vindas e, se já passou, Aniversário |

No dia da migração, a planilha antiga deve ser congelada: o que for lançado nela depois não entra no sistema. Saldo importado errado se corrige com estorno da linha "Saldo importado" e um lançamento de "Outro motivo".

1. O RH remove os desligados da planilha antes de enviar.
2. O sistema lê a planilha e mostra a prévia, separando o que está pronto do que tem erro.
3. São recusadas as linhas com: CPF inválido, CPF repetido na planilha, CPF que já existe no sistema, data inválida ou no futuro, admissão antes do nascimento, ou campo obrigatório vazio (celular é opcional). Cada recusa vem com o motivo e o número da linha.
4. Cargos e setores novos aparecem na prévia e são criados juntos.
5. Ao confirmar, cada colaborador é criado com login (CPF) e senha @CPF; em "Novos colaboradores", também Boas-vindas e, se o aniversário do ano já passou, Aniversário (seção 2.2); na migração, o saldo informado. Tudo em uma transação por linha; uma linha com problema não derruba as outras. O processamento roda em segundo plano (fila), em lotes de 100 linhas.
6. Relatório final com quantos foram criados e as recusas, que pode ser baixado em .xlsx.
7. As linhas recusadas podem ser corrigidas e enviadas de novo: quem já entrou é recusado como "CPF já cadastrado", sem duplicar.
8. Formatos aceitos: datas como data do Excel ou texto `dd/mm/aaaa`; CPF com ou sem pontuação, inclusive como número (zeros à esquerda perdidos são recompostos até 11 dígitos); celular é salvo só com números.
9. Limite: arquivo de até 5 MB e 2.000 linhas.

A planilha real nunca vai para o repositório. O desenvolvimento usa `tests/fixtures/importacao-ficticia.xlsx` (novos) e `tests/fixtures/migracao-ficticia.xlsx` (migração).

---

## 7. Segurança, LGPD, auditoria e backup

- **Dados pessoais:** nome, CPF, data de nascimento, data de admissão, cargo, setor e celular. Entram no inventário LGPD da empresa (dados de RH) e no Aviso ao Colaborador.
- **CPF mascarado** (`***.456.789-**`) em todas as telas, listas, exportações e na auditoria. Completo só na ficha do colaborador, para admins.
- **Exportações** só para admins; cada uma é registrada na auditoria.
- **Auditoria** somente leitura: login, falhas de login, bloqueios, cadastros, edições, inativações, alterações de valores e faixas, movimentações, estornos, pedidos, aprovações, reprovações, cancelamentos, etapas, comentários, orçamento, produtos, fornecedores, importações, exportações e ações automáticas.
- **Backup** diário às 03:00 do banco e das fotos dos produtos, com retenção de 30 dias, baixável pelo admin.
- **Retenção:** movimentações e resgates ficam enquanto o colaborador existir no sistema. Prazos após a inativação e da auditoria: a definir com o Jurídico (por enquanto, nada é apagado automaticamente).
- Detalhes em `docs/SEGURANCA.md`.

---

## 8. Técnico

| Item | Definição |
|---|---|
| Stack | PHP 8.2 + Laravel 12 + Livewire 3 + Tailwind; MariaDB; fila e sessão no banco; PhpSpreadsheet |
| Bancos locais | `moedas` e `moedas_testing` |
| Produção | Hospedagem compartilhada com cPanel, sem SSH: sistema fora da pasta pública e só `public/` exposta no subdomínio (ver `DEPLOY.md`) |
| E-mail | SMTP da empresa (porta 465, `MAIL_SCHEME=smtps`). Usado só para admins: link de primeira senha e aviso de novo pedido |
| Cron | `schedule:run` a cada minuto. Agendados: `moedas:creditos-automaticos` às 06:00, `moedas:backup` às 03:00, `queue:work --stop-when-empty` a cada minuto |
| Fotos dos produtos | `storage/app/private/produtos`, servidas por rota autenticada, convertidas para JPEG de até 1200 px e 500 KB |

### 8.1 Modelo de dados (referência)

| Tabela | Campos principais |
|---|---|
| `users` | nome, cpf (11 dígitos, único), data_nascimento, data_admissao, cargo_id, setor_id, celular, email (nulo para colaborador), is_admin, ativo, inativado_em, motivo_inativacao, password, senha_padrao (bool) |
| `cargos`, `setores` | nome (único) |
| `acoes` | nome, tipo (credito/debito), valor, chave_sistema (nula ou boas_vindas/aniversario/tempo_empresa), ativa |
| `faixas_tempo_empresa` | anos_minimos (único), valor |
| `configuracoes` | chave, valor (automações ligadas/desligadas) |
| `movimentacoes` | user_id, valor (inteiro com sinal), origem (acao/outro_motivo/resgate/estorno/sistema), acao_id, descricao, observacao, autor_id (nulo = Sistema), lote_id, resgate_id, estorno_de_id (único), chave_automatica, ano_referencia, expira_em (nulo), created_at. Índice único (user_id, chave_automatica, ano_referencia) |
| `fornecedores` | nome, contato_nome, telefone, email, ativo |
| `fornecedor_etapas` | fornecedor_id, ordem, nome |
| `produtos` | nome, descricao, fornecedor_id, valor_real, valor_moedas, foto, controla_estoque, estoque, ativo |
| `orcamentos` | ano, mes, valor; único (ano, mes) |
| `resgates` | user_id, produto_id, preco_moedas, valor_real, status (pendente/aprovado/entregue/reprovado/cancelado), solicitado_em, aprovado_em, aprovado_por, orcamento_ano, orcamento_mes, reprovado_em, reprovado_por, motivo_reprovacao, cancelado_em, cancelado_por, motivo_cancelamento, compra_realizada (nulo/bool), entregue_em |
| `resgate_etapas` | resgate_id, ordem, nome, concluida_em, concluida_por, pulada |
| `resgate_comentarios` | resgate_id, resgate_etapa_id (nulo), autor_id, texto, interno |
| `avisos` | user_id, tipo, texto, link, lido_em |
| `auditoria` | user_id (nulo = Sistema), acao, entidade, entidade_id, antes (json), depois (json), ip, user_agent, created_at |

- "Aguardando orçamento" não é um status gravado: é um pendente que não cabe no disponível do mês atual.
- Consumo do orçamento de um mês = soma de `valor_real` dos resgates com `orcamento_ano/mes` daquele mês e status aprovado ou entregue, mais os cancelados com `compra_realizada = true`.

---

## 9. Fora do escopo (fase futura)

- Validade das moedas (o banco já fica preparado).
- Avisos por WhatsApp ou SMS.
- E-mail para colaboradores.
- Integração com o ERP ou com a folha de pagamento.
- Aplicativo instalável na loja de apps.
- Relatórios gerenciais além do dashboard e das exportações.

## 10. Pendências conhecidas

- Faixas e valores de Tempo de empresa (cadastrados no sistema pelo RH).
- Prazos de retenção com o Jurídico e inclusão no inventário LGPD.
- Listas iniciais de ações, orçamento de 2026 e 2027, fornecedores com etapas e produtos com fotos.
