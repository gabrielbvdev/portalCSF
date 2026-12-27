<?php

/**
 * Campo de formulário com rótulo e, opcionalmente, ícone.
 * Com $alternarSenha (tipo password) aparece o botão de mostrar/ocultar senha, com o JS já registrado na página.
 */
function campo(
    string $nome,
    string $rotulo,
    string $tipo = 'text',
    string $icone = '',
    string $placeholder = '',
    string $autocomplete = '',
    bool $obrigatorio = true,
    string $id = '',
    bool $alternarSenha = false,
    ?int $minimo = null,
    string $modoEntrada = '',
    array $atributos = [],
    string $classeInput = '',
    bool $envolverInput = true
): string {
    $id = $id !== '' ? $id : $nome;
    if (!$envolverInput && ($icone !== '' || $alternarSenha)) {
        throw new InvalidArgumentException('Campo sem contêiner não pode usar ícone ou alternância de senha.');
    }

    $classesInput = 'w-full rounded-xl border border-gray-200 bg-gray-50 py-3 text-sm text-gray-800 focus:border-marca-primaria focus:outline-none focus:ring-2 focus:ring-marca-primaria/20';
    $classesInput .= $icone !== '' ? ' pl-10' : ' pl-3';
    $classesInput .= $alternarSenha ? ' pr-10' : ' pr-3';

    if ($classeInput !== '') {
        $classesInput = $classeInput;
    }

    $input = '<input' . montarAtributos([
        'id' => $id,
        'name' => $nome,
        'type' => $tipo,
        'inputmode' => $modoEntrada ?: null,
        'autocomplete' => $autocomplete ?: null,
        'placeholder' => $placeholder ?: null,
        'minlength' => $minimo,
        'class' => $classesInput,
        'required' => $obrigatorio,
    ] + $atributos) . '>';

    $iconeHtml = $icone !== ''
        ? '<span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-gray-500"><i class="' . escapar($icone) . '"></i></span>'
        : '';

    $alternarHtml = '';
    if ($alternarSenha) {
        $alternarHtml = '<button type="button" data-alternar-senha="' . escapar($id) . '" class="absolute inset-y-0 right-0 flex items-center pr-3 text-gray-500 transition hover:text-marca-primaria" aria-label="Mostrar senha"><i class="fa-regular fa-eye"></i></button>';

        Pagina::atual()?->js(<<<'JS'
            $(document).on('click', '[data-alternar-senha]', function () {
                const $campo = $('#' + $(this).data('alternar-senha'));
                $campo.attr('type', $campo.attr('type') === 'password' ? 'text' : 'password');
                $(this).find('i').toggleClass('fa-eye fa-eye-slash');
            });
JS, 'componente-alternar-senha');
    }

    return '<div>'
        . '<label for="' . escapar($id) . '" class="mb-2 block text-sm font-medium text-gray-700">' . escapar($rotulo) . '</label>'
        . ($envolverInput ? '<div class="relative">' . $iconeHtml . $input . $alternarHtml . '</div>' : $iconeHtml . $input . $alternarHtml)
        . '</div>';
}

function areaTexto(string $nome, string $rotulo, string $id = '', array $atributos = []): string
{
    $id = $id !== '' ? $id : $nome;
    return '<div><label for="' . escapar($id) . '" class="mb-2 block text-sm font-medium text-gray-700">'
        . escapar($rotulo) . '</label><textarea'
        . montarAtributos(['id' => $id, 'name' => $nome] + $atributos)
        . '></textarea></div>';
}

function selecao(
    string $nome,
    string $rotulo,
    array $opcoes,
    string $selecionado = '',
    string $id = '',
    bool $obrigatorio = false,
    array $atributos = []
): string {
    $id = $id !== '' ? $id : $nome;
    $htmlOpcoes = '';
    foreach ($opcoes as $valor => $texto) {
        $htmlOpcoes .= '<option' . montarAtributos([
            'value' => (string) $valor,
            'selected' => (string) $valor === $selecionado,
        ]) . '>' . escapar($texto) . '</option>';
    }

    return '<div><label for="' . escapar($id) . '" class="mb-2 block text-sm font-medium text-gray-700">'
        . escapar($rotulo) . '</label><select' . montarAtributos([
            'id' => $id, 'name' => $nome, 'required' => $obrigatorio,
        ] + $atributos) . '>' . $htmlOpcoes . '</select></div>';
}

function opcao(
    string $nome,
    string $rotulo,
    string $valor,
    string $tipo = 'checkbox',
    bool $marcado = false,
    bool $obrigatorio = false,
    array $atributos = [],
    string $classe = 'flex items-center gap-2 text-sm'
): string {
    if (!in_array($tipo, ['checkbox', 'radio'], true)) {
        throw new InvalidArgumentException('O tipo de opção deve ser checkbox ou radio.');
    }
    return '<label' . montarAtributos(['class' => $classe]) . '><input' . montarAtributos([
        'type' => $tipo, 'name' => $nome, 'value' => $valor,
        'checked' => $marcado, 'required' => $obrigatorio,
    ] + $atributos) . '><span>' . escapar($rotulo) . '</span></label>';
}
