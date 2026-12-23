<?php

namespace Tests\Feature;

use App\Models\AssinaturaVolume;
use App\Models\Auditoria;
use App\Models\User;
use App\Servicos\Assinatura\GeradorPdfAssinado;
use App\Servicos\Assinatura\GeradorPdfAssinadoPython;
use App\Support\SegundoFator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Symfony\Component\Process\Process;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/** Assinatura por toque: desenho + senha geram uma versão assinada; o PDF certificado não muda; conferência pública pelo código. */
class AssinaturaToqueTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    private const PDF = 'acervo/PA-0123-2014/volume-1.pdf';

    /** Dados que o gerador recebeu em cada chamada (gerador de mentira, sem Python). */
    public static array $chamadas = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        Storage::fake('local');
        Storage::disk('local')->put(self::PDF, "%PDF-1.7 original\n");
        self::$chamadas = [];
        $this->app->instance(GeradorPdfAssinado::class, new class implements GeradorPdfAssinado {
            public function gerar(string $entrada, string $saida, array $dados): array
            {
                AssinaturaToqueTest::$chamadas[] = $dados;
                @mkdir(dirname($saida), 0777, true);
                file_put_contents($saida, file_get_contents($entrada).'%% folha com '.count($dados['assinaturas'])." assinatura(s)\n");

                return ['paginas' => 99, 'paginas_folha' => 1];
            }
        });
    }

    private function como(User $u): self
    {
        return $this->actingAs($u)->withSession([SegundoFator::SESSAO => ['id' => $u->id, 'em' => time()]]);
    }

    /** PNG de verdade, do tamanho do quadro do leitor, com um risco. */
    private function desenho(int $largura = 900, int $altura = 300): string
    {
        $img = imagecreatetruecolor($largura, $altura);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imageline($img, 20, (int) ($altura / 2), $largura - 20, (int) ($altura / 3), imagecolorallocate($img, 10, 40, 70));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    private function assinar(User $u, array $dados = [], string $codigo = 'PA-0123-2014', int $volume = 1)
    {
        return $this->como($u)->post(route('leitor.assinar', [$codigo, $volume]), $dados + ['desenho' => $this->desenho(), 'senha' => 'password']);
    }

    private function cancelar(User $u, AssinaturaVolume $a, array $dados = [])
    {
        return $this->como($u)->post(route('leitor.assinatura.cancelar', ['PA-0123-2014', 1, $a->id]), $dados + ['motivo' => 'Assinatura feita para teste', 'senha_cancelar' => 'password']);
    }

    public function test_quem_assinou_cancela_e_pode_assinar_de_novo(): void
    {
        $gestora = $this->usuario('gestora');
        $this->assinar($gestora)->assertSessionHasNoErrors();
        $primeira = AssinaturaVolume::query()->sole();

        $this->cancelar($gestora, $primeira)->assertSessionHasNoErrors()->assertSessionHas('status');
        $primeira->refresh();
        $this->assertTrue($primeira->cancelada());
        $this->assertSame($gestora->id, $primeira->cancelada_por);
        $this->assertSame('Assinatura feita para teste', $primeira->motivo_cancelamento);
        Storage::disk('local')->assertExists([$primeira->caminho_imagem, $primeira->caminho_pdf]);
        $this->assertSame(1, Auditoria::query()->where('acao', 'assinatura.cancelada')->count());

        // Sem assinatura ativa, a tela volta ao original certificado e oferece assinar de novo.
        $this->como($gestora)->get(route('leitor', 'PA-0123-2014'))->assertOk()
            ->assertSee(route('leitor.pdf', ['PA-0123-2014', 1]).'#page=1', false)->assertDontSee('Versão assinada')
            ->assertSee('Assinaturas canceladas (1)')->assertSee('Motivo: Assinatura feita para teste')->assertSee('Assinar este volume');
        $this->como($gestora)->get(route('leitor.assinado', ['PA-0123-2014', 1]))->assertNotFound();

        $this->assinar($gestora)->assertSessionHasNoErrors();
        $nova = AssinaturaVolume::query()->ativas()->sole();
        $this->assertNotSame($primeira->id, $nova->id);
        $this->assertCount(1, self::$chamadas[1]['assinaturas'], 'a versão nova não leva a assinatura cancelada');
        $this->assertStringEndsWith('-assinado-2.pdf', $nova->caminho_pdf);

        // A conferência pelo QR da versão antiga mostra o cancelamento.
        auth()->logout();
        $this->get(route('assinatura.verificar', $primeira->codigo))->assertOk()
            ->assertSee('Assinatura cancelada')->assertSee('Motivo: Assinatura feita para teste')->assertDontSee('Assinatura válida');
        $this->get(route('assinatura.verificar', $nova->codigo))->assertOk()->assertSee('Assinatura válida');
    }

    public function test_gestora_e_admin_cancelam_a_de_outra_pessoa_e_os_demais_nao(): void
    {
        $gestora = $this->usuario('gestora');
        $comissao = $this->usuario('comissao');
        $this->assinar($gestora)->assertSessionHasNoErrors();
        $a = AssinaturaVolume::query()->sole();

        $this->como($comissao)->get(route('leitor', 'PA-0123-2014'))->assertOk()->assertDontSee('Cancelar assinatura');
        $this->cancelar($comissao, $a)->assertSessionHasErrors(['assinatura' => 'Só quem assinou, a gestora ou o administrador podem cancelar esta assinatura.']);
        $this->assertFalse($a->refresh()->cancelada());

        $admin = $this->usuario('admin');
        $this->como($admin)->get(route('leitor', 'PA-0123-2014'))->assertOk()->assertSee('Cancelar a assinatura de '.$gestora->name);
        $this->cancelar($admin, $a)->assertSessionHasNoErrors();
        $this->assertSame($admin->id, $a->refresh()->cancelada_por);
    }

    public function test_cancelar_exige_senha_e_motivo_e_so_uma_vez(): void
    {
        $gestora = $this->usuario('gestora');
        $this->assinar($gestora)->assertSessionHasNoErrors();
        $a = AssinaturaVolume::query()->sole();

        $this->cancelar($gestora, $a, ['senha_cancelar' => 'errada'])->assertSessionHasErrors('assinatura');
        $this->cancelar($gestora, $a, ['motivo' => ''])->assertSessionHasErrors('motivo');
        $this->assertFalse($a->refresh()->cancelada());

        $this->cancelar($gestora, $a)->assertSessionHasNoErrors();
        $this->cancelar($gestora, $a, ['motivo' => 'De novo, outro motivo'])->assertSessionHasErrors(['assinatura' => 'Esta assinatura já foi cancelada.']);
        $this->assertSame('Assinatura feita para teste', $a->refresh()->motivo_cancelamento);

        // Cancelada, continua imutável: nem o motivo muda, nem dá para apagar.
        $this->expectException(LogicException::class);
        $a->update(['motivo_cancelamento' => 'Outro']);
    }

    public function test_versao_mais_nova_com_assinatura_cancelada_depois_avisa_na_tela_e_na_conferencia(): void
    {
        $gestora = $this->usuario('gestora');
        $admin = $this->usuario('admin');
        $this->assinar($gestora)->assertSessionHasNoErrors();
        $this->assinar($admin)->assertSessionHasNoErrors();
        [$daGestora, $doAdmin] = AssinaturaVolume::query()->orderBy('id')->get()->all();

        $this->travel(5)->minutes();
        $this->cancelar($gestora, $daGestora)->assertSessionHasNoErrors();

        $this->como($admin)->get(route('leitor', 'PA-0123-2014'))->assertOk()
            ->assertSee(route('leitor.assinado', ['PA-0123-2014', 1]).'#page=1', false)
            ->assertSee('Esta versão ainda traz, na folha de assinaturas, a assinatura cancelada de')->assertSee($gestora->name);
        auth()->logout();
        $this->get(route('assinatura.verificar', $doAdmin->codigo))->assertOk()
            ->assertSee('Assinatura válida')->assertSee($gestora->name)->assertSee('CANCELADA em');
    }

    public function test_assina_gera_versao_assinada_e_mantem_o_original(): void
    {
        $gestora = $this->usuario('gestora');
        $hashOriginal = hash('sha256', Storage::disk('local')->get(self::PDF));

        $this->como($gestora)->get(route('leitor', 'PA-0123-2014'))->assertOk()
            ->assertSee('Nenhuma assinatura neste volume.')->assertSee('Assinar este volume')->assertSee('js/assinatura.js', false);

        $this->assinar($gestora)->assertRedirect(route('leitor', ['codigo' => 'PA-0123-2014', 'volume' => 1]))->assertSessionHasNoErrors();

        $a = AssinaturaVolume::query()->sole();
        $this->assertSame($gestora->id, $a->usuario_id);
        $this->assertSame('Gestora de arquivo', $a->papel);
        $this->assertSame(40, strlen($a->codigo));
        $this->assertSame($hashOriginal, $a->hash_base);
        $this->assertSame($hashOriginal, hash('sha256', Storage::disk('local')->get(self::PDF)), 'o PDF certificado não pode mudar');
        Storage::disk('local')->assertExists([$a->caminho_imagem, $a->caminho_pdf]);
        $this->assertSame($a->hash_pdf, hash('sha256', Storage::disk('local')->get($a->caminho_pdf)));
        $this->assertSame(route('assinatura.verificar', $a->codigo), self::$chamadas[0]['url_verificacao']);
        $this->assertSame('PLATAFORMA ACERVIUM, OPERADA POR EVORIUN CAPACITAÇÃO E SOLUÇÕES DIGITAIS LTDA., CNPJ XX.XXX.XXX/XXXX-XX', self::$chamadas[0]['plataforma']);
        $this->assertSame(1, Auditoria::query()->where('acao', 'volume.assinado')->where('alvo', 'volume:'.$a->volume_id)->count());

        $this->como($gestora)->get(route('leitor', 'PA-0123-2014'))->assertOk()
            ->assertSee($gestora->name)->assertSee('Baixar versão assinada')->assertDontSee('Assinar este volume');
        $resposta = $this->como($gestora)->get(route('leitor.assinado', ['PA-0123-2014', 1]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('1 assinatura(s)', $resposta->streamedContent());
        $this->assertSame(1, Auditoria::query()->where('acao', 'volume.pdf_assinado_aberto')->count());
    }

    public function test_leitor_mostra_a_versao_assinada_e_o_original_a_um_clique(): void
    {
        $gestora = $this->usuario('gestora');
        $this->assinar($gestora)->assertSessionHasNoErrors();
        $assinado = route('leitor.assinado', ['PA-0123-2014', 1]);
        $original = route('leitor.pdf', ['PA-0123-2014', 1]);

        // Por padrão, a versão assinada, com a folha de assinaturas como última "folha" da navegação.
        $this->como($gestora)->get(route('leitor', 'PA-0123-2014'))->assertOk()
            ->assertSee($assinado.'#page=1', false)->assertDontSee($original.'#page', false)
            ->assertSee('Versão assinada')->assertSee('Original certificado')->assertSee('Ver a folha de assinaturas')
            ->assertSee('"folha":"assinaturas"', false)->assertSee('"ordem":99', false);
        $this->como($gestora)->get(route('leitor', ['PA-0123-2014', 'folha' => 'assinaturas']))->assertOk()
            ->assertSee($assinado.'#page=99', false)->assertSee('Folha de assinaturas');

        // O original certificado continua a um clique, sem a folha de assinaturas, e a navegação fica nele.
        $this->como($gestora)->get(route('leitor', ['PA-0123-2014', 'versao' => 'original']))->assertOk()
            ->assertSee($original.'#page=1', false)->assertDontSee('"folha":"assinaturas"', false)
            ->assertSee('versao=original', false);

        // A versão assinada abre dentro do leitor (quadro do próprio site), como o PDF original.
        $this->como($gestora)->get($assinado)->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $a = AssinaturaVolume::query()->sole();
        $this->assertSame(99, $a->paginas_pdf);
        $this->assertSame(1, $a->paginas_folha);
    }

    public function test_segunda_pessoa_gera_versao_com_as_duas_assinaturas(): void
    {
        $this->assinar($this->usuario('gestora'))->assertSessionHasNoErrors();
        $this->assinar($this->usuario('admin'))->assertSessionHasNoErrors();

        $this->assertSame(2, AssinaturaVolume::query()->count());
        $this->assertCount(2, self::$chamadas[1]['assinaturas']);
        $ultima = AssinaturaVolume::query()->orderByDesc('id')->first();
        $this->assertStringEndsWith('-assinado-2.pdf', $ultima->caminho_pdf);
        $this->assertStringContainsString('2 assinatura(s)', $this->como($this->usuario('gestora'))->get(route('leitor.assinado', ['PA-0123-2014', 1]))->streamedContent());
    }

    public function test_senha_errada_nao_assina(): void
    {
        $this->assinar($this->usuario('gestora'), ['senha' => 'errada'])->assertSessionHasErrors('assinatura');
        $this->assertSame(0, AssinaturaVolume::query()->count());
        $this->assertSame([], self::$chamadas);
    }

    public function test_nao_assina_duas_vezes_o_mesmo_volume(): void
    {
        $gestora = $this->usuario('gestora');
        $this->assinar($gestora)->assertSessionHasNoErrors();
        $this->assinar($gestora)->assertSessionHasErrors(['assinatura' => 'Você já assinou este volume.']);
        $this->assertSame(1, AssinaturaVolume::query()->count());
    }

    public function test_desenho_invalido_e_recusado(): void
    {
        $gestora = $this->usuario('gestora');
        $this->assinar($gestora, ['desenho' => 'data:image/png;base64,'.base64_encode('não é png')])->assertSessionHasErrors('assinatura');
        $this->assinar($gestora, ['desenho' => 'data:image/jpeg;base64,AAAA'])->assertSessionHasErrors('assinatura');
        $this->assinar($gestora, ['desenho' => $this->desenho(20, 10)])->assertSessionHasErrors('assinatura');
        $this->assinar($gestora, ['desenho' => ''])->assertSessionHasErrors('desenho');
        $this->assertSame(0, AssinaturaVolume::query()->count());
        $this->assertSame([], Storage::disk('local')->allFiles('assinaturas'));
    }

    public function test_volume_ainda_em_conferencia_nao_pode_ser_assinado(): void
    {
        Storage::disk('local')->put('acervo/PA-0458-2019/volume-1.pdf', "%PDF-1.7\n");
        $gestora = $this->usuario('gestora');
        $this->como($gestora)->get(route('leitor', 'PA-0458-2019'))->assertOk()->assertDontSee('Assinar este volume');
        $this->assinar($gestora, [], 'PA-0458-2019')->assertSessionHasErrors('assinatura');
        $this->assertSame(0, AssinaturaVolume::query()->count());
    }

    public function test_sem_acesso_recebe_404_e_nao_assina(): void
    {
        $this->assinar($this->usuario('consulta'), [], 'PA-0077-2012')->assertNotFound();
        $this->como($this->usuario('consulta'))->get(route('leitor.assinado', ['PA-0077-2012', 1]))->assertNotFound();
        $this->como($this->usuario('gestora'))->get(route('leitor.assinado', ['PA-0123-2014', 1]))->assertNotFound();
        $this->assertSame(0, AssinaturaVolume::query()->count());
    }

    public function test_conferencia_publica_mostra_quem_assinou_sem_o_conteudo(): void
    {
        $gestora = $this->usuario('gestora');
        $this->assinar($gestora)->assertSessionHasNoErrors();
        $a = AssinaturaVolume::query()->sole();

        auth()->logout();
        $this->get(route('assinatura.verificar', $a->codigo))->assertOk()
            ->assertSee('Assinatura válida')->assertSee('PA-0123-2014 · volume 1')->assertSee($gestora->name)
            ->assertSee($a->hash_pdf)->assertSee('PLATAFORMA ACERVIUM, OPERADA POR EVORIUN')->assertDontSee('Reforma da Escola Municipal Dom Pedro II');
        $this->get('/verificar/assinatura/'.str_repeat('x', 40))->assertNotFound();
    }

    public function test_assinatura_registrada_nao_pode_ser_alterada_nem_apagada(): void
    {
        $this->assinar($this->usuario('gestora'))->assertSessionHasNoErrors();
        $a = AssinaturaVolume::query()->sole();

        try {
            $a->update(['nome' => 'Outra pessoa']);
            $this->fail('alterou a assinatura');
        } catch (LogicException) {
        }
        try {
            $a->delete();
            $this->fail('apagou a assinatura');
        } catch (LogicException) {
        }
        $this->assertSame('Gestora de arquivo', AssinaturaVolume::query()->sole()->papel);
    }

    /** O gerador real (Python com pikepdf e reportlab) junta a folha de assinaturas ao PDF. Pula onde não há Python. */
    public function test_gerador_python_acrescenta_a_folha_de_assinaturas(): void
    {
        $python = (string) config('acervium.assinatura.python', 'python3');
        $teste = new Process([$python, '-c', 'import pikepdf, reportlab, PIL']);
        $teste->run();
        if (! $teste->isSuccessful()) {
            $this->markTestSkipped('Python com pikepdf, reportlab e Pillow não disponível aqui.');
        }
        $pasta = sys_get_temp_dir().'/acv-assin-'.bin2hex(random_bytes(4));
        mkdir($pasta);
        try {
            // PDF mínimo de 1 página, feito pelo próprio pikepdf.
            $base = $pasta.'/base.pdf';
            (new Process([$python, '-c', 'import pikepdf,sys; p=pikepdf.new(); p.add_blank_page(); p.save(sys.argv[1])', $base]))->mustRun();
            $png = $pasta.'/a.png';
            file_put_contents($png, base64_decode(substr($this->desenho(), strlen('data:image/png;base64,'))));
            $saida = $pasta.'/assinado.pdf';

            $paginasGeradas = (new GeradorPdfAssinadoPython)->gerar($base, $saida, [
                'documento' => 'PA-0123-2014 · volume 1', 'titulo' => 'Reforma da escola', 'orgao' => 'Órgão de teste',
                'hash_base' => hash_file('sha256', $base), 'url_verificacao' => 'https://exemplo.test/verificar/assinatura/abc',
                'assinaturas' => [['nome' => 'Maria José', 'papel' => 'Gestora de arquivo', 'quando' => '22/12/2026 10:00', 'codigo' => 'abc', 'imagem' => $png]],
            ]);

            $this->assertSame(['paginas' => 2, 'paginas_folha' => 1], $paginasGeradas);
            // A página do documento ganhou o carimbo de assinatura (um XObject "Assin..." desenhado no rodapé).
            $paginas = new Process([$python, '-c', 'import pikepdf,sys; p=pikepdf.open(sys.argv[1]); print(len(p.pages)); print(" ".join(str(k) for k in p.pages[0].resources.get("/XObject", {}).keys()))', $saida]);
            $paginas->mustRun();
            [$total, $objetos] = array_pad(explode("\n", trim($paginas->getOutput())), 2, '');
            $this->assertSame('2', $total);
            $this->assertStringContainsString('/Assin', $objetos);
        } finally {
            array_map('unlink', glob($pasta.'/*') ?: []);
            @rmdir($pasta);
        }
    }
}
