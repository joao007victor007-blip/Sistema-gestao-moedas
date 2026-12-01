# Segurança — Moedas Horizonte / Gestor Moedas

Lista de verificação obrigatória. Cada item tem um código (S-NN) e a fase do desenvolvimento (00 a 07) em que ficou pronto. Na fase final, todos foram conferidos de novo, um por um.

Formato: **S-NN** (fase) — regra.

## Ambiente e configuração

- **S-01** (00) — `.env` fora do Git; `.env.example` sem nenhum valor secreto.
- **S-02** (00) — `APP_DEBUG=false` e `APP_ENV=production` em produção; páginas de erro próprias (403, 404, 419, 429, 500) sem detalhes técnicos.
- **S-03** (00) — `composer.json` com `config.platform.php` = `8.2.0`.
- **S-04** (00) — `phpunit.xml` forçando o banco `moedas_testing`, e trava no `AppServiceProvider` que aborta os testes em banco cujo nome não termina em `_testing`.
- **S-05** (00) — Fuso `America/Sao_Paulo` no `config/app.php`; banco gravando em horário local consistente.
- **S-06** (00) — Nenhum dado real (CPF, nome, nascimento) em seeders, fixtures ou testes.
- **S-07** (07) — `APP_KEY` gerado no servidor e guardado só no gerenciador de senhas.
- **S-08** (07) — Permissões em produção: pastas 755, arquivos 644, `.env` 600.

## Cabeçalhos e transporte

- **S-09** (00) — HTTPS forçado no `.htaccess` e `SESSION_SECURE_COOKIE=true` em produção.
- **S-10** (00) — Middleware com cabeçalhos: `Strict-Transport-Security`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` restritivo.
- **S-11** (00) — `Content-Security-Policy` compatível com Livewire/Vite, sem `unsafe-eval`; scripts e estilos só do próprio domínio.
  - **Exceção aprovada pelo responsável em 26/11/2026:** `'unsafe-eval'` permitido em `script-src`. Nenhuma versão do Livewire (3.8.12 ou 4.4.10, conferidas) traz build compatível com CSP: o Alpine embutido avalia as expressões com `new Function()`. Mantidos: scripts inline só com nonce por requisição (sem `'unsafe-inline'` em `script-src`, coberto por teste), scripts e estilos só do próprio domínio, `object-src 'none'`, `frame-ancestors 'none'`, `base-uri` e `form-action` `'self'`. Estilos inline permitidos (`style-src 'unsafe-inline'`) porque o Alpine e o Livewire aplicam estilos inline. Reavaliar se o Livewire lançar um modo compatível com CSP.
- **S-12** (07) — `Options -Indexes` e bloqueio do acesso pelo domínio principal (acessar a pasta do subdomínio pelo domínio principal → 403).
- **S-13** (00) — Cookies de sessão `HttpOnly` e `SameSite=Lax`.

## Autenticação

- **S-14** (01) — Login aceita CPF com ou sem pontuação; normaliza para 11 dígitos antes de qualquer consulta.
- **S-15** (01) — Senhas sempre com hash (bcrypt/argon padrão do Laravel), inclusive a @CPF. Nunca gravar a senha em texto.
- **S-16** (01) — Mensagem de erro única: "CPF ou senha incorretos". Mesmo tempo de resposta para CPF existente e inexistente.
- **S-17** (01) — Bloqueio de 15 minutos após 5 erros no mesmo CPF (RateLimiter por CPF) e limite de 20 tentativas por minuto por IP.
- **S-18** (01) — Falhas de login e bloqueios registrados na auditoria (CPF mascarado, IP).
- **S-19** (01) — Para admins, a senha @CPF é recusada mesmo se o hash bater; o admin só entra com a senha própria.
- **S-20** (01) — Senha de admin: mínimo 12 caracteres, com letras e números, verificada contra senhas vazadas (`Password::uncompromised()`) quando houver internet.
- **S-21** (01) — Link de primeira senha do admin: token de uso único, validade de 7 dias, invalidado ao ser usado ou reenviado. Nenhuma senha enviada por e-mail.
- **S-22** (01) — Regeneração do ID de sessão no login e invalidação no logout.
- **S-23** (01) — "Manter conectado" com duração de 30 dias; sem a opção, cookie de sessão expira ao fechar o navegador.
- **S-24** (01) — Sessão do admin expira após 30 minutos sem uso (middleware de inatividade).
- **S-25** (01) — Usuário inativo não entra e tem as sessões e o token "lembrar" invalidados na inativação.
- **S-26** (01) — Troca de senha pelo colaborador exige a senha atual; após trocar, outras sessões são encerradas.
- **S-27** (02) — "Voltar senha para @CPF" só para não admins, registrado na auditoria e encerrando as sessões da pessoa.

## Autorização

- **S-28** (01) — Rotas do Gestor Moedas protegidas por middleware `admin` + `ativo`; rotas do Moedas Horizonte por `auth` + `ativo`.
- **S-29** (01) — Toda ação Livewire confere permissão no servidor (policies/gates), nunca só escondendo botões.
- **S-30** (01) — Colaborador só acessa os próprios dados: extrato, pedidos, avisos. IDs de outro usuário retornam 404.
- **S-31** (03) — Admin não movimenta nem estorna o próprio saldo (bloqueio no serviço, não só na tela).
- **S-32** (05) — Admin não aprova, reprova, avança etapa nem comenta no próprio resgate (bloqueio no serviço).
- **S-33** (02) — Ninguém retira o próprio perfil de admin; o sistema mantém pelo menos 1 admin ativo.
- **S-34** (01) — Propriedades públicas do Livewire que guardam IDs sensíveis marcadas com `#[Locked]`.

## Integridade de saldo e orçamento

- **S-35** (02) — Tabela `movimentacoes` sem UPDATE e DELETE pelo sistema (model bloqueia `update`/`delete`; teste cobre).
- **S-36** (02) — Saldo sempre calculado pela soma; nenhuma coluna de saldo editável.
- **S-37** (02) — Índice único (user_id, chave_automatica, ano_referencia) impede crédito automático duplicado.
- **S-38** (03) — Índice único em `estorno_de_id`: uma movimentação só é estornada uma vez.
- **S-39** (05) — Criação de pedido em transação com `lockForUpdate` no usuário: impede dois pedidos simultâneos e reserva acima do disponível.
- **S-40** (05) — Aprovação em transação com `lockForUpdate` no orçamento do mês: impede estouro por aprovações simultâneas.
- **S-41** (05) — Mudanças de status só pelas transições permitidas (pendente → aprovado/reprovado/cancelado; aprovado → entregue/cancelado; entregue → aprovado só pelo "Desfazer" da última etapa, decisão de 28/11/2026). Transição inválida lança exceção.
- **S-42** (05) — Preço em moedas e valor real congelados no pedido; alterar o produto não altera pedidos.
- **S-43** (05) — Estoque decrementado com bloqueio; nunca negativo.
- **S-44** (03) — Valores de movimentação: inteiros, maiores que zero no formulário, máximo de 100.000 por movimentação (proteção contra digitação errada).

## Validação de entrada e arquivos

- **S-45** (02) — CPF validado pelos dígitos verificadores em cadastro, edição e importação.
- **S-46** (02) — Importação: só .xlsx, até 5 MB e 2.000 linhas; leitura com PhpSpreadsheet em modo somente dados (sem fórmulas executadas, sem macros).
- **S-47** (02) — Importação: arquivo guardado só durante a prévia, em pasta privada, e apagado após confirmar ou cancelar (e por limpeza diária após 24 h).
- **S-48** (02) — Exportações .xlsx: células que começam com `=`, `+`, `-`, `@` são escapadas (proteção contra injeção de fórmula).
- **S-49** (04) — Fotos: só JPEG, PNG ou WebP, até 5 MB, validadas pelo conteúdo (MIME real), reprocessadas para JPEG (remove metadados e scripts embutidos), nome aleatório.
- **S-50** (04) — Fotos servidas por rota autenticada a partir de `storage/app/private`, nunca de pasta pública com listagem.
- **S-51** (00) — Toda saída escapada pelo Blade (`{{ }}`); `{!! !!}` proibido com dado de usuário.
- **S-52** (00) — Proteção CSRF ativa em todos os formulários (padrão do Laravel/Livewire).
- **S-53** (03) — Textos livres (motivo, observação, comentário) com limite de tamanho (500 caracteres) e sem HTML.

## LGPD e privacidade

- **S-54** (02) — CPF mascarado em listas, buscas, exportações, auditoria e avisos; completo só na ficha do colaborador para admins.
- **S-55** (02) — Celular e data de nascimento visíveis só para admins; o colaborador vê os próprios dados em "Minha conta" (sem editar).
- **S-56** (06) — O colaborador nunca vê dados de outros colaboradores (nem nome) em nenhuma tela.
- **S-57** (06) — Notas internas dos resgates nunca chegam ao painel do colaborador (teste cobre).
- **S-58** (07) — Logs do Laravel sem CPF completo, senhas ou dados de nascimento.
- **S-59** (07) — Exportações registradas na auditoria com o filtro usado e a quantidade de linhas.

## Auditoria

- **S-60** (01) — Tabela `auditoria` só recebe INSERT; o model bloqueia `update`/`delete`.
- **S-61** (01) — Cada registro guarda autor (ou Sistema), ação, entidade, antes/depois, IP, user agent e data/hora.
- **S-62** (07) — Tela de auditoria somente leitura, com filtros e exportação.

## Disponibilidade e backup

- **S-63** (07) — Backup diário às 03:00 (banco + fotos) em `storage/app/private/backups`, retenção de 30 dias, baixável só por admin e com registro na auditoria.
- **S-64** (07) — Teste de restauração do backup em banco local antes de publicar.
- **S-65** (03) — Comando de créditos automáticos idempotente: rodar duas vezes no mesmo dia não paga duas vezes; recupera até 7 dias de atraso.
- **S-66** (07) — Fila processada por Cron (`queue:work --stop-when-empty`), sem processo permanente.
- **S-67** (07) — Página de status para o admin com a última execução do Cron, dos créditos automáticos e do backup.

## Dependências

- **S-68** (07) — `composer audit` e `npm audit` sem vulnerabilidades altas ou críticas antes do deploy.
- **S-69** (07) — Pacote de produção montado a partir de uma tag do Git, com `composer install --no-dev --optimize-autoloader` e `npm run build`; sem `node_modules`, testes ou `.git` no zip.
