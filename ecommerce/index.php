<?php
require_once dirname(__DIR__) . '/includes/framework.php';
require_once dirname(__DIR__) . '/includes/database.php';

if (isset($_SESSION['usuario_id']) && !empty($_SESSION['forcar_troca_senha'])) {
    header('Location: ' . APP_URL_BASE . '/dashboard/');
    exit;
}

$csrf = $_SESSION['ecommerce_csrf'] ?? bin2hex(random_bytes(32));
$_SESSION['ecommerce_csrf'] = $csrf;

try {
    $produtos = obterPdo()->query(
        'SELECT id, nome_produto, descricao, preco, modalidade_cobranca, imagem_url
         FROM produtos
         WHERE ativo = 1 AND exibir_loja = 1 AND modalidade_cobranca IS NOT NULL AND preco > 0
         ORDER BY nome_produto'
    )->fetchAll();
} catch (Throwable $erro) {
    error_log('Falha ao carregar o catálogo do e-commerce: ' . $erro->getMessage());
    http_response_code(503);
    $produtos = [];
    $erroCatalogo = 'Não foi possível carregar o catálogo. Verifique a conexão com o banco e se as migrações do e-commerce foram aplicadas.';
}

$usuario = null;
if (isset($_SESSION['usuario_id'])) {
    $resultadoUsuario = dbQuery(
        'SELECT id, cpf, nome_completo, email, telefone, aceita_contato_comercial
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
if (isset($_GET['retomar']) && $usuario !== null && isset($_SESSION['ecommerce_produto_pendente'])) {
    foreach ($produtos as $produto) {
        if ((int) $produto['id'] === (int) $_SESSION['ecommerce_produto_pendente']) {
            $produtoRetomado = $produto;
            break;
        }
    }
    if ($produtoRetomado === null) {
        unset($_SESSION['ecommerce_produto_pendente']);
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
$cardsProdutos = '';
foreach ($produtos as $produto) {
    $caminhoImagem = (string) ($produto['imagem_url'] ?? '');
    if (!preg_match('#^/nano/imagens/[A-Za-z0-9_-]+\.(?:svg|png|jpe?g|webp)$#i', $caminhoImagem)) {
        $caminhoImagem = '/assets/img/favicon-verde.png';
    }
    $imagem = escapar(APP_URL_BASE . $caminhoImagem);
    $id = (int) $produto['id'];
    $nome = escapar($produto['nome_produto']);
    $descricao = escapar($produto['descricao']);
    $preco = escapar('R$ ' . number_format((float) $produto['preco'], 2, ',', '.'));
    $rotuloPreco = $produto['modalidade_cobranca'] === 'recorrente' ? 'Valor mensal demonstrativo' : 'Valor demonstrativo';
    $periodo = $produto['modalidade_cobranca'] === 'recorrente' ? ' / mês' : '';

    $cardsProdutos .= <<<HTML
        <article class="flex flex-col overflow-hidden rounded-2xl border border-gray-100 bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-lg">
            <div class="h-52 overflow-hidden bg-white"><img src="{$imagem}" alt="Ilustração de {$nome}" class="h-full w-full object-cover"></div>
            <div class="flex flex-1 flex-col p-5">
                <h2 class="text-lg font-bold text-marca-primaria">{$nome}</h2>
                <p class="mt-2 flex-1 text-sm leading-6 text-gray-600">{$descricao}</p>
                <div class="mt-5 border-t border-gray-100 pt-4">
                    <span class="text-xs text-gray-500">{$rotuloPreco}</span>
                    <p class="mt-1 font-serif text-2xl font-semibold text-marca-primaria">{$preco}<span class="font-sans text-xs font-normal text-gray-500">{$periodo}</span></p>
                </div>
                <button type="button" data-comprar-produto="{$id}" class="mt-5 w-full rounded-xl bg-marca-primaria px-4 py-3 text-sm font-bold text-white transition hover:bg-marca-secundaria">
                    Continuar <i class="fa-solid fa-arrow-right ml-1" aria-hidden="true"></i>
                </button>
            </div>
        </article>
HTML;
}

$nomeUsuario = escapar((string) ($usuario['nome_completo'] ?? ''));
$cpfUsuario = escapar((string) ($usuario['cpf'] ?? ''));
$emailUsuario = escapar((string) ($usuario['email'] ?? ''));
$telefoneUsuario = escapar((string) ($usuario['telefone'] ?? ''));
$camposSomenteLeitura = $usuario !== null ? 'readonly' : '';
$camposObrigatorios = $usuario === null ? 'required' : '';
$preferenciaContatoMarcada = $usuario !== null && (int) ($usuario['aceita_contato_comercial'] ?? 0) === 1 ? 'checked' : '';
$avisoSessao = $usuario !== null
    ? '<p class="rounded-xl bg-marca-clara p-4 text-sm text-marca-primaria">Compra vinculada à sua conta. Confira os dados cadastrados no portal.</p>'
    : '';
$conteudoCatalogo = isset($erroCatalogo)
    ? '<div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-5 text-sm text-red-700">' . escapar($erroCatalogo) . '</div>'
    : ($cardsProdutos !== ''
        ? '<div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">' . $cardsProdutos . '</div>'
        : '<p class="rounded-xl border border-gray-200 bg-white p-6 text-gray-600">Nenhum produto está disponível na loja no momento.</p>');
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
        <div class="overflow-hidden rounded-3xl bg-marca-primaria px-6 py-10 text-white shadow-xl sm:px-10 sm:py-14">
            <p class="text-xs font-bold uppercase tracking-[0.2em] text-marca-destaque">Cuidado em todos os momentos</p>
            <h1 class="mt-4 max-w-3xl text-3xl font-bold leading-tight sm:text-5xl">Produtos e serviços para cuidar de quem você ama.</h1>
            <p class="mt-4 max-w-2xl text-sm leading-7 text-white/80 sm:text-base">Conheça as opções do Campo Santo Familiar. Nesta etapa, todo o checkout é uma simulação: nenhum pagamento ou contratação será realizado.</p>
        </div>
        <div class="mb-5 mt-10">
            <h2 class="text-2xl font-bold text-marca-primaria">Todos os produtos</h2>
            <p class="mt-2 text-sm text-gray-600">Os preços exibidos são demonstrativos e precisam ser confirmados antes do lançamento.</p>
        </div>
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
        'modalidade' => (string) $produto['modalidade_cobranca'],
    ], $produtos),
    JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
);
$produtoRetomadoId = $produtoRetomado ? (int) $produtoRetomado['id'] : 0;
$pedidoJson = $pedidoConcluido ? json_encode([
    'id' => (int) $pedidoConcluido['id'],
    'nome' => (string) $pedidoConcluido['nome_produto'],
    'valor' => (float) $pedidoConcluido['valor_total'],
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) : 'null';

$pagina->js(<<<JS
const produtosLoja = {$catalogoJson};
const produtoRetomadoId = {$produtoRetomadoId};
const pedidoConcluido = {$pedidoJson};
let produtoSelecionado = null;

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
    const recorrente = produtoSelecionado.modalidade === 'recorrente';
    document.getElementById('resumo-produto').innerHTML =
        '<p class="font-bold text-marca-primaria">' + escaparLoja(produtoSelecionado.nome) + '</p>' +
        '<p class="mt-2 text-xs text-gray-500">' + (recorrente ? 'Mensalidade demonstrativa' : 'Compra demonstrativa') + '</p>' +
        '<p class="mt-3 font-serif text-2xl font-semibold text-marca-primaria">' + formatarPreco(produtoSelecionado.preco) +
        (recorrente ? '<span class="font-sans text-xs font-normal text-gray-500"> / mês</span>' : '') + '</p>' +
        '<p class="mt-2 text-xs leading-5 text-gray-500">Na simulação, esse é apenas o valor de referência. Não haverá cobrança.</p>';
    document.getElementById('erro-checkout').hidden = true;
    document.getElementById('login-necessario').hidden = true;
    document.getElementById('senha-portal').value = '';
    mostrarTelaLoja('checkout');
}

function mostrarErro(seletor, mensagem) {
    const elemento = document.querySelector(seletor);
    elemento.textContent = mensagem;
    elemento.hidden = false;
}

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
}
JS);

$pagina->exibir();
