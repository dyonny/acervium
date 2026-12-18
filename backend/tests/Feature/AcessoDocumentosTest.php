<?php

namespace Tests\Feature;

use App\Models\Auditoria;
use App\Models\Caixa;
use App\Models\Documento;
use App\Models\Fundo;
use App\Models\Orgao;
use App\Models\Serie;
use App\Models\TipoDocumental;
use App\Models\User;
use App\Support\Acesso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Matriz de acesso por perfil. Usa um acervo mínimo e controlado, para que cada
 * contagem seja previsível e a falha aponte exatamente a regra quebrada.
 */
class AcessoDocumentosTest extends TestCase
{
    use RefreshDatabase;

    private Fundo $financas;
    private User $gestora;
    private User $comissao;
    private User $consulta;
    private User $ouvidoria;

    /** @var array<string, Documento> */
    private array $docs = [];

    protected function setUp(): void
    {
        parent::setUp();

        $orgao = Orgao::create(['nome' => 'Prefeitura de Teste', 'sigla' => 'TST', 'uf' => 'MA']);
        $this->financas = Fundo::create(['orgao_id' => $orgao->id, 'nome' => 'Finanças', 'sigla' => 'SEFIN', 'nome_curto' => 'Finanças']);
        $saude = Fundo::create(['orgao_id' => $orgao->id, 'nome' => 'Saúde', 'sigla' => 'SEMUS', 'nome_curto' => 'Saúde']);

        $tipoPublico = TipoDocumental::create($this->tipo('PO', 'publico'));
        $tipoRestrito = TipoDocumental::create($this->tipo('FP', 'restrito', true));
        $tipoSigiloso = TipoDocumental::create($this->tipo('PR', 'sigiloso', true));

        foreach ([[$this->financas, 'f'], [$saude, 's']] as [$fundo, $sufixo]) {
            foreach ([[$tipoPublico, 'publico'], [$tipoRestrito, 'restrito'], [$tipoSigiloso, 'sigiloso']] as [$tipo, $nivel]) {
                $serie = Serie::create(['fundo_id' => $fundo->id, 'tipo_documental_id' => $tipo->id, 'codigo_classe' => 'T']);
                $caixa = Caixa::create(['serie_id' => $serie->id, 'codigo' => "{$fundo->sigla}-{$tipo->codigo}", 'deposito' => 'D', 'estante' => 'E1', 'prateleira' => 'P1']);

                $codigo = 'TST-'.strtoupper($sufixo).'-'.strtoupper($nivel[0]).'01';
                $this->docs["{$sufixo}-{$nivel}"] = Documento::create([
                    'orgao_id' => $orgao->id,
                    'fundo_id' => $fundo->id,
                    'serie_id' => $serie->id,
                    'caixa_id' => $caixa->id,
                    'tipo_documental_id' => $tipo->id,
                    'codigo' => $codigo,
                    'titulo' => "Documento {$sufixo} {$nivel}",
                    'ano' => 2024,
                    'paginas' => 3,
                    'nivel_acesso' => $nivel,
                    'contem_dados_pessoais' => $tipo->contem_dados_pessoais,
                    'situacao' => 'certificado',
                    'hash_sha256' => str_repeat('a', 64),
                ]);
            }
        }

        $this->gestora = $this->usuario('gestora', null);
        $this->comissao = $this->usuario('comissao', null);
        $this->consulta = $this->usuario('consulta', $this->financas->id);
        $this->ouvidoria = $this->usuario('ouvidoria', null);
    }

    /** @return array<string, mixed> */
    private function tipo(string $codigo, string $nivel, bool $pii = false): array
    {
        return [
            'codigo' => $codigo, 'nome' => "Tipo {$codigo}", 'cor' => '#000000', 'classificacao' => 'T',
            'nivel_acesso_padrao' => $nivel, 'contem_dados_pessoais' => $pii,
            'temporalidade' => 'T', 'destinacao' => 'T',
        ];
    }

    private function usuario(string $perfil, ?int $fundoId): User
    {
        $orgaoId = Orgao::query()->value('id');

        return User::create([
            'name' => ucfirst($perfil), 'email' => "{$perfil}@teste.exemplo.gov.br", 'password' => 'senha-de-teste-123',
            'orgao_id' => $orgaoId, 'perfil' => $perfil, 'fundo_id' => $fundoId, 'ativo' => true,
        ]);
    }

    /** @return list<string> */
    private function codigosVisiveis(User $usuario): array
    {
        $codigos = Acesso::aplicar(Documento::query(), $usuario)->pluck('codigo')->all();
        sort($codigos);

        return $codigos;
    }

    /** @param list<string> $codigos @return list<string> */
    private function ordenado(array $codigos): array
    {
        sort($codigos);

        return $codigos;
    }

    public function test_gestora_ve_todos_os_niveis_em_todas_as_secretarias(): void
    {
        $this->assertCount(6, $this->codigosVisiveis($this->gestora));
    }

    public function test_comissao_ve_publico_e_restrito_mas_nao_sigiloso(): void
    {
        $esperado = $this->ordenado([
            $this->docs['f-publico']->codigo, $this->docs['f-restrito']->codigo,
            $this->docs['s-publico']->codigo, $this->docs['s-restrito']->codigo,
        ]);

        $this->assertSame($esperado, $this->codigosVisiveis($this->comissao));
    }

    public function test_consulta_restrita_a_financas_nao_ve_restrito_de_outra_secretaria(): void
    {
        $esperado = $this->ordenado([
            $this->docs['f-publico']->codigo, $this->docs['f-restrito']->codigo, $this->docs['s-publico']->codigo,
        ]);

        $this->assertSame($esperado, $this->codigosVisiveis($this->consulta));
    }

    public function test_ouvidoria_ve_apenas_publico(): void
    {
        $esperado = $this->ordenado([$this->docs['f-publico']->codigo, $this->docs['s-publico']->codigo]);

        $this->assertSame($esperado, $this->codigosVisiveis($this->ouvidoria));
    }

    public function test_usuario_inativo_nao_ve_nada(): void
    {
        $this->consulta->update(['ativo' => false]);

        $this->assertSame([], $this->codigosVisiveis($this->consulta->fresh()));
    }

    public function test_consulta_de_escopo_e_checagem_individual_dao_o_mesmo_resultado(): void
    {
        foreach ([$this->gestora, $this->comissao, $this->consulta, $this->ouvidoria] as $usuario) {
            foreach (Documento::all() as $documento) {
                $porEscopo = Acesso::aplicar(Documento::query()->whereKey($documento->id), $usuario)->exists();
                $this->assertSame(
                    $porEscopo,
                    Acesso::pode($usuario, $documento),
                    "Divergência: perfil {$usuario->perfil}, documento {$documento->codigo}"
                );
            }
        }
    }

    public function test_api_lista_so_o_que_o_perfil_pode_ver(): void
    {
        $resposta = $this->actingAs($this->ouvidoria)->getJson('/api/documentos');

        $resposta->assertOk()->assertJsonPath('total', 2);
        $niveis = collect($resposta->json('itens'))->pluck('nivel_acesso')->unique()->all();
        $this->assertSame(['publico'], $niveis);
    }

    public function test_detalhe_sigiloso_responde_igual_a_documento_inexistente(): void
    {
        $sigiloso = $this->docs['f-sigiloso']->codigo;

        $negado = $this->actingAs($this->comissao)->getJson("/api/documentos/{$sigiloso}");
        $inexistente = $this->actingAs($this->comissao)->getJson('/api/documentos/TST-NAOEXISTE');

        $negado->assertNotFound();
        $inexistente->assertNotFound();
        $this->assertSame($inexistente->getContent(), $negado->getContent());
    }

    public function test_detalhe_permitido_retorna_documento_e_registra_auditoria(): void
    {
        $codigo = $this->docs['f-restrito']->codigo;

        $this->actingAs($this->consulta)->getJson("/api/documentos/{$codigo}")
            ->assertOk()
            ->assertJsonPath('documento.codigo', $codigo);

        $this->assertDatabaseHas('auditoria', ['usuario_id' => $this->consulta->id, 'acao' => 'documento.visualizado', 'alvo' => $codigo]);
    }

    public function test_tentativa_negada_fica_registrada_na_auditoria(): void
    {
        $codigo = $this->docs['s-sigiloso']->codigo;

        $this->actingAs($this->consulta)->getJson("/api/documentos/{$codigo}")->assertNotFound();

        $this->assertDatabaseHas('auditoria', ['usuario_id' => $this->consulta->id, 'acao' => 'documento.negado', 'alvo' => $codigo]);
    }

    public function test_api_exige_sessao(): void
    {
        $this->getJson('/api/documentos')->assertUnauthorized();
        $this->get('/auditoria')->assertRedirect('/entrar?motivo=sessao'); // "/" mostra o site ao visitante
    }

    public function test_busca_por_titulo_e_literal_e_nao_aceita_curinga(): void
    {
        // "%" sozinho seria curinga e casaria tudo. Escapado, não casa nenhum título.
        $this->actingAs($this->gestora)->getJson('/api/documentos?q=%25')
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_cadeia_de_auditoria_fica_integra_e_detecta_alteracao(): void
    {
        $this->actingAs($this->consulta)->getJson('/api/documentos');
        $this->actingAs($this->comissao)->getJson('/api/documentos');

        $this->assertNull(Auditoria::verificarCadeia());

        // Alteração direta no banco, fora do modelo, precisa ser detectada.
        $primeiro = Auditoria::query()->orderBy('id')->value('id');
        DB::table('auditoria')->where('id', $primeiro)->update(['acao' => 'adulterado']);

        $this->assertSame($primeiro, Auditoria::verificarCadeia());
    }

    public function test_auditoria_nao_pode_ser_alterada_pelo_modelo(): void
    {
        $registro = Auditoria::registrar(null, 'teste');

        $this->expectException(\LogicException::class);
        $registro->update(['acao' => 'outro']);
    }

    public function test_login_com_senha_errada_nao_revela_se_o_email_existe(): void
    {
        $existente = $this->post('/entrar', ['email' => $this->consulta->email, 'password' => 'errada']);
        $inexistente = $this->post('/entrar', ['email' => 'nao@existe.gov.br', 'password' => 'errada']);

        $existente->assertSessionHasErrors(['email' => 'Usuário ou senha inválidos.']);
        $inexistente->assertSessionHasErrors(['email' => 'Usuário ou senha inválidos.']);
    }

    public function test_login_tem_limite_de_tentativas(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/entrar', ['email' => 'x@y.gov.br', 'password' => 'errada']);
        }

        $this->post('/entrar', ['email' => 'x@y.gov.br', 'password' => 'errada'])
            ->assertSessionHasErrors(['email' => 'Muitas tentativas. Aguarde um minuto e tente de novo.']);
    }

    public function test_cabecalhos_de_seguranca_estao_presentes(): void
    {
        $resposta = $this->get('/entrar');

        $resposta->assertOk();
        $csp = $resposta->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        // Quadro só do próprio site (Tela cheia contínua); outro site não consegue pôr o sistema num quadro.
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringNotContainsString('frame-ancestors *', $csp);
        $this->assertSame('nosniff', $resposta->headers->get('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $resposta->headers->get('X-Frame-Options'));
    }
}
