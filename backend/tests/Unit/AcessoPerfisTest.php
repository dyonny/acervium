<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\Acesso;
use Tests\TestCase;

/** Regra de perfis sem banco: a configuração e os níveis que cada perfil recebe. Sobe a aplicação para ler config/acervium.php. */
class AcessoPerfisTest extends TestCase
{
    private function usuario(string $perfil, bool $ativo = true): User
    {
        $usuario = new User(['perfil' => $perfil]);
        $usuario->ativo = $ativo;

        return $usuario;
    }

    public function test_cada_perfil_recebe_exatamente_os_niveis_da_matriz(): void
    {
        $this->assertSame(['publico', 'restrito', 'sigiloso'], Acesso::niveisDo($this->usuario('gestora')));
        $this->assertSame(['publico', 'restrito'], Acesso::niveisDo($this->usuario('comissao')));
        $this->assertSame(['publico', 'restrito'], Acesso::niveisDo($this->usuario('consulta')));
        $this->assertSame(['publico'], Acesso::niveisDo($this->usuario('ouvidoria')));
    }

    public function test_operador_ve_apenas_publico(): void
    {
        $this->assertSame(['publico'], Acesso::niveisDo($this->usuario('operador')));
        $this->assertSame('Operador de digitalização', config('acervium.perfis.operador.papel'));
    }

    public function test_auditor_ve_apenas_publico(): void
    {
        $this->assertSame(['publico'], Acesso::niveisDo($this->usuario('auditor')));
        $this->assertSame('Auditor externo', config('acervium.perfis.auditor.papel'));
    }

    public function test_operador_e_auditor_inativos_nao_recebem_nenhum_nivel(): void
    {
        $this->assertSame([], Acesso::niveisDo($this->usuario('operador', false)));
        $this->assertSame([], Acesso::niveisDo($this->usuario('auditor', false)));
    }

    public function test_perfil_desconhecido_nao_recebe_nenhum_nivel(): void
    {
        $this->assertSame([], Acesso::niveisDo($this->usuario('inventado')));
    }

    public function test_usuario_inativo_nao_recebe_nenhum_nivel_mesmo_sendo_gestora(): void
    {
        $this->assertSame([], Acesso::niveisDo($this->usuario('gestora', false)));
    }
}
