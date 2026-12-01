# Moedas Horizonte / Gestor Moedas

Portal de **moedas de reconhecimento** para colaboradores de uma construtora. O colaborador ganha moedas por ações definidas pelo RH (aniversário, tempo de empresa, elogios) e perde por outras (advertências), e troca as moedas por produtos de uma loja interna.

> Sistema real, **em produção desde dezembro de 2026**. Neste repositório, a empresa e a marca são fictícias ("Construtora Horizonte"), e todos os dados são inventados.

| Painel | Público | Foco |
|---|---|---|
| **Moedas Horizonte** | Todos os colaboradores, inclusive pedreiros e carpinteiros no canteiro | Celular primeiro, linguagem simples, botões grandes |
| **Gestor Moedas** | RH e TI | Cadastros, lançamentos, loja, pedidos (kanban), orçamento, auditoria |

## Stack

- **PHP 8.2 · Laravel 12 · Livewire 3** (Alpine embutido) · **Tailwind CSS 4** (Vite)
- **MariaDB 10.11**: fila, sessões e cache no banco
- **PhpSpreadsheet** (importação e exportação `.xlsx`) · **Intervention Image** (fotos dos produtos)
- **411 testes** automatizados (PHPUnit), com `composer audit` e `npm audit` limpos

## Funcionalidades

**Colaborador:**
- Login por CPF.
- Saldo com extrato filtrável.
- Loja com reserva de moedas.
- Acompanhamento dos pedidos em palavras simples.
- Avisos internos e parceiros da empresa.

**Gestor:**
- **Colaboradores:** cadastro, ficha, inativação e marcação de admins com link de primeira senha por e-mail.
- **Importação de planilha** em segundo plano, com prévia, linhas recusadas e relatório. Há dois modos: novos colaboradores e migração de saldos de uma planilha antiga.
- **Valores:** ações de crédito e débito e faixas de tempo de empresa. Os **créditos automáticos** (boas-vindas, aniversário e tempo de empresa) rodam diariamente, com trava anual no banco.
- **Movimentações** individuais ou em lote, com prévia e confirmação. Erros se corrigem com **estorno**.
- **Pedidos em kanban:**
  - Aprovação limitada ao **orçamento mensal**, com preço congelado na hora do pedido.
  - Fluxo de entrega por fornecedor, com etapas editáveis, desfazer, comentários internos ou visíveis e cancelamento.
- **Loja e fornecedores:** fotos convertidas e redimensionadas no servidor.
- **Auditoria** somente leitura, **status do sistema** (Cron, backups, créditos) e **backups diários** baixáveis.

## Decisões técnicas que valem destacar

- **O saldo nunca é uma coluna.** É sempre a soma da tabela `movimentacoes`, que só aceita `INSERT`: um builder próprio bloqueia `update` e `delete` no ORM, e a auditoria segue a mesma regra. Correção é um estorno ligado ao lançamento original, com índice único para não estornar duas vezes.
- **Concorrência:** aprovação, reserva e lançamentos rodam em transação com bloqueio (`lockForUpdate`), conferindo de novo saldo e orçamento dentro da transação.
- **Idempotência dos créditos automáticos:** o índice único `(user_id, chave_automatica, ano_referencia)` garante que o Cron pode rodar duas vezes sem pagar em dobro.
- **Dinheiro em centavos inteiros** (`App\Support\Dinheiro`), nunca `float`.
- **Hospedagem sem SSH:** tudo o que é assíncrono roda a partir de **um único Cron** (`schedule:run` a cada minuto), incluindo a fila (`queue:work --stop-when-empty`). Não há Redis, supervisor nem websockets.
- **Linguagem simples testada:** um teste varre as telas do colaborador e falha se aparecer jargão como "débito", "estorno" ou "resgate".

## Segurança

O projeto segue uma lista de 69 itens ([docs/SEGURANCA.md](docs/SEGURANCA.md)). Os principais:

- **CSP com nonce por requisição** e cabeçalhos de segurança (HSTS, `X-Frame-Options`, `nosniff`, `Referrer-Policy`).
- **Login:** bloqueio por CPF (5 erros, 15 minutos) e por IP. A sessão do admin expira por inatividade.
- **Autorização** por Gate em todos os componentes do Gestor (trait `ExigeAdmin`), IDs `#[Locked]` no Livewire e middlewares persistentes nas requisições Livewire.
- **Dados pessoais:**
  - CPF mascarado em telas, exportações e auditoria.
  - Um *tap* do Monolog mascara CPFs e senhas antes de gravar o log.
- **Arquivos privados** (fotos, backups e planilhas) ficam fora da pasta pública e são servidos por rota autenticada.
- **Trava do banco de testes:** a suíte se recusa a rodar se o banco conectado não terminar em `_testing`.

## Documentação

- [docs/ESCOPO.md](docs/ESCOPO.md): regras de negócio e modelo de dados.
- [docs/SEGURANCA.md](docs/SEGURANCA.md): lista de verificação de segurança.
- [docs/DEPLOY.md](docs/DEPLOY.md): publicação em hospedagem cPanel sem SSH.

## Rodar localmente

Requisitos:
- PHP 8.2 ou mais novo, com `gd`, `exif`, `zip`, `intl`, `mbstring`, `pdo_mysql` e `fileinfo`.
- MariaDB ou MySQL.
- Composer 2 e Node.js 20 ou mais novo.

```bash
# Bancos
mysql -u root -e "CREATE DATABASE moedas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE DATABASE moedas_testing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed      # usuários fictícios (o seeder só roda em ambiente local)

php artisan serve --port=8010   # http://localhost:8010
npm run dev
php artisan schedule:work       # simula o Cron: fila, backup, créditos automáticos
```

### Contas de demonstração (criadas pelo seeder)

| Perfil | CPF | Senha |
|---|---|---|
| Admin | 675.719.294-23 | `MoedasAdmin2026` |
| Colaborador | 219.948.164-65 | `@21994816465` |
| Colaborador inativo | 398.353.703-03 | não entra |

São CPFs gerados para teste. A senha inicial do colaborador é `@` seguido do CPF. O admin nunca entra com essa senha padrão.

Para testar a importação, há planilhas fictícias em `tests/fixtures/`. Para criar um admin pelo terminal, rode `php artisan moedas:criar-admin`. No ambiente local, o link de primeira senha vai para `storage/logs/laravel.log`.

### Testes

```bash
php artisan test
```

Os testes rodam sempre no banco `moedas_testing`, forçado no `phpunit.xml` e conferido pela trava S-04.

## Autor

**João Victor da Silva** · [GitHub](https://github.com/joao007victor007-blip)
