<?php
require_once dirname(__DIR__) . '/includes/framework.php';
require_once dirname(__DIR__) . '/includes/database.php';
require_once __DIR__ . '/catalogo.php';

if (isset($_SESSION['usuario_id']) && !empty($_SESSION['forcar_troca_senha'])) {
    header('Location: ' . APP_URL_BASE . '/dashboard/');
    exit;
}

$csrf = $_SESSION['ecommerce_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['ecommerce_csrf'] = $csrf;

try {
    $produtos = buscarProdutosLoja(obterPdo());
} catch (Throwable $erro) {
    error_log('Falha ao carregar o catálogo do e-commerce: ' . $erro->getMessage());
    http_response_code(503);
    $produtos = [];
    $erroCatalogo = 'Não foi possível carregar o catálogo. Verifique a conexão com o banco e se as migrações do e-commerce foram aplicadas.';
}

$usuario = null;
if (isset($_SESSION['usuario_id'])) {
    $resultadoUsuario = dbQuery(
        'SELECT id, cpf, nome_completo, email, telefone, data_nascimento, aceita_contato_comercial
         FROM adm_clientes WHERE id = :id AND possui_login = 1 LIMIT 1',
        ['id' => (int) $_SESSION['usuario_id']]
    );
    if ($resultadoUsuario === false) {
        http_response_code(500);
        exit('Não foi possível validar a sessão do cliente.');
    }
    $usuario = $resultadoUsuario[0] ?? null;
}

$produtoRetomado = null;
$dadosRetomados = null;
if (isset($_GET['retomar']) && $usuario !== null && isset($_SESSION['ecommerce_produto_pendente'])) {
    $pendentes = $_SESSION['ecommerce_dados_pendentes'] ?? null;
    if ($pendentes !== null && ($pendentes['cpf'] ?? '') !== normalizarCpf((string) $usuario['cpf'])) {
        unset($_SESSION['ecommerce_produto_pendente'], $_SESSION['ecommerce_dados_pendentes']);
    }
    foreach ($produtos as $produto) {
        if ((int) $produto['id'] === (int) ($_SESSION['ecommerce_produto_pendente'] ?? 0)) {
            $produtoRetomado = $produto;
            $dadosRetomados = $pendentes['dados'] ?? null;
            break;
        }
    }
    if ($produtoRetomado === null) {
        unset($_SESSION['ecommerce_produto_pendente'], $_SESSION['ecommerce_dados_pendentes']);
    }
}

$pedidoConcluido = null;
$idPedido = filter_input(INPUT_GET, 'pedido', FILTER_VALIDATE_INT);
if ($idPedido && isset($_SESSION['ecommerce_ultimo_pedido']) && (int) $_SESSION['ecommerce_ultimo_pedido'] === $idPedido) {
    $consultaPedido = dbQuery(
        'SELECT p.id, p.valor_total, p.status, pr.nome_produto, pi.modalidade_cobranca
         FROM pedidos p
         INNER JOIN pedidos_itens pi ON pi.id_pedido = p.id
         INNER JOIN produtos pr ON pr.id = pi.id_produto
         WHERE p.id = :id AND p.id_cliente = :id_cliente LIMIT 1',
        ['id' => $idPedido, 'id_cliente' => (int) $_SESSION['ecommerce_ultimo_cliente']]
    );
    if ($consultaPedido === false) {
        http_response_code(500);
        exit('Não foi possível carregar o resumo do pedido.');
    }
    $pedidoConcluido = $consultaPedido[0] ?? null;
}

$pagina = new Pagina('Loja', 'min-h-screen bg-marca-clara text-gray-800');
$gruposCatalogo = ['planos' => [], 'produtos' => []];
foreach ($produtos as $produto) {
    $secao = $produto['categoria'] === 'planos' ? 'planos' : 'produtos';
    $idSubcategoria = (int) $produto['id_subcategoria'];
    if (!isset($gruposCatalogo[$secao][$idSubcategoria])) {
        $gruposCatalogo[$secao][$idSubcategoria] = [
            'nome' => $produto['nome_subcategoria'],
            'codigo' => $produto['tipo_produto'],
            'colunas' => (int) $produto['colunas_vitrine'],
            'cards' => '',
            'classes' => [],
        ];
    }
    $caminhoImagem = (string) ($produto['imagem_url'] ?? '');
    if (!preg_match('#^/(?:nano/imagens|assets/img/loja)/[A-Za-z0-9_-]+\.(?:svg|png|jpe?g|webp)$#i', $caminhoImagem)) {
        $caminhoImagem = '/assets/img/favicon-verde.png';
    }
    $imagem = APP_URL_BASE . $caminhoImagem;
    $id = (int) $produto['id'];
    $preco = escapar('R$ ' . number_format((float) $produto['preco'], 2, ',', '.'));
    $rotuloPreco = $produto['modalidade_cobranca'] === 'recorrente' ? 'Valor mensal' : 'Valor';
    if ((int) $produto['preco_demonstrativo'] === 1) {
        $rotuloPreco .= ' demonstrativo';
    }
    $periodo = $produto['modalidade_cobranca'] === 'recorrente' ? ' / mês' : '';
    $acao = $secao === 'planos' ? 'Selecionar plano' : 'Continuar';
    $idClasse = $produto['id_classe'] !== null ? (int) $produto['id_classe'] : 0;
    $nomeClasse = $idClasse ? $produto['nome_classe'] : '';
    if ($idClasse) {
        $gruposCatalogo[$secao][$idSubcategoria]['classes'][$idClasse] = $nomeClasse;
    }
    $botaoCompra = botao(
        $acao, classe: 'mt-5', tamanho: 'medio', largo: true, iconeDireita: 'fa-solid fa-arrow-right',
        atributos: ['data-comprar-produto' => $id, 'aria-label' => $acao . ': ' . $produto['nome_produto']]
    );

    $conteudoCard = <<<HTML
                <div class="mt-5 border-t border-gray-100 pt-4">
                    <span class="text-xs text-gray-500">{$rotuloPreco}</span>
                    <p class="mt-1 font-serif text-2xl font-semibold text-marca-primaria">{$preco}<span class="font-sans text-xs font-normal text-gray-500">{$periodo}</span></p>
                </div>
                {$botaoCompra}
HTML;
    $gruposCatalogo[$secao][$idSubcategoria]['cards'] .= cardImagem(
        $imagem, 'Ilustração de ' . $produto['nome_produto'], $conteudoCard, ['data-item-filtro' => $idClasse],
        titulo: $produto['nome_produto'], descricao: $produto['descricao'] ?? '', etiqueta: $nomeClasse
    );
}

$iconesSubcategorias = [
    'plano_familiar' => 'fa-people-roof',
    'assistencia_funeral' => 'fa-hand-holding-heart',
    'coroa_flores' => 'fa-spa',
    'urna' => 'fa-cross',
    'ossuario' => 'fa-building',
    'urna_cineraria' => 'fa-fire-flame-simple',
    'lapide' => 'fa-scroll',
    'servico_recorrente' => 'fa-heart',
];
$imagensSubcategorias = [
    'coroa_flores' => 'categoria-coroas.webp',
    'urna' => 'categoria-urnas.webp',
    'ossuario' => 'categoria-ossuarios.webp',
    'urna_cineraria' => 'categoria-cinerarias.webp',
    'lapide' => 'categoria-lapides.webp',
    'servico_recorrente' => 'categoria-servicos.webp',
];
$secoesCatalogo = [];
foreach ($gruposCatalogo as $secao => $grupos) {
    if ($grupos === []) {
        $secoesCatalogo[$secao] = '<p class="mt-6 rounded-xl border border-gray-200 bg-white p-6 text-sm text-gray-600">Nenhuma opção disponível nesta seção no momento.</p>';
        continue;
    }

    $opcoesCategorias = [];
    $paineis = '';
    $primeiro = true;
    foreach ($grupos as $idSubcategoria => $grupo) {
        $nome = escapar($grupo['nome']);
        $icone = $iconesSubcategorias[$grupo['codigo']] ?? 'fa-box';
        $painelId = 'catalogo-' . $secao . '-' . $idSubcategoria;
        $oculto = $primeiro ? '' : 'hidden';
        $gradeId = $painelId . '-grade';
        $grade = gradeResponsiva($grupo['cards'], $grupo['colunas'], 'mt-4', ['id' => $gradeId]);
        $imagemCategoria = $imagensSubcategorias[$grupo['codigo']] ?? null;
        $opcoesCategorias[] = [
            'nome' => $grupo['nome'], 'painel' => $painelId, 'ativo' => $primeiro,
            'imagem' => $imagemCategoria !== null ? APP_URL_BASE . '/assets/img/loja/' . $imagemCategoria : '',
            'icone' => 'fa-solid ' . $icone,
        ];
        $filtros = '';
        if ($grupo['classes'] !== []) {
            $filtros = grupoFiltros('Filtrar por classe', $gradeId, ['0' => 'Todas'] + $grupo['classes'], '0', 'mt-5');
        }
        $paineis .= <<<HTML
            <section id="{$painelId}" data-grupo-catalogo="{$secao}" {$oculto}>
                <h3 class="mt-8 text-xl font-bold text-marca-primaria">{$nome}</h3>
                {$filtros}
                {$grade}
            </section>
HTML;
        $primeiro = false;
    }
    $colunasBotoes = $secao === 'planos' ? 'sm:grid-cols-2' : 'sm:grid-cols-2 lg:grid-cols-3';
    $rotulo = $secao === 'planos' ? 'Tipos de planos' : 'Tipos de produtos';
    $seletor = seletorCategorias($rotulo, $opcoesCategorias, 'mt-6 ' . $colunasBotoes);
    $secoesCatalogo[$secao] = <<<HTML
        {$seletor}
        <div aria-live="polite">{$paineis}</div>
HTML;
}

$classeCampoLoja = 'w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-3 text-sm';
$camposSomenteLeitura = $usuario !== null;
$camposObrigatorios = $usuario === null;
$campoNome = campo('nome', 'Nome completo', autocomplete: 'name', obrigatorio: $camposObrigatorios, id: 'nome-comprador',
    atributos: ['maxlength' => 255, 'value' => (string) ($usuario['nome_completo'] ?? ''), 'readonly' => $camposSomenteLeitura],
    classeInput: $classeCampoLoja, envolverInput: false);
$campoCpf = campo('cpf', 'CPF', autocomplete: 'off', id: 'cpf-comprador', modoEntrada: 'numeric',
    atributos: ['maxlength' => 14, 'value' => (string) ($usuario['cpf'] ?? ''), 'readonly' => $camposSomenteLeitura],
    classeInput: $classeCampoLoja, envolverInput: false);
$campoTelefone = campo('telefone', 'Telefone', tipo: 'tel', autocomplete: 'tel', obrigatorio: $camposObrigatorios, id: 'telefone-comprador',
    atributos: ['maxlength' => 25, 'value' => (string) ($usuario['telefone'] ?? ''), 'readonly' => $camposSomenteLeitura],
    classeInput: $classeCampoLoja, envolverInput: false);
$campoEmail = campo('email', 'E-mail', tipo: 'email', autocomplete: 'email', obrigatorio: $camposObrigatorios, id: 'email-comprador',
    atributos: ['maxlength' => 120, 'value' => (string) ($usuario['email'] ?? ''), 'readonly' => $camposSomenteLeitura],
    classeInput: $classeCampoLoja, envolverInput: false);
$nascimentoUsuario = (string) ($usuario['data_nascimento'] ?? '');
$campoNascimento = campo('nascimento_titular', 'Data de nascimento do titular', tipo: 'date', id: 'nascimento-titular',
    atributos: ['value' => $nascimentoUsuario, 'readonly' => $nascimentoUsuario !== ''],
    classeInput: $classeCampoLoja, envolverInput: false);
$campoEndereco = areaTexto('endereco_entrega', 'Endereço de entrega', 'endereco-entrega', [
    'required' => true, 'maxlength' => 250, 'rows' => 2,
    'placeholder' => 'Rua, número, complemento, bairro e cidade', 'class' => $classeCampoLoja,
]);
$campoDataVelorio = campo('data_velorio', 'Data do velório', tipo: 'date', id: 'data-velorio', classeInput: $classeCampoLoja, envolverInput: false);
$campoHoraVelorio = campo('hora_velorio', 'Horário do velório', tipo: 'time', id: 'hora-velorio', classeInput: $classeCampoLoja, envolverInput: false);
$preferenciaContatoMarcada = $usuario !== null && (int) ($usuario['aceita_contato_comercial'] ?? 0) === 1;
$preferenciaContato = opcao(
    'aceita_contato_comercial',
    'Autorizo o recebimento de novidades e informações comerciais do Campo Santo Familiar. Posso alterar essa preferência em compras futuras.',
    '1', marcado: $preferenciaContatoMarcada,
    atributos: ['class' => 'mt-1 h-4 w-4 accent-marca-primaria'],
    classe: 'flex items-start gap-3 text-sm text-gray-600'
);
$prefixoDependente = 'dependentes[__INDICE__]';
$classeCampoDependente = 'mt-2 w-full rounded-xl border border-gray-200 p-3';
$campoNomeDependente = campo($prefixoDependente . '[nome]', 'Nome completo', atributos: ['maxlength' => 255], classeInput: $classeCampoDependente, envolverInput: false);
$campoCpfDependente = campo($prefixoDependente . '[cpf]', 'CPF', modoEntrada: 'numeric', atributos: ['maxlength' => 14], classeInput: $classeCampoDependente, envolverInput: false);
$campoNascimentoDependente = campo($prefixoDependente . '[data_nascimento]', 'Data de nascimento', tipo: 'date', classeInput: $classeCampoDependente, envolverInput: false);
$campoParentesco = selecao($prefixoDependente . '[parentesco]', 'Parentesco', [
    '' => 'Selecione', 'pai' => 'Pai', 'mae' => 'Mãe', 'conjuge' => 'Cônjuge', 'filho' => 'Filho',
    'filha' => 'Filha', 'sogro' => 'Sogro', 'sogra' => 'Sogra', 'neto' => 'Neto', 'neta' => 'Neta',
    'bisneto' => 'Bisneto', 'bisneta' => 'Bisneta', 'irmao' => 'Irmão', 'irma' => 'Irmã',
    'sobrinho' => 'Sobrinho', 'sobrinha' => 'Sobrinha',
], obrigatorio: true, atributos: ['class' => $classeCampoDependente]);
$opcaoResponsavel = opcao('responsavel_financeiro', 'Responsável financeiro', '__INDICE__', tipo: 'radio', obrigatorio: true);
$botaoRemover = botao('Remover dependente', 'link-perigo', classe: 'text-sm', atributos: ['data-remover' => true]);
$modeloDependente = <<<HTML
    <legend class="px-1 font-bold text-marca-primaria"></legend>
    {$campoNomeDependente}
    <div class="grid gap-4 sm:grid-cols-2">{$campoCpfDependente}{$campoNascimentoDependente}{$campoParentesco}</div>
    {$opcaoResponsavel}
    {$botaoRemover}
HTML;
$botaoAdicionar = botao('Adicionar dependente', 'contorno', id: 'adicionar-dependente', tamanho: 'medio');
$botaoConfirmar = botao('Confirmar simulação', id: 'confirmar-compra', tipo: 'submit', tamanho: 'checkout', largo: true);
$botaoEntrar = botao('Entrar e continuar', 'contorno', id: 'entrar-continuar', tamanho: 'medio', largo: true);
$botaoVoltar = botao('Voltar aos produtos', 'link', id: 'voltar-catalogo', icone: 'fa-solid fa-arrow-left', classe: 'mb-6 text-sm');
$erroCheckout = alerta('erro-checkout', ocultoPorAtributo: true, classe: 'px-4 py-3 text-sm');
$erroLogin = alerta('erro-login', ocultoPorAtributo: true, classe: 'px-4 py-3 text-sm');
$csrfEscapado = escapar($csrf);
$conteudoFormulario = <<<HTML
    <input type="hidden" name="csrf" value="{$csrfEscapado}">
    <input type="hidden" name="id_produto" id="id-produto-selecionado" value="">
    {$campoNome}
    <div class="grid gap-5 sm:grid-cols-2">{$campoCpf}{$campoTelefone}</div>
    {$campoEmail}
    <fieldset id="dados-plano" hidden disabled class="space-y-5 border-t border-gray-100 pt-5">
        <legend class="sr-only">Dados do plano e dependentes</legend>
        {$campoNascimento}
        <div><h2 class="text-lg font-bold text-marca-primaria">Dependentes</h2><p id="ajuda-dependentes" class="mt-1 text-sm text-gray-600"></p></div>
        <div id="lista-dependentes" class="space-y-4"></div>
        {$botaoAdicionar}
    </fieldset>
    <fieldset id="dados-entrega" hidden disabled class="space-y-5 border-t border-gray-100 pt-5">
        <legend class="sr-only">Dados de entrega</legend>
        <h2 class="text-lg font-bold text-marca-primaria">Dados de entrega</h2>
        {$campoEndereco}
        <div class="grid gap-5 sm:grid-cols-2">{$campoDataVelorio}{$campoHoraVelorio}</div>
        <p id="ajuda-entrega" class="text-sm text-gray-600"></p>
    </fieldset>
    <input type="hidden" name="aceita_contato_comercial" value="0">
    {$preferenciaContato}
    {$erroCheckout}
    {$botaoConfirmar}
    <p class="text-center text-xs leading-5 text-gray-500">Nenhuma cobrança, contrato ou pedido real será criado. O registro serve apenas para testar o fluxo do portal.</p>
HTML;
$avisoSessao = $usuario !== null
    ? '<p class="rounded-xl bg-marca-clara p-4 text-sm text-marca-primaria">Compra vinculada à sua conta. Confira os dados cadastrados no portal.</p>'
    : '';
$formularioCheckout = formulario(
    'formulario-checkout', $avisoSessao . $conteudoFormulario,
    'space-y-5 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm sm:p-8 lg:col-span-2',
    validacaoNativa: true
);
$conteudoCatalogo = isset($erroCatalogo)
    ? '<div role="alert" class="mt-10 rounded-xl border border-red-200 bg-red-50 p-5 text-sm text-red-700">' . escapar($erroCatalogo) . '</div>'
    : <<<HTML
        <section id="planos" class="mt-14">
            <p class="text-xs font-bold uppercase tracking-widest text-marca-destaque">Proteção para o futuro</p>
            <h2 class="mt-2 text-2xl font-bold text-marca-primaria sm:text-3xl">Encontre o plano ideal</h2>
            <p class="mt-2 text-sm text-gray-600">Escolha o tipo de plano e compare as opções disponíveis para sua família.</p>
            {$secoesCatalogo['planos']}
        </section>
        <section id="homenagens" class="mt-16">
            <p class="text-xs font-bold uppercase tracking-widest text-marca-destaque">Cuidado em cada detalhe</p>
            <h2 class="mt-2 text-2xl font-bold text-marca-primaria sm:text-3xl">Homenagens e produtos</h2>
            <p class="mt-2 text-sm text-gray-600">Selecione um tipo para conhecer as opções disponíveis.</p>
            {$secoesCatalogo['produtos']}
        </section>
HTML;
$atalhosCatalogo = isset($erroCatalogo) ? '' : <<<HTML
    <div class="mt-7 flex flex-wrap gap-3"><a href="#planos" class="inline-flex items-center gap-2 rounded-xl bg-white px-5 py-3 text-sm font-bold text-marca-primaria hover:bg-marca-clara">Conhecer os planos <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a><a href="#homenagens" class="inline-flex items-center gap-2 rounded-xl border border-white/40 px-5 py-3 text-sm font-bold text-white hover:bg-white/10">Ver produtos</a></div>
HTML;
$urlInicio = escapar(APP_URL_BASE . '/');
$urlLoginPortal = escapar(APP_URL_BASE . '/login/');
$urlPortal = escapar(APP_URL_BASE . ($usuario !== null ? '/dashboard/' : '/login/'));
$urlLogo = escapar(APP_URL_BASE . '/assets/img/logo_verde.png');
$urlEcommerce = escapar(APP_URL_BASE . '/loja/');
$textoPortal = $usuario !== null ? 'Meu portal' : 'Acessar portal';

$pagina->html(<<<HTML
<header class="border-b border-marca-primaria/10 bg-white">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-4 sm:px-6 lg:px-8">
        <a href="{$urlInicio}" class="flex items-center gap-3 font-bold text-marca-primaria">
            <img src="{$urlLogo}" alt="" class="h-10 w-auto">
            <span>Campo Santo Familiar</span>
        </a>
        <a href="{$urlPortal}" class="text-sm font-semibold text-marca-primaria hover:underline">
            {$textoPortal}
        </a>
    </div>
</header>
<main class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
    <section id="tela-catalogo">
        <div class="grid overflow-hidden rounded-3xl bg-marca-primaria text-white shadow-xl md:grid-cols-2">
            <div class="px-6 py-10 sm:px-10 sm:py-14">
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-marca-destaque">Cuidado em todos os momentos</p>
                <h1 class="mt-4 text-3xl font-bold leading-tight sm:text-5xl">Produtos e serviços para cuidar de quem você ama.</h1>
                <p class="mt-4 max-w-2xl text-sm leading-7 text-white/80 sm:text-base">Conheça as opções do Campo Santo Familiar. Nesta etapa, todo o checkout é uma simulação: nenhum pagamento ou contratação será realizado.</p>
                {$atalhosCatalogo}
            </div>
            <img src="{$urlInicio}nano/imagens/acolhimento.png" alt="Mãos unidas em sinal de cuidado" class="h-52 w-full object-cover md:h-full">
        </div>
        <p class="mt-6 text-sm text-gray-600">O checkout permanece em simulação. Valores identificados como demonstrativos precisam ser confirmados.</p>
        {$conteudoCatalogo}
    </section>

    <section id="tela-checkout" hidden class="mx-auto max-w-4xl">
        {$botaoVoltar}
        <div class="mb-8">
            <p class="text-xs font-bold uppercase tracking-widest text-marca-destaque">Checkout demonstrativo</p>
            <h1 class="mt-2 text-3xl font-bold text-marca-primaria">Revise sua compra</h1>
            <p class="mt-2 text-sm text-gray-600">Informe os dados do comprador para registrar a simulação.</p>
        </div>
        <div class="grid items-start gap-6 lg:grid-cols-3">
            {$formularioCheckout}
            <template id="modelo-dependente">{$modeloDependente}</template>

            <aside class="space-y-4 rounded-2xl border border-gray-100 bg-white p-6 shadow-sm">
                <h2 class="font-bold text-gray-800">Resumo</h2>
                <div id="resumo-produto" class="text-sm text-gray-600"></div>
                <div id="login-necessario" hidden class="space-y-3 border-t border-gray-100 pt-4">
                    <p class="text-sm font-semibold text-marca-primaria">Este CPF já possui acesso ao portal. Entre para continuar a compra.</p>
                    <div>
                        <label for="senha-portal" class="mb-2 block text-sm font-medium text-gray-700">Senha do portal</label>
                        <input id="senha-portal" type="password" autocomplete="current-password" class="w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-3 text-sm">
                    </div>
                    {$erroLogin}
                    {$botaoEntrar}
                    <a href="{$urlLoginPortal}" class="block text-center text-xs text-gray-500 hover:underline">Problemas para acessar? Vá para o login do portal.</a>
                </div>
            </aside>
        </div>
    </section>

    <section id="tela-confirmacao" hidden class="mx-auto max-w-2xl">
        <div class="rounded-3xl border border-gray-100 bg-white p-7 text-center shadow-sm sm:p-12">
            <div class="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-green-100 text-3xl text-green-700"><i class="fa-solid fa-check" aria-hidden="true"></i></div>
            <p class="mt-6 text-xs font-bold uppercase tracking-widest text-marca-destaque">Simulação registrada</p>
            <h1 class="mt-3 text-3xl font-bold text-marca-primaria">Obrigado!</h1>
            <p class="mt-4 leading-7 text-gray-600">Seu pedido de demonstração foi registrado. Nenhum pagamento foi realizado, e nenhum contrato ou e-mail foi criado.</p>
            <div class="mt-6 rounded-xl bg-marca-clara p-5 text-left text-sm">
                <p><span class="text-gray-500">Pedido:</span> <strong id="numero-pedido" class="text-marca-primaria"></strong></p>
                <p class="mt-2"><span class="text-gray-500">Produto:</span> <strong id="produto-pedido" class="text-marca-primaria"></strong></p>
                <p class="mt-2"><span class="text-gray-500">Valor de demonstração:</span> <strong id="valor-pedido" class="text-marca-primaria"></strong></p>
            </div>
            <a href="{$urlEcommerce}" class="mt-7 inline-flex rounded-xl bg-marca-primaria px-5 py-3 text-sm font-bold text-white hover:bg-marca-secundaria">Voltar à loja</a>
        </div>
    </section>
</main>
<footer class="border-t border-marca-primaria/10 bg-white py-6 text-center text-xs text-gray-500">Campo Santo Familiar · Protótipo funcional do e-commerce</footer>
HTML);

$catalogoJson = json_encode(
    array_map(static fn (array $produto): array => [
        'id' => (int) $produto['id'],
        'nome' => (string) $produto['nome_produto'],
        'preco' => (float) $produto['preco'],
        'precoDemonstrativo' => (int) $produto['preco_demonstrativo'] === 1,
        'modalidade' => (string) $produto['modalidade_cobranca'],
        'requerDependentes' => (int) $produto['requer_dependentes'] === 1,
        'dependentesMinimos' => (int) $produto['dependentes_minimos'],
        'dependentesMaximos' => (int) $produto['dependentes_maximos'],
        'idadeConfigurada' => (int) $produto['limite_idade_configurado'] === 1,
        'idadeMaxima' => $produto['idade_maxima'] !== null ? (int) $produto['idade_maxima'] : null,
        'requerEntrega' => (int) $produto['requer_entrega'] === 1,
        'antecedenciaMinutos' => $produto['antecedencia_minima_entrega_minutos'] !== null ? (int) $produto['antecedencia_minima_entrega_minutos'] : null,
    ], $produtos),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);
$produtoRetomadoId = $produtoRetomado ? (int) $produtoRetomado['id'] : 0;
$dadosRetomadosJson = json_encode($dadosRetomados, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
$pedidoJson = $pedidoConcluido ? json_encode([
    'id' => (int) $pedidoConcluido['id'],
    'nome' => (string) $pedidoConcluido['nome_produto'],
    'valor' => (float) $pedidoConcluido['valor_total'],
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) : 'null';

$pagina->js(<<<JS
const produtosLoja = {$catalogoJson};
const produtoRetomadoId = {$produtoRetomadoId};
const dadosRetomados = {$dadosRetomadosJson};
const pedidoConcluido = {$pedidoJson};
let produtoSelecionado = null;
let proximoDependente = 0;

function escaparLoja(valor) {
    const elemento = document.createElement('span');
    elemento.textContent = valor;
    return elemento.innerHTML;
}

function formatarPreco(valor) {
    return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(valor);
}

function mostrarTelaLoja(tela) {
    document.getElementById('tela-catalogo').hidden = tela !== 'catalogo';
    document.getElementById('tela-checkout').hidden = tela !== 'checkout';
    document.getElementById('tela-confirmacao').hidden = tela !== 'confirmacao';
    window.scrollTo(0, 0);
}

function selecionarProduto(id) {
    produtoSelecionado = produtosLoja.find(produto => produto.id === Number(id));
    if (!produtoSelecionado) return;
    document.getElementById('id-produto-selecionado').value = produtoSelecionado.id;
    const dadosPlano = document.getElementById('dados-plano');
    dadosPlano.hidden = !produtoSelecionado.requerDependentes;
    dadosPlano.disabled = !produtoSelecionado.requerDependentes;
    const dadosEntrega = document.getElementById('dados-entrega');
    dadosEntrega.hidden = !produtoSelecionado.requerEntrega;
    dadosEntrega.disabled = !produtoSelecionado.requerEntrega;
    document.getElementById('lista-dependentes').replaceChildren();
    proximoDependente = 0;
    if (produtoSelecionado.requerDependentes) {
        document.getElementById('ajuda-dependentes').textContent = 'Adicione de ' + produtoSelecionado.dependentesMinimos + ' a ' + produtoSelecionado.dependentesMaximos + ' dependentes e selecione um responsável financeiro.';
        document.getElementById('ajuda-dependentes').textContent += produtoSelecionado.idadeConfigurada
            ? (produtoSelecionado.idadeMaxima === null ? ' Este plano não possui limite geral de idade.' : ' Titular e dependentes podem ter até ' + produtoSelecionado.idadeMaxima + ' anos.')
                + ' Irmãos e sobrinhos também devem ter até 50 anos.'
            : ' A regra de idade deste plano ainda não foi configurada.';
        for (let i = 0; i < produtoSelecionado.dependentesMinimos; i++) adicionarDependente();
    }
    if (produtoSelecionado.requerEntrega) {
        document.getElementById('ajuda-entrega').textContent = produtoSelecionado.antecedenciaMinutos !== null
            ? 'A data e o horário do velório devem ter antecedência mínima de ' + produtoSelecionado.antecedenciaMinutos + ' minutos.'
            : 'O prazo de entrega ainda não foi configurado.';
    }
    const recorrente = produtoSelecionado.modalidade === 'recorrente';
    document.getElementById('resumo-produto').innerHTML =
        '<p class="font-bold text-marca-primaria">' + escaparLoja(produtoSelecionado.nome) + '</p>' +
        '<p class="mt-2 text-xs text-gray-500">' + (recorrente ? 'Mensalidade' : 'Valor') + (produtoSelecionado.precoDemonstrativo ? ' demonstrativo' : '') + '</p>' +
        '<p class="mt-3 font-serif text-2xl font-semibold text-marca-primaria">' + formatarPreco(produtoSelecionado.preco) +
        (recorrente ? '<span class="font-sans text-xs font-normal text-gray-500"> / mês</span>' : '') + '</p>' +
        '<p class="mt-2 text-xs leading-5 text-gray-500">Esta compra é uma simulação. Não haverá cobrança.</p>';
    ocultarAlerta('#erro-checkout');
    document.getElementById('login-necessario').hidden = true;
    document.getElementById('senha-portal').value = '';
    mostrarTelaLoja('checkout');
}

function atualizarDependentes() {
    const lista = document.getElementById('lista-dependentes');
    lista.querySelectorAll('fieldset').forEach((item, indice) => {
        item.querySelector('legend').textContent = 'Dependente ' + (indice + 1);
        item.querySelector('[data-remover]').disabled = lista.children.length <= produtoSelecionado.dependentesMinimos;
    });
    document.getElementById('adicionar-dependente').disabled = lista.children.length >= produtoSelecionado.dependentesMaximos;
}

function adicionarDependente(dados, indiceSalvo) {
    const lista = document.getElementById('lista-dependentes');
    if (lista.children.length >= produtoSelecionado.dependentesMaximos) return;
    const indice = indiceSalvo === undefined ? proximoDependente++ : Number(indiceSalvo);
    proximoDependente = Math.max(proximoDependente, indice + 1);
    const prefixo = 'dependentes[' + indice + ']';
    const item = document.createElement('fieldset');
    item.className = 'space-y-4 rounded-xl border border-gray-200 bg-gray-50 p-4';
    item.innerHTML = document.getElementById('modelo-dependente').innerHTML.replaceAll('__INDICE__', String(indice));
    item.querySelector('[data-remover]').addEventListener('click', () => { item.remove(); atualizarDependentes(); });
    if (dados) {
        ['nome', 'cpf', 'parentesco', 'data_nascimento'].forEach(campo => {
            item.querySelector('[name="' + prefixo + '[' + campo + ']"]').value = dados[campo] || '';
        });
    }
    lista.appendChild(item);
    atualizarDependentes();
}

document.getElementById('adicionar-dependente').addEventListener('click', () => adicionarDependente());

document.querySelectorAll('[data-comprar-produto]').forEach(botao => {
    botao.addEventListener('click', () => selecionarProduto(botao.dataset.comprarProduto));
});

document.getElementById('voltar-catalogo').addEventListener('click', () => mostrarTelaLoja('catalogo'));

document.getElementById('formulario-checkout').addEventListener('submit', evento => {
    evento.preventDefault();
    const formulario = evento.currentTarget;
    const botao = document.getElementById('confirmar-compra');
    const dados = new FormData(formulario);
    botao.disabled = true;
    botao.textContent = 'Registrando simulação...';
    ocultarAlerta('#erro-checkout');

    $.ajax({
        url: URL_BASE + '/loja/finalizar.php',
        method: 'POST',
        data: dados,
        processData: false,
        contentType: false,
        dataType: 'json'
    }).done(retorno => {
        window.location.href = retorno.redirecionar;
    }).fail(xhr => {
        const retorno = xhr.responseJSON || {};
        if (retorno.codigo === 'login_requerido') {
            document.getElementById('login-necessario').hidden = false;
            document.getElementById('senha-portal').focus();
            return;
        }
        mostrarAlerta('#erro-checkout', retorno.mensagem || 'Não foi possível registrar a simulação. Tente novamente.');
    }).always(() => {
        botao.disabled = false;
        botao.textContent = 'Confirmar simulação';
    });
});

document.getElementById('entrar-continuar').addEventListener('click', () => {
    const botao = document.getElementById('entrar-continuar');
    const cpf = document.getElementById('cpf-comprador').value;
    const senha = document.getElementById('senha-portal').value;
    ocultarAlerta('#erro-login');
    if (!senha) {
        mostrarAlerta('#erro-login', 'Informe sua senha do portal.');
        return;
    }

    botao.disabled = true;
    botao.textContent = 'Validando acesso...';
    $.ajax({
        url: URL_BASE + '/login/autenticar.php',
        method: 'POST',
        data: { cpf: cpf, senha: senha, contexto: 'ecommerce' },
        dataType: 'json',
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).done(retorno => {
        window.location.href = retorno.redirecionar;
    }).fail(xhr => {
        const retorno = xhr.responseJSON || {};
        mostrarAlerta('#erro-login', retorno.mensagem || 'Não foi possível validar o acesso.');
    }).always(() => {
        botao.disabled = false;
        botao.textContent = 'Entrar e continuar';
    });
});

if (pedidoConcluido) {
    document.getElementById('numero-pedido').textContent = '#' + pedidoConcluido.id;
    document.getElementById('produto-pedido').textContent = pedidoConcluido.nome;
    document.getElementById('valor-pedido').textContent = formatarPreco(pedidoConcluido.valor);
    mostrarTelaLoja('confirmacao');
} else if (produtoRetomadoId) {
    selecionarProduto(produtoRetomadoId);
    if (dadosRetomados) {
        const nascimento = document.getElementById('nascimento-titular');
        if (!nascimento.readOnly) nascimento.value = dadosRetomados.nascimento_titular || '';
        document.getElementById('endereco-entrega').value = dadosRetomados.endereco_entrega || '';
        document.getElementById('data-velorio').value = dadosRetomados.data_velorio || '';
        document.getElementById('hora-velorio').value = dadosRetomados.hora_velorio || '';
        if (produtoSelecionado.requerDependentes && dadosRetomados.dependentes) {
            document.getElementById('lista-dependentes').replaceChildren();
            Object.entries(dadosRetomados.dependentes).forEach(([indice, dados]) => adicionarDependente(dados, indice));
            const responsavel = Array.from(document.querySelectorAll('[name="responsavel_financeiro"]'))
                .find(campo => campo.value === dadosRetomados.responsavel_financeiro);
            if (responsavel) responsavel.checked = true;
        }
    }
}
JS);

$pagina->exibir();
