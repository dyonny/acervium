@extends('layouts.app')

@section('titulo', 'Usuários')

@section('conteudo')
<section class="usuarios" aria-labelledby="titulo-usuarios">
    <h1 id="titulo-usuarios">Usuários</h1>
    <p class="ajuda">
        Lista dos usuários cadastrados no sistema, só para leitura. Nesta etapa não há formulário de criação
        nem de edição: para cadastrar ou alterar um usuário, fale com [CONTATO A DEFINIR].
    </p>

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
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">Nenhum usuário cadastrado.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
