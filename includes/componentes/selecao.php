<?php

function grupoFiltros(string $rotulo, string $alvo, array $opcoes, string $selecionado, string $classe = '', string $valorTodos = '0'): string
{
    if (!array_key_exists($selecionado, $opcoes)) {
        throw new InvalidArgumentException('O filtro selecionado deve estar entre as opções.');
    }
    $pagina = Pagina::atual();
    if ($pagina === null) {
        throw new LogicException('Crie uma página antes de usar o grupo de filtros.');
    }
    $html = '';
    foreach ($opcoes as $valor => $texto) {
        $ativo = (string) $valor === $selecionado;
        $estilo = $ativo
            ? 'border-marca-primaria bg-marca-primaria text-white'
            : 'border-gray-200 bg-white text-marca-primaria';
        $html .= '<button' . montarAtributos([
            'type' => 'button', 'data-filtro-valor' => (string) $valor,
            'aria-pressed' => $ativo ? 'true' : 'false',
            'class' => 'rounded-full border px-4 py-2 text-sm font-semibold ' . $estilo,
        ]) . '>' . escapar($texto) . '</button>';
    }

    $pagina->js(<<<'JS'
        document.querySelectorAll('[data-grupo-filtros]').forEach(grupo => {
            function aplicarFiltro(botao) {
                const alvo = document.getElementById(grupo.getAttribute('aria-controls'));
                if (!alvo) {
                    console.error('Alvo do grupo de filtros não encontrado.');
                    return;
                }
                grupo.querySelectorAll('[data-filtro-valor]').forEach(opcao => {
                    const ativa = opcao === botao;
                    opcao.setAttribute('aria-pressed', String(ativa));
                    opcao.className = 'rounded-full border px-4 py-2 text-sm font-semibold ' + (ativa
                        ? 'border-marca-primaria bg-marca-primaria text-white'
                        : 'border-gray-200 bg-white text-marca-primaria');
                });
                alvo.querySelectorAll('[data-item-filtro]').forEach(item => {
                    const visivel = botao.dataset.filtroValor === grupo.dataset.filtroTodos || item.dataset.itemFiltro === botao.dataset.filtroValor;
                    if (!('filtroFlex' in item.dataset)) item.dataset.filtroFlex = String(item.classList.contains('flex'));
                    item.hidden = !visivel;
                    item.classList.toggle('hidden', !visivel);
                    if (item.dataset.filtroFlex === 'true') item.classList.toggle('flex', visivel);
                });
            }
            grupo.addEventListener('click', evento => {
                const botao = evento.target.closest('[data-filtro-valor]');
                if (!botao || botao.parentElement !== grupo) return;
                aplicarFiltro(botao);
            });
            aplicarFiltro(grupo.querySelector('[data-filtro-valor][aria-pressed="true"]'));
        });
JS, 'componente-grupo-filtros');

    return '<div' . montarAtributos([
        'data-grupo-filtros' => true, 'data-filtro-todos' => $valorTodos, 'role' => 'group', 'aria-label' => $rotulo, 'aria-controls' => $alvo,
        'class' => trim('flex flex-wrap gap-2 ' . $classe),
    ]) . '>' . $html . '</div>';
}

function seletorCategorias(string $rotulo, array $opcoes, string $classe = ''): string
{
    $pagina = Pagina::atual();
    if ($pagina === null) {
        throw new LogicException('Crie uma página antes de usar o seletor de categorias.');
    }
    if (count(array_filter($opcoes, static fn (array $opcao): bool => ($opcao['ativo'] ?? false) === true)) !== 1) {
        throw new InvalidArgumentException('O seletor de categorias deve ter exatamente uma opção ativa.');
    }
    $html = '';
    foreach ($opcoes as $opcao) {
        $ativo = $opcao['ativo'];
        $estilo = $ativo
            ? 'border-marca-primaria bg-marca-primaria text-white'
            : 'border-transparent bg-white text-marca-primaria hover:border-marca-primaria/30';
        $nome = escapar($opcao['nome']);
        $imagem = $opcao['imagem'] ?? '';
        $conteudo = $imagem !== ''
            ? '<span class="flex items-center justify-between"><span class="px-5 font-bold">' . $nome . '</span><img'
                . montarAtributos(['src' => $imagem, 'alt' => '', 'class' => 'h-24 w-36 object-cover']) . '></span>'
            : '<span class="flex items-center gap-3 p-5"><i class="' . escapar($opcao['icone']) . ' text-2xl" aria-hidden="true"></i><span class="font-bold">' . $nome . '</span></span>';
        $html .= '<button' . montarAtributos([
            'type' => 'button', 'data-painel-categoria' => $opcao['painel'],
            'aria-pressed' => $ativo ? 'true' : 'false', 'aria-controls' => $opcao['painel'],
            'class' => 'overflow-hidden rounded-2xl border-2 text-left transition ' . $estilo,
        ]) . '>' . $conteudo . '</button>';
    }

    $pagina->js(<<<'JS'
        document.querySelectorAll('[data-seletor-categorias]').forEach(grupo => {
            grupo.addEventListener('click', evento => {
                const botao = evento.target.closest('[data-painel-categoria]');
                if (!botao || botao.parentElement !== grupo) return;
                const opcoes = grupo.querySelectorAll('[data-painel-categoria]');
                if ([...opcoes].some(opcao => !document.getElementById(opcao.dataset.painelCategoria))) {
                    console.error('Painel do seletor de categorias não encontrado.');
                    return;
                }
                opcoes.forEach(opcao => {
                    const ativa = opcao === botao;
                    opcao.setAttribute('aria-pressed', String(ativa));
                    opcao.className = 'overflow-hidden rounded-2xl border-2 text-left transition ' + (ativa
                        ? 'border-marca-primaria bg-marca-primaria text-white'
                        : 'border-transparent bg-white text-marca-primaria hover:border-marca-primaria/30');
                    document.getElementById(opcao.dataset.painelCategoria).hidden = !ativa;
                });
            });
        });
JS, 'componente-seletor-categorias');

    return '<div' . montarAtributos([
        'data-seletor-categorias' => true, 'role' => 'group', 'aria-label' => $rotulo,
        'class' => trim('grid gap-3 ' . $classe),
    ]) . '>' . $html . '</div>';
}
