# Deploy — hospedagem cPanel sem SSH

O sistema roda numa hospedagem compartilhada com cPanel, **sem acesso SSH**. O modelo:

- O sistema fica **fora da pasta pública** (ex.: `~/moedas-app`).
- Só o conteúdo de `public/` vai para a pasta do subdomínio (ex.: `~/public_html/moedas.exemplo.com.br`).
- Os comandos `artisan` rodam por **tarefas Cron pontuais**: criar a tarefa, esperar 1 minuto, conferir o log e excluir a tarefa.
- Um único **Cron permanente** (`schedule:run`) cuida de tudo o que é automático.

Nos exemplos, `USUARIO` é o usuário do cPanel e `/usr/local/bin/ea-php82` é o PHP 8.2 do servidor. Troque os dois pelos valores reais.

> Senhas e o `APP_KEY` ficam só no gerenciador de senhas. O `.env` nunca vai para o Git nem para conversas.

## 1. Montar o pacote (na máquina de desenvolvimento)

```powershell
git status                       # precisa estar limpo
php artisan test                 # verde
git tag v1.0.0
git clone --branch v1.0.0 . ..\_build-moedas
cd ..\_build-moedas
composer install --no-dev --optimize-autoloader
npm ci
npm run build
Remove-Item -Recurse -Force node_modules, tests, .git, phpunit.xml
# No Windows, use o tar.exe: o Compress-Archive do PowerShell 5.1 grava os caminhos
# com "\", e a extração no Linux fica errada.
& "$env:SystemRoot\System32\tar.exe" -a -c -f ..\moedas-app-v1.0.0.zip -C . .
```

O zip **não pode ter** `.env`, `node_modules`, `tests` nem `.git`. Ele **precisa ter** `vendor`, `public/build` e `public/.htaccess`.

## 2. Preparar o servidor (uma vez)

1. **Subdomínio** com raiz própria (sem "Compartilhar raiz do documento") e HTTPS pelo AutoSSL.
2. **PHP 8.2 só no subdomínio**, com as extensões `gd`, `exif`, `zip`, `fileinfo`, `intl`, `mbstring` e `pdo_mysql`.
3. **Banco MySQL** e usuário com todos os privilégios nesse banco.
4. **Conta de e-mail** para os envios: link de primeira senha e aviso de novo pedido.

## 3. Primeira publicação

1. Enviar o zip para `~/moedas-app` e extrair.
2. Copiar o conteúdo de `moedas-app/public`, inclusive o `.htaccess` oculto, para a pasta do subdomínio.
3. No `index.php` do subdomínio, trocar os **três** caminhos `__DIR__.'/../...'` por `__DIR__.'/../../moedas-app/...'`: `storage/framework/maintenance.php`, `vendor/autoload.php` e `bootstrap/app.php`.
4. No **`.htaccess`** do subdomínio, acrescentar no topo:
   ```apache
   Options -Indexes
   RewriteEngine On
   # Só pelo subdomínio (bloqueia o acesso pela pasta do domínio principal)
   RewriteCond %{HTTP_HOST} !^moedas\.exemplo\.com\.br$ [NC]
   RewriteRule ^ - [F]
   RewriteCond %{HTTPS} !=on
   RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
   ```
5. Criar o **`.env`** a partir do `.env.example`, com estes valores:
   - `APP_ENV=production`, `APP_DEBUG=false` e `APP_URL` com `https://`.
   - `LOG_LEVEL=error`.
   - `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true` e `SESSION_EXPIRE_ON_CLOSE=true`.
   - `QUEUE_CONNECTION=database` e `CACHE_STORE=database`.
   - Para o e-mail: `MAIL_MAILER=smtp`, `MAIL_SCHEME=smtps` e `MAIL_PORT=465`.
6. **Permissões** (Cron pontual): pastas 755, arquivos 644 e `.env` 600.
   ```
   find ~/moedas-app -type d -exec chmod 755 {} + ; find ~/moedas-app -type f -exec chmod 644 {} + ; chmod 600 ~/moedas-app/.env
   ```
7. **Chave, migrations e cache** (Cron pontual):
   ```
   cd /home/USUARIO/moedas-app && /usr/local/bin/ea-php82 artisan key:generate --force >> storage/logs/deploy.log 2>&1 && /usr/local/bin/ea-php82 artisan migrate --force >> storage/logs/deploy.log 2>&1 && /usr/local/bin/ea-php82 artisan optimize >> storage/logs/deploy.log 2>&1
   ```
   As próprias migrations criam os dados iniciais: as ações do sistema e os interruptores dos créditos automáticos. O seeder é só de desenvolvimento e se recusa a rodar em produção.
8. **Cron permanente** (o único que fica):
   ```
   * * * * * cd /home/USUARIO/moedas-app && /usr/local/bin/ea-php82 artisan schedule:run >> /dev/null 2>&1
   ```
   Ele dispara (ver `routes/console.php`):

   | Rotina | Quando |
   |---|---|
   | Registro do Cron para a página de status | A cada minuto |
   | Fila (`queue:work --stop-when-empty`) | A cada minuto |
   | Limpeza de importações abandonadas | 02:30 |
   | Backup | 03:00 |
   | Créditos automáticos | 06:00 |

9. **Primeiro admin** (Cron pontual, datas em dd/mm/aaaa). Exclua a tarefa logo depois, porque ela contém o CPF:
   ```
   cd /home/USUARIO/moedas-app && /usr/local/bin/ea-php82 artisan moedas:criar-admin --nome="Nome" --cpf=CPF --email=EMAIL --nascimento=DD/MM/AAAA --admissao=DD/MM/AAAA >> storage/logs/deploy.log 2>&1
   ```
   O link de primeira senha chega por e-mail em até 1 minuto, assim que a fila roda.
10. **Conferências:** `curl -I https://moedas.exemplo.com.br` deve trazer os cabeçalhos de segurança. O acesso pela pasta do subdomínio no domínio principal deve responder 403.

## 4. Atualizações e como desfazer

1. Montar o pacote da nova tag e extrair em `~/moedas-app-novo`.
2. Copiar o `.env` e **mover** `storage/app/private` (fotos e backups) para a pasta nova.
3. Ajustar as permissões.
4. Renomear `moedas-app` para `moedas-app-anterior` e `moedas-app-novo` para `moedas-app`.
5. Se `public/` mudou, copiar de novo para o subdomínio, mantendo o `index.php` e o `.htaccess` ajustados.
6. Cron pontual com `migrate --force` e `optimize`.
7. Para desfazer, basta voltar os nomes das pastas.

## 5. Backup

Os backups ficam em **Gestor → Auditoria → Backups**. Cada zip tem o `banco.sql` e as fotos dos produtos. Para restaurar:
1. Criar um banco vazio.
2. Importar o `banco.sql`.
3. Copiar as fotos para `storage/app/private/produtos`.

O teste `BackupRestauracaoTest` confere a restauração a cada execução da suíte.
