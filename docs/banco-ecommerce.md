# Banco de dados do e-commerce

## Migracoes e ordem de execucao

`database/migracoes/001_ecommerce.sql` parte da estrutura do dump `portal_csf`
de 07/12/2026, MySQL 8.0.46. A `002_catalogo_ecommerce.sql` adiciona imagens e
carrega os produtos demonstrativos. A `003_estrutura_catalogo.sql` cria as
categorias, subcategorias e fornecedores, associa os produtos e define quais
ficam disponiveis na loja. A `004_fluxos_checkout.sql` adiciona os limites de
idade dos planos e os dados de dependentes e entrega do pedido. A
`005_catalogo_designer.sql` adiciona classes e atualiza o catalogo com o
material do designer. A `006_nome_homenagens.sql` renomeia a subcategoria
de servicos recorrentes para Homenagens, sem alterar suas regras. Os scripts nao criam um banco vazio e nao devem ser
executados sobre `nano/bd.sql`: esse arquivo antigo nao representa a estrutura
atual.

A `007_colunas_vitrine.sql` configura a quantidade de produtos por linha em
telas grandes por subcategoria. Ela mantem quatro colunas para planos, define
quatro para coroas e duas para as demais subcategorias existentes. Os valores
permitidos sao 2, 3 e 4; em telas menores a vitrine continua responsiva.

Antes de executar:

1. Faca um backup e teste uma copia isolada do banco, sem dados reais.
2. Confira se a estrutura de destino corresponde ao dump de referencia e se
   os nomes adicionados pela migracao ainda nao existem.
3. Execute as migracoes pendentes uma unica vez e em ordem. A 005 depende de
   001 a 004, e a 006 e a 007 vem em seguida. Antes da 005,
   confira os nomes e dados dos produtos existentes: ela atualiza os produtos
   do catalogo inicial pelos nomes e substitui as duas coroas antigas.
4. Confira login, contratos, financeiro, dependentes, clube e checkout simulado.

Importe o arquivo preservando a codificacao UTF-8, especialmente os nomes e
descricoes com caracteres acentuados. No Windows, uma forma e executar no
Prompt de Comando:

```cmd
"C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe" --default-character-set=utf8mb4 -u SEU_USUARIO -p portal_csf < "C:\caminho\002_catalogo_ecommerce.sql"
"C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe" --default-character-set=utf8mb4 -u SEU_USUARIO -p portal_csf < "C:\caminho\003_estrutura_catalogo.sql"
"C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe" --default-character-set=utf8mb4 -u SEU_USUARIO -p portal_csf < "C:\caminho\004_fluxos_checkout.sql"
"C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe" --default-character-set=utf8mb4 -u SEU_USUARIO -p portal_csf < "C:\caminho\005_catalogo_designer.sql"
"C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe" --default-character-set=utf8mb4 -u SEU_USUARIO -p portal_csf < "C:\caminho\006_nome_homenagens.sql"
"C:\Program Files\MySQL\MySQL Server 8.0\bin\mysql.exe" --default-character-set=utf8mb4 -u SEU_USUARIO -p portal_csf < "C:\caminho\007_colunas_vitrine.sql"
```

Evite enviar o arquivo por `Get-Content | mysql`, pois o PowerShell pode
converter os caracteres antes de o cliente MySQL ler o SQL.

O MySQL confirma comandos DDL implicitamente: uma falha pode deixar a migracao
parcialmente aplicada. Nao a execute novamente sem primeiro verificar o estado
do banco e planejar a recuperacao a partir do backup.

O dump recebido inclui dados pessoais e financeiros. Ele nao foi copiado para
o repositorio; use apenas dados ficticios nos testes e proteja os backups.

## Estrutura e limites

- `adm_clientes`: clientes existentes recebem `possui_login = 1`; novos registros
  recebem `0` por padrao e podem ter `senha_hash` nula. O primeiro acesso
  importado pelo login continua criando uma conta com `possui_login = 1`.
  Contas de compradores sem login nao podem autenticar; sua futura ativacao
  exige fluxo proprio de verificacao de identidade.
- `aceita_contato_comercial` e `data_preferencia_comercial` registram a
  preferencia quando obtida. `NULL` significa nao informada, nao consentimento.
- `produtos` substitui `vitrine_produtos`; as chaves estrangeiras existentes sao
  preservadas. `exibir_loja = 0` impede que produtos criados pela sincronizacao
  do portal, inclusive os com preco zero, aparecam automaticamente na loja.
  `tipo_produto` e `modalidade_cobranca` permanecem para compatibilidade com o
  portal. A loja e o checkout usam a subcategoria e a modalidade da categoria,
  e exigem que produto, subcategoria e categoria estejam ativos. Um produto
  sem subcategoria nao pode aparecer nem ser comprado, mesmo se marcado para
  exibicao; sua classificacao deve ser revisada antes de publica-lo.
  Na vitrine, planos e demais produtos aparecem em secoes separadas, com
  selecao por subcategoria. Apenas subcategorias com produtos disponiveis sao
  exibidas; a ordem segue os campos `ordem` da categoria e da subcategoria.
  Dentro de cada subcategoria de planos, os produtos sao ordenados por preco.
- `categorias_produtos` contem as tres categorias fixas: `planos`,
  `recorrentes` e `unicos`. As duas primeiras definem cobranca recorrente
  mensal; `unicos` define cobranca unica. Administradores nao devem criar
  categorias novas pelo cadastro de produtos.
- `subcategorias_produtos` classifica os tipos e guarda requisitos do fluxo:
  `plano_familiar` e `assistencia_funeral` exigem de 1 a 9 dependentes;
  `coroa_flores` exige entrega, antecedencia minima de 180 minutos e fornecedor;
  `urna`, `ossuario`, `urna_cineraria`, `lapide` e `servico_recorrente`
  completam as subcategorias dos itens demonstrativos atuais.
- `fornecedores` guarda os contatos e `subcategorias_fornecedores` liga os
  fornecedores as subcategorias. O escopo aprovado para coroas e global: todos
  os fornecedores associados a `coroa_flores` podem receber qualquer pedido
  dessa subcategoria. Nenhum contato real e inserido pela migracao.
- `003_estrutura_catalogo.sql` associa os produtos existentes pela coluna
  `tipo_produto`. Produtos sincronizados pelo iVertex com um tipo desconhecido
  ou criados posteriormente pela sincronizacao podem permanecer sem
  subcategoria e continuam fora da loja ate serem classificados e publicados.
- `classes_produtos` organiza opcionalmente produtos dentro de uma subcategoria.
  A chave estrangeira composta impede vincular uma classe a produto de outra
  subcategoria. A vitrine apresenta filtros apenas para classes com produtos
  disponiveis; produtos sem classe aparecem na opcao "Todas". A classe nao
  altera os requisitos nem a associacao de fornecedores da subcategoria.
- A migracao 005 substitui as duas coroas antigas por 13 modelos e ativa os
  demais itens do catalogo inicial, com imagens, descricoes e precos do mockup
  aprovados pelo responsavel. As coroas antigas sao excluidas se nao tiverem
  referencias; caso contrario, ficam inativas e ocultas para preservar o
  historico. A migracao altera precos e descricoes dos itens identificados pelo
  nome; confira correspondencias e duplicatas antes de executa-la.
- Os precos de produtos do mockup ficam marcados como nao demonstrativos.
  Outros produtos mantem sua propria flag `preco_demonstrativo`. A aprovacão
  de precos nao habilita pagamentos ou contratacoes reais.
- `produtos_referencias_externas` registra referencias confirmadas; nao faz
  correspondencia automatica com o iVertex.
- `pedidos` aponta para o comprador em `adm_clientes` e registra o valor da
  compra. Os dados do comprador exibidos serao os atuais do cadastro;
  `pedidos_itens` preserva nome, tipo, modalidade, quantidade e valor unitario
  no momento da compra.
- `pedidos_pagamentos` separa simulacao de pagamento real. O banco impede que
  uma simulacao tenha status `confirmado`, mas o gateway e sua integracao ainda
  nao existem. `adm_pagamentos` permanece para as faturas do portal.
- O checkout cria o cliente visitante em `adm_clientes` sem senha e com
  `possui_login = 0`. CPF que ja possua conta exige autenticacao antes do pedido.
  Clientes autenticados usam o cadastro existente; o checkout nao atualiza seus
  dados de contato.
- `pedidos_dependentes` prepara os dados de planos. O banco permite no maximo um
  responsavel financeiro por item. O checkout exige os limites da subcategoria,
  exatamente um responsavel, CPF e nascimento validos, e verifica a idade do
  titular e dos dependentes na data da compra. Irmaos e sobrinhos nao podem
  ultrapassar 50 anos, alem do limite do plano. A data do titular e registrada
  em `pedidos_itens`; a data dos dependentes em `pedidos_dependentes`.
- A migracao 004 configura os limites de idade dos oito planos do prototipo.
  `limite_idade_configurado = 1` com `idade_maxima = NULL` significa sem limite.
  Outros planos precisam ter essa regra configurada antes do checkout. Para
  clientes autenticados, a data de nascimento ja cadastrada prevalece; se
  ausente, o checkout solicita a data e a guarda no item, sem alterar o cadastro.
- `pedidos_entregas` guarda o endereco e a data/hora do velorio por item. O prazo
  minimo configurado na subcategoria e validado no servidor com o fuso horario
  configurado no PHP. Configure o fuso do servidor para a localidade da loja.
- `pedidos_historico_status` guarda mudancas de status. A aplicacao devera
  gravar o historico na mesma transacao da alteracao.
- `adm_clientes_produtos.id_pedido_item` permite vincular posteriormente um
  contrato ao item que o originou. A associacao com o iVertex ainda depende de
  criterios e capacidades a confirmar.
- `vitrine_pedidos` permanece como legado para nao apagar pedidos anteriores;
  seus dados nao sao convertidos automaticamente. Antes de desativa-la e
  necessario analisar eventuais registros e definir sua migracao.

As flags de dependentes e entrega acionam formularios e validacoes no checkout.
O atendimento por fornecedor ainda nao esta implementado e nenhum fornecedor
real foi cadastrado. O checkout continua simulado: nao envia e-mail ou WhatsApp,
nao cobra, nao cria contrato e nao acessa o iVertex.
