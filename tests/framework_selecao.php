<?php

class Pagina
{
    private static ?self $atual = null;
    public array $scripts = [];

    public function __construct()
    {
        self::$atual = $this;
    }

    public static function atual(): ?self
    {
        return self::$atual;
    }

    public function js(string $conteudo, ?string $chave = null): void
    {
        $this->scripts[$chave] = $conteudo;
    }
}

require dirname(__DIR__) . '/includes/componentes/base.php';
require dirname(__DIR__) . '/includes/componentes/campo.php';
require dirname(__DIR__) . '/includes/componentes/botao.php';
require dirname(__DIR__) . '/includes/componentes/elementos.php';
require dirname(__DIR__) . '/includes/componentes/selecao.php';

function conferir(bool $condicao, string $caso): void
{
    if (!$condicao) throw new RuntimeException('Falha: ' . $caso);
}

$select = selecao('vinculo', 'Parentesco <', ['' => 'Selecione', 'a"' => 'Mãe & pai'], 'a"', obrigatorio: true);
conferir(str_contains($select, 'Parentesco &lt;') && str_contains($select, 'value="a&quot;" selected')
    && str_contains($select, 'Mãe &amp; pai') && str_contains($select, ' required'), 'select e dados escapados');
$checkbox = opcao('contato', 'Desejo & aceito', '1', marcado: true);
$radio = opcao('responsavel', 'Titular', '2', tipo: 'radio', obrigatorio: true);
conferir(str_contains($checkbox, 'type="checkbox"') && str_contains($checkbox, ' checked')
    && str_contains($checkbox, 'Desejo &amp; aceito'), 'checkbox');
conferir(str_contains($radio, 'type="radio"') && str_contains($radio, ' required'), 'radio');
try {
    opcao('erro', 'Erro', '1', tipo: 'text');
    throw new RuntimeException('Tipo inválido não foi rejeitado.');
} catch (InvalidArgumentException $erro) {
}

conferir(str_contains(botao('Avançar', 'contorno'), 'border-marca-primaria'), 'botão com contorno');
conferir(str_contains(botao('Remover', 'link-perigo'), 'text-red-700'), 'botão de remoção');
conferir(str_contains(alerta('erro'), 'class="hidden '), 'alerta padrão preservado');
conferir(str_contains(alerta('erro', ocultoPorAtributo: true), ' hidden'), 'alerta oculto por atributo');
conferir(str_contains(formulario('antigo', ''), ' novalidate'), 'formulário padrão preservado');
conferir(!str_contains(formulario('novo', '', validacaoNativa: true), 'novalidate'), 'validação nativa');
$card = cardImagem('/img?a=1&b=2', 'Foto', '<b>HTML</b>', titulo: 'Título &', descricao: 'Descrição <', etiqueta: 'Classe');
conferir(str_contains($card, 'Título &amp;') && str_contains($card, 'Descrição &lt;')
    && str_contains($card, '<b>HTML</b>') && str_contains($card, 'Classe'), 'conteúdo do card');

$pagina = new Pagina();
$filtros = grupoFiltros('Classe', 'grade', ['0' => 'Todas', '1' => 'Nobre &'], '0');
grupoFiltros('Classe', 'outra-grade', ['0' => 'Todas'], '0');
conferir(count($pagina->scripts) === 1 && str_contains($filtros, 'aria-controls="grade"')
    && str_contains($filtros, 'data-filtro-valor="1"') && str_contains($filtros, 'Nobre &amp;'), 'filtros independentes');
try {
    grupoFiltros('Classe', 'grade', ['0' => 'Todas'], '1');
    throw new RuntimeException('Filtro inválido não foi rejeitado.');
} catch (InvalidArgumentException $erro) {
}
$categorias = seletorCategorias('Tipos', [
    ['nome' => 'Coroas &', 'painel' => 'painel-1', 'ativo' => true, 'imagem' => '/teste?a=1&b=2', 'icone' => ''],
    ['nome' => 'Planos', 'painel' => 'painel-2', 'ativo' => false, 'imagem' => '', 'icone' => 'fa-solid fa-box'],
]);
conferir(count($pagina->scripts) === 2 && str_contains($categorias, 'aria-controls="painel-1"')
    && str_contains($categorias, 'Coroas &amp;') && str_contains($categorias, '/teste?a=1&amp;b=2')
    && str_contains($categorias, 'fa-solid fa-box'), 'categorias com imagem e ícone');
try {
    seletorCategorias('Tipos', [['ativo' => false]]);
    throw new RuntimeException('Seletor sem categoria ativa não foi rejeitado.');
} catch (InvalidArgumentException $erro) {
}

echo "Testes dos componentes aprovados.\n";
