@extends('layouts.app')

@section('titulo', $modo === 'criar' ? 'Novo usuário' : 'Editar usuário')

@section('conteudo')
<section class="usuarios" aria-labelledby="titulo-form">
    <h1 id="titulo-form">{{ $modo === 'criar' ? 'Novo usuário' : 'Editar usuário' }}</h1>
    <p class="ajuda">
        @if ($modo === 'criar')
            Ao salvar, o usuário recebe um link por e-mail para criar a própria senha.
        @else
            Para trocar a senha, use "Enviar link de senha" na lista de usuários. O e-mail não pode ser alterado aqui.
        @endif
    </p>

    <form method="post" action="{{ $modo === 'criar' ? route('usuarios.salvar') : route('usuarios.atualizar', $usuario) }}" novalidate>
        @csrf
        @if ($modo === 'editar')
            @method('PUT')
        @endif

        <div class="campo">
            <label for="name">Nome</label>
            <input id="name" name="name" type="text" value="{{ old('name', $usuario->name) }}" required maxlength="120"
                   @error('name') aria-invalid="true" aria-describedby="erro-name" @enderror>
            @error('name')<p id="erro-name" class="erro" role="alert">{{ $message }}</p>@enderror
        </div>

        <div class="campo">
            <label for="email">E-mail institucional</label>
            <input id="email" name="email" type="email" value="{{ old('email', $usuario->email) }}" maxlength="190"
                   {{ $modo === 'criar' ? 'required' : 'readonly' }}
                   @error('email') aria-invalid="true" aria-describedby="erro-email" @enderror>
            @error('email')<p id="erro-email" class="erro" role="alert">{{ $message }}</p>@enderror
        </div>

        <div class="campo">
            <label for="perfil">Perfil</label>
            <select id="perfil" name="perfil" required>
                @foreach ($perfis as $perfil)
                    <option value="{{ $perfil }}" @selected(old('perfil', $usuario->perfil) === $perfil)>
                        {{ config('acervium.perfis.'.$perfil.'.papel', $perfil) }}
                    </option>
                @endforeach
            </select>
            @error('perfil')<p class="erro" role="alert">{{ $message }}</p>@enderror
        </div>

        <div class="campo">
            <label for="fundo_id">Secretaria</label>
            <select id="fundo_id" name="fundo_id">
                <option value="">Todas</option>
                @foreach ($fundos as $fundo)
                    <option value="{{ $fundo->id }}" @selected((string) old('fundo_id', $usuario->fundo_id) === (string) $fundo->id)>
                        {{ $fundo->nome_curto }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="campo">
            <label><input type="checkbox" name="ativo" value="1" @checked(old('ativo', $usuario->ativo))> Usuário ativo</label>
        </div>

        <div class="acoes">
            <button type="submit" class="botao">Salvar</button>
            <a href="{{ route('usuarios') }}">Cancelar</a>
        </div>
    </form>
</section>
@endsection
