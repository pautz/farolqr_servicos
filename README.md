# FarolQR Serviços

Aplicação PHP para divulgar serviços e registrar solicitações de contratação. Este guia descreve a publicação em hospedagem compartilhada da Hostinger.

> **Antes de publicar:** o código atualmente versionado contém credenciais expostas: `bits.php` mostra um valor de senha na tela de login e `index.php` contém uma senha SMTP. Considere essas credenciais comprometidas: troque a senha da caixa de e-mail e as credenciais do painel, remova os valores do código e configure segredos fora do repositório. Não publique o site antes de corrigir isso. O `index.php` também usa URLs do Codespace; substitua-as pelo domínio definitivo.

## Requisitos

- Domínio apontado para a hospedagem e SSL ativo.
- PHP 8.1 ou superior, com `mysqli` e `mysqlnd` habilitados.
- MySQL 8.0 ou superior (a página usa CTEs e funções de janela).
- Acesso ao hPanel, phpMyAdmin e ao Gerenciador de arquivos ou FTP/SFTP.

## 1. Criar o banco de dados

1. No hPanel, abra **Bancos de dados → Gerenciamento MySQL** e crie um banco e um usuário.
2. Associe o usuário ao banco com as permissões necessárias e guarde o nome completo do banco, do usuário, a senha e o host MySQL informados pelo hPanel. Em hospedagem compartilhada, o host nem sempre é `localhost`.
3. Antes de importar `create_tables.sql`, ajuste `CREATE DATABASE` e `USE` para o nome completo criado no hPanel. Se o usuário não puder criar bancos, remova a instrução `CREATE DATABASE` e importe o arquivo com o banco correto já selecionado no phpMyAdmin.
4. Importe o arquivo **uma única vez** pelo phpMyAdmin. Ele cria as tabelas e também insere dados de demonstração. O seed atual não é idempotente: importar o arquivo novamente duplica o serviço e a solicitação de exemplo. Remova ou substitua os dados de exemplo se não quiser mantê-los.

## 2. Preparar a configuração da aplicação

O `index.php` e o `bits.php` leem a conexão do banco destas variáveis de ambiente:

| Variável | Valor |
| --- | --- |
| `DB_HOST` | Host MySQL informado no hPanel |
| `DB_USER` | Usuário MySQL criado no hPanel |
| `DB_PASSWORD` | Senha desse usuário |
| `DB_NAME` | Nome completo do banco criado no hPanel |

Configure-as no ambiente PHP pelo mecanismo disponível no seu plano Hostinger. Não use os valores de desenvolvimento (`127.0.0.1`, `root`, senha vazia) como configuração de produção. O `create_tables.sql` também precisa apontar para o mesmo banco configurado em `DB_NAME`.

O painel `bits.php` exige ainda:

- `BITS_PASSWORD`: senha forte com pelo menos 16 caracteres.
- `BITS_AUTH_SECRET`: segredo aleatório com pelo menos 32 caracteres. Gere um novo, por exemplo com `openssl rand -hex 32`.

O código procura opcionalmente esses dois valores no arquivo `$HOME/.config/farolqr/bits-auth.env`. Se usar esse método, crie o arquivo fora da pasta pública do site, restrinja as permissões e use o formato `NOME=valor`, uma variável por linha. Confirme que o PHP da hospedagem tem acesso a esse caminho. Para as variáveis do banco e do SMTP, configure o ambiente do PHP; elas não são carregadas por esse arquivo atualmente.

**Não coloque senhas no Git, neste README, em HTML ou em arquivos acessíveis pela web.** Remover um segredo do último commit não o remove do histórico: troque qualquer credencial que já foi publicada.

## 3. Enviar os arquivos

1. Envie o conteúdo do projeto para `public_html` (ou para a pasta associada ao domínio), mantendo `index.php`, `bits.php`, `.htaccess` e `create_tables.sql` na raiz.
2. Ative o SSL no hPanel antes de testar. O `.htaccess` força HTTPS e usa `mod_rewrite`; mantenha esse arquivo na raiz.
3. Revise as URLs absolutas do Codespace em `index.php` e troque-as pelo domínio de produção. Prefira URLs relativas para links internos quando possível.
4. Este repositório não contém todas as pastas referenciadas pela página: verifique e envie também os arquivos necessários para `trabalhadores/`, `site3/cadastro_produto/`, `phpmailer/` e imagens como `logoc1.png` e `favico.ico`, ou remova/ajuste os links correspondentes. Sem os arquivos do PHPMailer, o pedido pode ser salvo, mas a notificação por e-mail não será enviada.
5. Configure o envio SMTP com os dados vigentes da sua conta Hostinger. No estado atual, os dados SMTP estão codificados diretamente em `index.php`; antes de publicar, altere o código para lê-los de configuração privada e não mantenha credenciais no arquivo versionado.

## 4. Testar a instalação

1. Acesse `https://seu-dominio/`. Se houver erro de conexão, confira as quatro variáveis `DB_*`, o host MySQL e se o SQL foi importado no mesmo banco.
2. Confirme que o serviço de demonstração aparece e que as imagens carregam.
3. Envie uma solicitação usando um telefone de teste e confira se ela aparece no banco e no painel `https://seu-dominio/bits.php`.
4. No painel, altere o status de uma solicitação e confirme que a atualização foi salva.
5. Verifique o recebimento do e-mail e teste as rotas amigáveis definidas em `.htaccess`. Rotas de barco e sitemap dependem de arquivos que não estão neste repositório; publique-os ou ajuste as regras.
6. Confira no navegador que não há erros de página, recursos ausentes ou conteúdo apontando para o Codespace.

## Observações

- A página principal usa tabelas `barcos`, `imagens_barco`, `demonstracao_interesse`, `reservas_barcos` e `reservas_pendentes`.
- Faça backup do banco antes de importar novamente ou alterar dados.
- Para investigar falhas, consulte os logs de erros PHP disponíveis no hPanel; não habilite a exibição pública de erros em produção.
