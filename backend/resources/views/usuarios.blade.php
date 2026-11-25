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
                            <a href="{{ route('usuarios.editar', $usuario) }}">Editar<span class="sr"> {{ $usuario->name }}</span></a>
                            <form method="post" action="{{ route('usuarios.link', $usuario) }}" class="em-linha">
                                @csrf
                                <button type="submit" class="botao secundario">Enviar link de senha<span class="sr"> para {{ $usuario->name }}</span></button>
                            </form>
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
