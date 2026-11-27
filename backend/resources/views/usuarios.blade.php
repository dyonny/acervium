@extends('layouts.app')

@section('titulo', 'Usuários')

@section('conteudo')
<section class="usuarios" aria-labelledby="titulo-usuarios">
    <h1 id="titulo-usuarios">Usuários</h1>
    <p class="ajuda">
        Cadastre, altere ou desative usuários. Quem é cadastrado recebe um link por e-mail para criar a própria senha.
    </p>

    @if (session('status'))
        <p class="entrada-aviso" role="status">{{ session('status') }}</p>
    @endif

    <p><a class="botao" href="{{ route('usuarios.novo') }}">Novo usuário</a></p>

    <div class="tabela-rolavel">
        <table class="tabela">
            <caption class="sr">Usuários cadastrados</caption>
            <thead>
                <tr>
                    <th scope="col">Nome</th>
                    <th scope="col">E-mail</th>
                    <th scope="col">Perfil</th>
                    <th scope="col">Papel</th>
                    <th scope="col">Secretaria</th>
                    <th scope="col">Situação</th>
                    <th scope="col">Ações</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($usuarios as $usuario)
                    <tr>
                        <td>{{ $usuario->name }}</td>
                        <td>{{ $usuario->email }}</td>
                        <td>{{ $usuario->perfil }}</td>
                        <td>{{ config('acervium.perfis.'.$usuario->perfil.'.papel', $usuario->perfil) }}</td>
                        <td>{{ $usuario->fundo?->nome_curto ?? 'Todas' }}</td>
                        <td>{{ $usuario->ativo ? 'Ativo' : 'Inativo' }}</td>
                        <td>
                            <div class="icones">
                                <a class="icone" href="{{ route('usuarios.editar', $usuario) }}" title="Editar">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                    <span class="sr">Editar {{ $usuario->name }}</span>
                                </a>
                                <form method="post" action="{{ route('usuarios.link', $usuario) }}">
                                    @csrf
                                    <button type="submit" class="icone" title="Enviar link de senha">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                                        <span class="sr">Enviar link de senha para {{ $usuario->name }}</span>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">Nenhum usuário cadastrado.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
