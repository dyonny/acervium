<?php

namespace Database\Seeders;

use App\Models\Fundo;
use App\Models\Orgao;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Um usuário por perfil, todos fictícios. As senhas são geradas a cada execução e
 * gravadas num arquivo local ignorado pelo Git, para ninguém depender de senha padrão.
 */
class UsuariosSeeder extends Seeder
{
    public const ARQUIVO_CREDENCIAIS = 'demonstracao-credenciais.txt';

    public function run(): void
    {
        $orgao = Orgao::query()->where('sigla', 'ROS')->firstOrFail();
        $finanças = Fundo::query()->where('sigla', 'SEFIN')->firstOrFail();

        $usuarios = [
            ['gestora@rosario.exemplo.gov.br', 'Rita Moraes', 'gestora', null],
            ['comissao@rosario.exemplo.gov.br', 'Carlos Mendes', 'comissao', null],
            ['consulta@rosario.exemplo.gov.br', 'João Sousa', 'consulta', $finanças->id],
            ['ouvidoria@rosario.exemplo.gov.br', 'Márcia Lopes', 'ouvidoria', null],
        ];

        $linhas = [];

        foreach ($usuarios as [$email, $nome, $perfil, $fundoId]) {
            $senha = Str::password(16, symbols: false);

            User::query()->updateOrCreate(
                ['email' => $email],
                [
                    'name' => $nome,
                    'password' => $senha,
                    'orgao_id' => $orgao->id,
                    'perfil' => $perfil,
                    'fundo_id' => $fundoId,
                    'ativo' => true,
                ]
            );

            $linhas[] = sprintf('%-10s %-34s %s', $perfil, $email, $senha);
        }

        $caminho = storage_path('app/'.self::ARQUIVO_CREDENCIAIS);
        File::ensureDirectoryExists(dirname($caminho));
        File::put($caminho, "Credenciais de DEMONSTRAÇÃO (dados fictícios). Não use em produção.\n\n".implode("\n", $linhas)."\n");
    }
}
