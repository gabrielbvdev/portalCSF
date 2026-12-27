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
    $imagem = escapar(APP_URL_BASE . $caminhoImagem);
    $id = (int) $produto['id'];
    $nome = escapar($produto['nome_produto']);
    $descricao = escapar($produto['descricao']);
    $preco = escapar('R$ ' . number_format((float) $produto['preco'], 2, ',', '.'));
    $rotuloPreco = $produto['modalidade_cobranca'] === 'recorrente' ? 'Valor mensal' : 'Valor';
    if ((int) $produto['preco_demonstrativo'] === 1) {
        $rotuloPreco .= ' demonstrativo';
    }
    $periodo = $produto['modalidade_cobranca'] === 'recorrente' ? ' / mês' : '';
    $acao = $secao === 'planos' ? 'Selecionar plano' : 'Continuar';
    $idClasse = $produto['id_classe'] !== null ? (int) $produto['id_classe'] : 0;
    $nomeClasse = $idClasse ? escapar($produto['nome_classe']) : '';
    $etiquetaClasse = $idClasse ? '<span class="self-start rounded-full bg-marca-clara px-3 py-1 text-xs font-semibold text-marca-primaria">' . $nomeClasse . '</span>' : '';
    if ($idClasse) {
        $gruposCatalogo[$secao][$idSubcategoria]['classes'][$idClasse] = $nomeClasse;
    }

    $gruposCatalogo[$secao][$idSubcategoria]['cards'] .= <<<HTML
        <article data-classe-produto="{$idClasse}" class="flex flex-col overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-lg">
            <div class="h-52 overflow-hidden bg-white"><img src="{$imagem}" alt="Ilustração de {$nome}" class="h-full w-full object-cover"></div>
            <div class="flex flex-1 flex-col p-5">
                {$etiquetaClasse}
                <h4 class="text-lg font-bold text-marca-primaria">{$nome}</h4>
                <p class="mt-2 flex-1 text-sm leading-6 text-gray-600">{$descricao}</p>
                <div class="mt-5 border-t border-gray-100 pt-4">
                    <span class="text-xs text-gray-500">{$rotuloPreco}</span>
                    <p class="mt-1 font-serif text-2xl font-semibold text-marca-primaria">{$preco}<span class="font-sans text-xs font-normal text-gray-500">{$periodo}</span></p>
                </div>
                <button type="button" data-comprar-produto="{$id}" aria-label="{$acao}: {$nome}" class="mt-5 w-full rounded-xl bg-marca-primaria px-4 py-3 text-sm font-bold text-white transition hover:bg-marca-secundaria">
                    {$acao} <i class="fa-solid fa-arrow-right ml-1" aria-hidden="true"></i>
                </button>
            </div>
        </article>
HTML;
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

    $botoes = '';
    $paineis = '';
    $primeiro = true;
    foreach ($grupos as $idSubcategoria => $grupo) {
        $nome = escapar($grupo['nome']);
        $icone = $iconesSubcategorias[$grupo['codigo']] ?? 'fa-box';
        $painelId = 'catalogo-' . $secao . '-' . $idSubcategoria;
        $ativo = $primeiro ? 'true' : 'false';
        $oculto = $primeiro ? '' : 'hidden';
        $estilo = $primeiro
            ? 'border-marca-primaria bg-marca-primaria text-white'
            : 'border-transparent bg-white text-marca-primaria hover:border-marca-primaria/30';
        $colunas = match ($grupo['colunas']) {
            2 => 'sm:grid-cols-2',
            3 => 'sm:grid-cols-2 lg:grid-cols-3',
            4 => 'sm:grid-cols-2 lg:grid-cols-4',
            default => throw new UnexpectedValueException('Quantidade de colunas inválida para a subcategoria ' . $idSubcategoria),
        };
        $imagemCategoria = $imagensSubcategorias[$grupo['codigo']] ?? null;
        $conteudoBotao = $imagemCategoria !== null
            ? '<span class="flex items-center justify-between"><span class="px-5 font-bold">' . $nome . '</span><img src="' . escapar(APP_URL_BASE . '/assets/img/loja/' . $imagemCategoria) . '" alt="" class="h-24 w-36 object-cover"></span>'
            : '<span class="flex items-center gap-3 p-5"><i class="fa-solid ' . $icone . ' text-2xl" aria-hidden="true"></i><span class="font-bold">' . $nome . '</span></span>';
        $filtros = '';
        if ($grupo['classes'] !== []) {
            $botoesClasse = '<button type="button" data-filtro-classe="0" aria-pressed="true" class="rounded-full border border-marca-primaria bg-marca-primaria px-4 py-2 text-sm font-semibold text-white">Todas</button>';
            foreach ($grupo['classes'] as $classeId => $classeNome) {
                $botoesClasse .= '<button type="button" data-filtro-classe="' . $classeId . '" aria-pressed="false" class="rounded-full border border-gray-200 bg-white px-4 py-2 text-sm font-semibold text-marca-primaria">' . $classeNome . '</button>';
            }
            $filtros = '<div class="mt-5 flex flex-wrap gap-2" role="group" aria-label="Filtrar por classe">' . $botoesClasse . '</div>';
        }
        $botoes .= <<<HTML
            <button type="button" data-secao-catalogo="{$secao}" data-painel-catalogo="{$painelId}" aria-pressed="{$ativo}" aria-controls="{$painelId}" class="overflow-hidden rounded-2xl border-2 text-left transition {$estilo}">
                {$conteudoBotao}
            </button>
HTML;
        $paineis .= <<<HTML
            <section id="{$painelId}" data-grupo-catalogo="{$secao}" {$oculto}>
                <h3 class="mt-8 text-xl font-bold text-marca-primaria">{$nome}</h3>
                {$filtros}
                <div class="mt-4 grid gap-5 {$colunas}">{$grupo['cards']}</div>
            </section>
HTML;
        $primeiro = false;
    }
    $colunasBotoes = $secao === 'planos' ? 'sm:grid-cols-2' : 'sm:grid-cols-2 lg:grid-cols-3';
    $rotulo = $secao === 'planos' ? 'Tipos de planos' : 'Tipos de produtos';
    $secoesCatalogo[$secao] = <<<HTML
        <div class="mt-6 grid gap-3 {$colunasBotoes}" role="group" aria-label="{$rotulo}">{$botoes}</div>
        <div aria-live="polite">{$paineis}</div>
HTML;
}

$nomeUsuario = escapar((string) ($usuario['nome_completo'] ?? ''));
$cpfUsuario = escapar((string) ($usuario['cpf'] ?? ''));
$emailUsuario = escapar((string) ($usuario['email'] ?? ''));
$telefoneUsuario = escapar((string) ($usuario['telefone'] ?? ''));
$nascimentoUsuario = escapar((string) ($usuario['data_nascimento'] ?? ''));
$nascimentoSomenteLeitura = $nascimentoUsuario !== '' ? 'readonly' : '';
$camposSomenteLeitura = $usuario !== null ? 'readonly' : '';
$camposObrigatorios = $usuario === null ? 'required' : '';
$preferenciaContatoMarcada = $usuario !== null && (int) ($usuario['aceita_contato_comercial'] ?? 0) === 1 ? 'checked' : '';
$avisoSessao = $usuario !== null
    ? '<p class="rounded-xl bg-marca-clara p-4 text-sm text-marca-primaria">Compra vinculada à sua conta. Confira os dados cadastrados no portal.</p>'
    : '';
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
$urlEcommerce = escapar(APP_URL_BASE . '/ecommerce/');
$textoPortal = $usuario !== null ? 'Meu portal' : 'Acessar portal';
$csrfEscapado = escapar($csrf);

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
        <button type="button" id="voltar-catalogo" class="mb-6 text-sm font-semibold text-marca-primaria hover:underline"><i class="fa-solid fa-arrow-left mr-2" aria-hidden="true"></i>Voltar aos produtos</button>
        <div class="mb-8">
            <p class="text-xs font-bold uppercase tracking-widest text-marca-destaque">Checkout demonstrativo</p>
            <h1 class="mt-2 text-3xl font-bold text-marca-primaria">Revise sua compra</h1>
            <p class="mt-2 text-sm text-gray-600">Informe os dados do comprador para registrar a simulação.</p>
        </div>
        <div class="grid items-start gap-6 lg:grid-cols-3">
            <form id="formulario-checkout" class="space-y-5 rounded-2xl border border-gray-100 bg-white p-5 shadow-sm sm:p-8 lg:col-span-2">
                {$avisoSessao}
                <input type="hidden" name="csrf" value="{$csrfEscapado}">
                <input type="hidden" name="id_produto" id="id-produto-selecionado" value="">
                <div>
                    <label for="nome-comprador" class="mb-2 block text-sm font-medium text-gray-700">Nome completo</label>
                    <input id="nome-comprador" name="nome" {$camposObrigatorios} maxlength="255" autocomplete="name" value="{$nomeUsuario}" {$camposSomenteLeitura} class="w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-3 text-sm">
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="cpf-comprador" class="mb-2 block text-sm font-medium text-gray-700">CPF</label>
                        <input id="cpf-comprador" name="cpf" required inputmode="numeric" autocomplete="off" maxlength="14" value="{$cpfUsuario}" {$camposSomenteLeitura} class="w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-3 text-sm">
                    </div>
                    <div>
                        <label for="telefone-comprador" class="mb-2 block text-sm font-medium text-gray-700">Telefone</label>
                        <input id="telefone-comprador" name="telefone" {$camposObrigatorios} type="tel" maxlength="25" autocomplete="tel" value="{$telefoneUsuario}" {$camposSomenteLeitura} class="w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-3 text-sm">
                    </div>
                </div>
                <div>
                    <label for="email-comprador" class="mb-2 block text-sm font-medium text-gray-700">E-mail</label>
                    <input id="email-comprador" name="email" {$camposObrigatorios} type="email" maxlength="120" autocomplete="email" value="{$emailUsuario}" {$camposSomenteLeitura} class="w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-3 text-sm">
                </div>
                <fieldset id="dados-plano" hidden disabled class="space-y-5 border-t border-gray-100 pt-5">
                    <legend class="sr-only">Dados do plano e dependentes</legend>
                    <div>
                        <label for="nascimento-titular" class="mb-2 block text-sm font-medium text-gray-700">Data de nascimento do titular</label>
                        <input id="nascimento-titular" name="nascimento_titular" type="date" required value="{$nascimentoUsuario}" {$nascimentoSomenteLeitura} class="w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-3 text-sm">
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-marca-primaria">Dependentes</h2>
                        <p id="ajuda-dependentes" class="mt-1 text-sm text-gray-600"></p>
                    </div>
                    <div id="lista-dependentes" class="space-y-4"></div>
                    <button id="adicionar-dependente" type="button" class="rounded-xl border border-marca-primaria px-4 py-3 text-sm font-bold text-marca-primaria disabled:opacity-50">Adicionar dependente</button>
                </fieldset>
                <fieldset id="dados-entrega" hidden disabled class="space-y-5 border-t border-gray-100 pt-5">
                    <legend class="sr-only">Dados de entrega</legend>
                    <h2 class="text-lg font-bold text-marca-primaria">Dados de entrega</h2>
                    <div>
                        <label for="endereco-entrega" class="mb-2 block text-sm font-medium text-gray-700">Endereço de entrega</label>
                        <textarea id="endereco-entrega" name="endereco_entrega" required maxlength="250" rows="2" placeholder="Rua, número, complemento, bairro e cidade" class="w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-3 text-sm"></textarea>
                    </div>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div><label for="data-velorio" class="mb-2 block text-sm font-medium text-gray-700">Data do velório</label><input id="data-velorio" name="data_velorio" type="date" required class="w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-3 text-sm"></div>
                        <div><label for="hora-velorio" class="mb-2 block text-sm font-medium text-gray-700">Horário do velório</label><input id="hora-velorio" name="hora_velorio" type="time" required class="w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-3 text-sm"></div>
                    </div>
                    <p id="ajuda-entrega" class="text-sm text-gray-600"></p>
                </fieldset>
                <label class="flex items-start gap-3 text-sm text-gray-600">
                    <input type="hidden" name="aceita_contato_comercial" value="0">
                    <input type="checkbox" name="aceita_contato_comercial" value="1" {$preferenciaContatoMarcada} class="mt-1 h-4 w-4 accent-marca-primaria">
                    <span>Autorizo o recebimento de novidades e informações comerciais do Campo Santo Familiar. Posso alterar essa preferência em compras futuras.</span>
                </label>
                <div id="erro-checkout" role="alert" hidden class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"></div>
                <button id="confirmar-compra" type="submit" class="w-full rounded-xl bg-marca-primaria px-5 py-4 text-sm font-bold text-white transition hover:bg-marca-secundaria">Confirmar simulação</button>
                <p class="text-center text-xs leading-5 text-gray-500">Nenhuma cobrança, contrato ou pedido real será criado. O registro serve apenas para testar o fluxo do portal.</p>
            </form>

            <aside class="space-y-4 rounded-2xl border border-gray-100 bg-white p-6 shadow-sm">
                <h2 class="font-bold text-gray-800">Resumo</h2>
                <div id="resumo-produto" class="text-sm text-gray-600"></div>
                <div id="login-necessario" hidden class="space-y-3 border-t border-gray-100 pt-4">
                    <p class="text-sm font-semibold text-marca-primaria">Este CPF já possui acesso ao portal. Entre para continuar a compra.</p>
                    <div>
                        <label for="senha-portal" class="mb-2 block text-sm font-medium text-gray-700">Senha do portal</label>
                        <input id="senha-portal" type="password" autocomplete="current-password" class="w-full rounded-xl border border-gray-200 bg-gray-50 px-3 py-3 text-sm">
                    </div>
                    <div id="erro-login" role="alert" hidden class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"></div>
                    <button id="entrar-continuar" type="button" class="w-full rounded-xl border border-marca-primaria px-4 py-3 text-sm font-bold text-marca-primaria hover:bg-marca-clara">Entrar e continuar</button>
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
    document.getElementById('erro-checkout').hidden = true;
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
    item.innerHTML = '<legend class="px-1 font-bold text-marca-primaria"></legend>' +
        '<label class="block text-sm">Nome completo<input name="' + prefixo + '[nome]" required maxlength="255" class="mt-2 w-full rounded-xl border border-gray-200 p-3"></label>' +
        '<div class="grid gap-4 sm:grid-cols-2">' +
        '<label class="block text-sm">CPF<input name="' + prefixo + '[cpf]" required maxlength="14" inputmode="numeric" class="mt-2 w-full rounded-xl border border-gray-200 p-3"></label>' +
        '<label class="block text-sm">Data de nascimento<input name="' + prefixo + '[data_nascimento]" required type="date" class="mt-2 w-full rounded-xl border border-gray-200 p-3"></label>' +
        '<label class="block text-sm">Parentesco<select name="' + prefixo + '[parentesco]" required class="mt-2 w-full rounded-xl border border-gray-200 p-3">' +
        '<option value="">Selecione</option><option value="pai">Pai</option><option value="mae">Mãe</option><option value="conjuge">Cônjuge</option><option value="filho">Filho</option><option value="filha">Filha</option><option value="sogro">Sogro</option><option value="sogra">Sogra</option><option value="neto">Neto</option><option value="neta">Neta</option><option value="bisneto">Bisneto</option><option value="bisneta">Bisneta</option><option value="irmao">Irmão</option><option value="irma">Irmã</option><option value="sobrinho">Sobrinho</option><option value="sobrinha">Sobrinha</option></select></label></div>' +
        '<label class="flex items-center gap-2 text-sm"><input type="radio" name="responsavel_financeiro" value="' + indice + '" required> Responsável financeiro</label>' +
        '<button type="button" data-remover class="text-sm font-semibold text-red-700 disabled:opacity-50">Remover dependente</button>';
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

function mostrarErro(seletor, mensagem) {
    const elemento = document.querySelector(seletor);
    elemento.textContent = mensagem;
    elemento.hidden = false;
}

document.querySelectorAll('[data-comprar-produto]').forEach(botao => {
    botao.addEventListener('click', () => selecionarProduto(botao.dataset.comprarProduto));
});

document.querySelectorAll('[data-secao-catalogo]').forEach(botao => {
    botao.addEventListener('click', () => {
        const secao = botao.dataset.secaoCatalogo;
        document.querySelectorAll('[data-secao-catalogo="' + secao + '"]').forEach(opcao => {
            const ativa = opcao === botao;
            opcao.setAttribute('aria-pressed', String(ativa));
            opcao.className = 'overflow-hidden rounded-2xl border-2 text-left transition ' + (ativa
                ? 'border-marca-primaria bg-marca-primaria text-white'
                : 'border-transparent bg-white text-marca-primaria hover:border-marca-primaria/30');
        });
        document.querySelectorAll('[data-grupo-catalogo="' + secao + '"]').forEach(painel => {
            painel.hidden = painel.id !== botao.dataset.painelCatalogo;
        });
    });
});

document.querySelectorAll('[data-filtro-classe]').forEach(botao => {
    botao.addEventListener('click', () => {
        const painel = botao.closest('[data-grupo-catalogo]');
        painel.querySelectorAll('[data-filtro-classe]').forEach(opcao => {
            const ativa = opcao === botao;
            opcao.setAttribute('aria-pressed', String(ativa));
            opcao.className = 'rounded-full border px-4 py-2 text-sm font-semibold ' + (ativa
                ? 'border-marca-primaria bg-marca-primaria text-white'
                : 'border-gray-200 bg-white text-marca-primaria');
        });
        painel.querySelectorAll('[data-classe-produto]').forEach(card => {
            const visivel = botao.dataset.filtroClasse === '0' || card.dataset.classeProduto === botao.dataset.filtroClasse;
            card.hidden = !visivel;
            card.classList.toggle('flex', visivel);
            card.classList.toggle('hidden', !visivel);
        });
    });
});

document.getElementById('voltar-catalogo').addEventListener('click', () => mostrarTelaLoja('catalogo'));

document.getElementById('formulario-checkout').addEventListener('submit', evento => {
    evento.preventDefault();
    const formulario = evento.currentTarget;
    const botao = document.getElementById('confirmar-compra');
    const dados = new FormData(formulario);
    botao.disabled = true;
    botao.textContent = 'Registrando simulação...';
    document.getElementById('erro-checkout').hidden = true;

    $.ajax({
        url: URL_BASE + '/ecommerce/finalizar.php',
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
        mostrarErro('#erro-checkout', retorno.mensagem || 'Não foi possível registrar a simulação. Tente novamente.');
    }).always(() => {
        botao.disabled = false;
        botao.textContent = 'Confirmar simulação';
    });
});

document.getElementById('entrar-continuar').addEventListener('click', () => {
    const botao = document.getElementById('entrar-continuar');
    const erro = document.getElementById('erro-login');
    const cpf = document.getElementById('cpf-comprador').value;
    const senha = document.getElementById('senha-portal').value;
    erro.hidden = true;
    if (!senha) {
        mostrarErro('#erro-login', 'Informe sua senha do portal.');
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
        mostrarErro('#erro-login', retorno.mensagem || 'Não foi possível validar o acesso.');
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
