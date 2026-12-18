{{-- Campos do cadastro do cliente: usados no "Novo cliente" e na aba Cadastro. --}}
@php($v = fn ($campo) => old($campo, $orgao?->{$campo}))
<fieldset>
    <legend>Identificação</legend>
    <div class="grade2">
        <div class="campo"><label for="nome">Nome (razão social) <span class="obrigatorio" aria-hidden="true">*</span></label><input id="nome" name="nome" value="{{ $v('nome') }}" required maxlength="180"></div>
        <div class="campo"><label for="nome_curto">Nome curto</label><input id="nome_curto" name="nome_curto" value="{{ $v('nome_curto') }}" maxlength="80"></div>
        <div class="campo"><label for="sigla">Sigla <span class="obrigatorio" aria-hidden="true">*</span></label><input id="sigla" name="sigla" value="{{ $v('sigla') }}" required maxlength="20" aria-describedby="sigla-ajuda"><p id="sigla-ajuda" class="ajuda">Letras, números e hífen. Ex.: ROS, CMROS.</p></div>
        <div class="campo"><label for="tipo">Tipo</label>
            <select id="tipo" name="tipo">@foreach (\App\Models\Orgao::TIPOS as $t)<option value="{{ $t }}" @selected($v('tipo') === $t)>{{ ['prefeitura' => 'Prefeitura', 'camara' => 'Câmara municipal', 'autarquia' => 'Autarquia'][$t] }}</option>@endforeach</select></div>
        <div class="campo"><label for="cnpj">CNPJ</label><input id="cnpj" name="cnpj" value="{{ $v('cnpj') }}" maxlength="18" inputmode="numeric"></div>
        <div class="campo"><label for="uf">UF <span class="obrigatorio" aria-hidden="true">*</span></label><input id="uf" name="uf" value="{{ $v('uf') }}" required maxlength="2"></div>
        <div class="campo"><label for="municipio">Município</label><input id="municipio" name="municipio" value="{{ $v('municipio') }}" maxlength="120"></div>
        <div class="campo"><label for="codigo_ibge">Código IBGE do município</label><input id="codigo_ibge" name="codigo_ibge" value="{{ $v('codigo_ibge') }}" maxlength="7" inputmode="numeric"></div>
        <div class="campo"><label for="endereco_acesso">Endereço de acesso</label><input id="endereco_acesso" name="endereco_acesso" value="{{ $v('endereco_acesso') }}" maxlength="120" aria-describedby="endereco-ajuda"><p id="endereco-ajuda" class="ajuda">Endereço próprio do cliente. Ex.: rosario.acervium.com.br. Preenchido, os usuários do cliente só entram por ele (o DNS precisa estar ativo antes).</p></div>
    </div>
</fieldset>
<fieldset>
    <legend>Levantamento do acervo</legend>
    <div class="grade2">
        <div class="campo"><label for="caixas_estimadas">Caixas estimadas</label><input id="caixas_estimadas" name="caixas_estimadas" type="number" min="0" value="{{ $v('caixas_estimadas') }}"></div>
        <div class="campo"><label for="metros_lineares">Metros lineares</label><input id="metros_lineares" name="metros_lineares" type="number" min="0" step="0.01" value="{{ $v('metros_lineares') }}"></div>
        <div class="campo"><label for="paginas_estimadas">Páginas estimadas</label><input id="paginas_estimadas" name="paginas_estimadas" type="number" min="0" value="{{ $v('paginas_estimadas') }}"></div>
    </div>
</fieldset>
<p class="ajuda"><span class="obrigatorio" aria-hidden="true">*</span> Campo obrigatório.</p>
