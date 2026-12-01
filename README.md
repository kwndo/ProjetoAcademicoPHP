# Projeto Acadêmico PHP

Catálogo de produtos com autenticação e gerenciamento de usuários. O projeto usa PHP, PDO com MySQL ou MariaDB e Bootstrap.

## Funcionalidades atuais

- Cadastro de conta, login e logout.
- Gerenciamento de usuários pelo administrador. A listagem ordena os usuários pelo nome e exibe a data de criação.
- Cadastro, listagem, edição e exclusão de produtos da conta logada. O cadastro vincula o produto ao usuário da sessão por `usuario_id`.
- A listagem atual de produtos exibe `criado_em` e ordena pelo ID decrescente.

## Executar localmente

1. Tenha PHP com a extensão `pdo_mysql` habilitada, um servidor MySQL ou MariaDB e um servidor web com suporte a PHP.
2. Sirva a pasta interna [`ProjetoAcademicoPHP/`](ProjetoAcademicoPHP/) em `/sistema-catalogo/`. Por exemplo, no XAMPP, coloque uma cópia dessa pasta em `htdocs/sistema-catalogo`. Os redirecionamentos de autenticação e logout usam esse caminho.
3. Configure host, banco e credenciais em [`config/conexao.php`](ProjetoAcademicoPHP/config/conexao.php). O nome esperado do banco é `sistema_catalogo`.
4. No phpMyAdmin, crie e selecione o banco `sistema_catalogo`. Importe o arquivo [`sistema_catalogo.sql`](ProjetoAcademicoPHP/sistema_catalogo.sql), que cria as tabelas vazias, incluindo `produtos.usuario_id`.
5. Abra `http://localhost/sistema-catalogo/cadastro.php` e cadastre a conta que será usada para administração. O PHP salva o hash da senha e atribui o perfil inicial `usuario`.
6. No phpMyAdmin, abra a tabela `usuarios`, localize a conta pelo e-mail e altere o campo `perfil` para `admin`.
7. Abra `http://localhost/sistema-catalogo/login.php` e entre com a conta.

Para um banco que já contém dados, preserve os registros existentes. Se a tabela `produtos` ainda estiver sem `usuario_id`, adicione a coluna e associe cada produto ao criador correto antes de torná-la obrigatória.

| Tabela | Colunas usadas pelo PHP |
| --- | --- |
| `usuarios` | `id`, `nome`, `email`, `senha`, `perfil`, `criado_em` |
| `produtos` | `id`, `nome`, `descricao`, `preco`, `usuario_id`, `criado_em` |

No dump atual, `criado_em` é `TIMESTAMP` nas duas tabelas e recebe o horário da criação por padrão.

## Deploy no VPS

O catálogo é servido em `/sistema-catalogo/` por um Nginx que termina o HTTPS. A aplicação PHP e seu banco MariaDB rodam no projeto Docker Compose `catalogo-pi` em `/opt/catalogo-pi`. O Nginx encaminha a rota para `127.0.0.1:18081`. O banco fica na rede interna do Compose, sem porta publicada no host.

No ambiente do container PHP, `CATALOGO_DB_CONFIG` aponta para um arquivo PHP privado, fora da raiz web, que retorna as chaves `host`, `banco`, `usuario` e `senha`. A conta da aplicação tem permissões de leitura e escrita no banco do catálogo. O dump é carregado na inicialização de um volume novo do MariaDB.

### Promover uma conta a administrador

1. Peça à pessoa para criar a conta pelo site. O cadastro público atribui o perfil `usuario`.
2. Acesse o VPS por SSH e abra o MariaDB do catálogo. Informe a senha administrativa do banco quando o cliente pedir.

   ```bash
   cd /opt/catalogo-pi
   docker compose exec db mariadb -u root -p sistema_catalogo
   ```

3. Troque `pessoa@exemplo.com` pelo e-mail cadastrado e execute a promoção. A consulta seguinte confirma se a conta ficou com o perfil `admin`.

   ```sql
   UPDATE usuarios
   SET perfil = 'admin'
   WHERE email = 'pessoa@exemplo.com'
     AND perfil = 'usuario';

   SELECT id, nome, email, perfil
   FROM usuarios
   WHERE email = 'pessoa@exemplo.com';
   ```

4. Peça à pessoa para sair e entrar novamente no catálogo para carregar a nova permissão.

## Listagem por data de criação — proposta para a v1

Escopo baseado no rascunho do PRD de Thiago Ventura, de 30/11/2026.

- Registrar data e hora de criação de produtos e usuários em campos `DATETIME` preenchidos no cadastro. A interface deve exibir a data sem permitir sua edição.
- Exibir nome do produto, usuário criador e data e hora de criação. O administrador pode consultar os produtos de qualquer usuário, filtrar pelo criador e escolher entre mais antigos ou mais recentes primeiro. O seletor de usuários deve apresentar os nomes em ordem alfabética.
- Permitir que o administrador conceda uma permissão de acesso à nova listagem. O PHP deve verificar a permissão e o escopo dos dados a cada acesso, inclusive por URL direta. O escopo de usuários comuns com a permissão ainda precisa ser definido.
- Permitir que o administrador consulte pelo chat os produtos de um usuário em ordem de criação. A resposta deve usar os mesmos dados da tela. A existência e a integração do chat precisam ser confirmadas.
- Aproveitar o PHP e o banco SQL existentes. A estrutura da consulta deve permitir a inclusão de novos filtros.

### Critérios de aceite

- Para um usuário com 200 produtos, a consulta do administrador retorna todos os itens em ordem de criação, sem omissões ou duplicatas. Alternar a direção inverte a lista.
- O servidor bloqueia o acesso direto à nova listagem para usuários sem permissão. Usuários autorizados consultam somente os produtos do escopo aprovado.
- Para o mesmo usuário e a mesma ordem, a resposta do chat coincide com a listagem.

### Decisões em aberto

- Definir se a permissão dá acesso só aos próprios produtos ou também aos de outros usuários, e se também libera o chat.
- Verificar se os registros antigos já têm data e decidir como tratar os que estiverem sem data.
- Definir a ordem padrão e a necessidade de paginação.
- Validar os filtros por nome do produto e intervalo de datas, além dos índices por criador e data de criação sugeridos no PRD.

Estoque, CRM, histórico de ações, exportação CSV e painel com totais por usuário ficam fora da v1.
