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
4. Crie e selecione o banco `sistema_catalogo` e importe o dump [`sistema_catalogo.sql`](sistema_catalogo.sql), na raiz do repositório.
5. Em um banco local recém-importado, com a tabela `produtos` vazia, adicione a coluna `usuario_id` esperada pelo código.

   ```sql
   ALTER TABLE produtos ADD COLUMN usuario_id INT NOT NULL;
   ```

   Se o banco já tiver produtos, identifique o criador de cada registro antes de tornar a coluna obrigatória.
6. Na raiz do repositório, execute `php ProjetoAcademicoPHP/criar_usuario_inicial.php`. O script cadastra `admin@catalogo.local` com a senha definida no próprio arquivo. Como o padrão do dump é `usuario`, atribua o perfil de administrador à conta inicial.

   ```sql
   UPDATE usuarios SET perfil = 'admin' WHERE email = 'admin@catalogo.local';
   ```

7. Abra `http://localhost/sistema-catalogo/login.php` e entre com a conta criada.

| Tabela | Colunas usadas pelo PHP |
| --- | --- |
| `usuarios` | `id`, `nome`, `email`, `senha`, `perfil`, `criado_em` |
| `produtos` | `id`, `nome`, `descricao`, `preco`, `usuario_id`, `criado_em` |

No dump atual, `criado_em` é `TIMESTAMP` nas duas tabelas e recebe o horário da criação por padrão. O cadastro público envia `0` como perfil, enquanto o dump espera `admin` ou `usuario`. Em modo SQL estrito, essa divergência pode impedir o cadastro público.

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
