<?php

namespace Tests\Feature;

use App\Models\Classe;
use App\Models\Fundo;
use App\Models\Orgao;
use App\Models\User;
use App\Support\SegundoFator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\AcervoDeDemonstracao;
use Tests\TestCase;

/** Estrutura do acervo: fundos e plano de classificação (cadastro, edição e importação da planilha). */
class EstruturaAcervoTest extends TestCase
{
    use AcervoDeDemonstracao;
    use RefreshDatabase;

    private User $admin;

    private Orgao $ros;

    protected function setUp(): void
    {
        parent::setUp();
        $this->semearAcervo();
        $this->admin = $this->usuario('admin');
        $this->ros = Orgao::query()->where('sigla', 'ROS')->firstOrFail();
    }

    private function como(User $u): self
    {
        return $this->actingAs($u)->withSession([SegundoFator::SESSAO => ['id' => $u->id, 'em' => time()]]);
    }

    public function test_admin_cadastra_fundo_e_operador_nao_ve_a_tela(): void
    {
        $this->como($this->admin)->get('/acervo/estrutura')->assertOk()->assertSee('Plano de classificação');
        $this->como($this->admin)->post('/acervo/estrutura/fundos', ['sigla' => 'ijk', 'nome' => 'Instituto de Teste'])->assertSessionHasNoErrors();
        $this->assertTrue(Fundo::query()->where('orgao_id', $this->ros->id)->where('sigla', 'IJK')->exists());

        $this->como($this->usuario('operador'))->get('/acervo/estrutura')->assertForbidden();
    }

    public function test_cadastra_classe_com_superior(): void
    {
        $this->como($this->admin)->post('/acervo/estrutura/classes', ['codigo' => '900', 'nome' => 'Atividades de teste', 'destinacao' => 'guarda_permanente'])->assertSessionHasNoErrors();
        $this->como($this->admin)->post('/acervo/estrutura/classes', ['codigo' => '900.1', 'nome' => 'Subclasse', 'pai' => '900', 'prazo_corrente_anos' => 5, 'prazo_intermediario_anos' => 10, 'destinacao' => 'eliminacao'])->assertSessionHasNoErrors();

        $filha = Classe::query()->where('orgao_id', $this->ros->id)->where('codigo', '900.1')->firstOrFail();
        $this->assertSame('900', $filha->pai->codigo);
    }

    public function test_importa_planilha_e_recusa_toda_se_houver_erro(): void
    {
        $boa = "codigo;nome;pai;corrente;intermediario;evento;prazo;destinacao;historico\n"
            ."800.1;Filha;800;2;3;;;eliminação;não\n800;Mãe;;;;;Permanente;guarda permanente;sim\n";
        $this->como($this->admin)->post('/acervo/estrutura/classes/importar', ['planilha' => UploadedFile::fake()->createWithContent('tabela.csv', $boa)])
            ->assertSessionHasNoErrors();
        $this->assertSame('800', Classe::query()->where('orgao_id', $this->ros->id)->where('codigo', '800.1')->firstOrFail()->pai->codigo);

        $ruim = "codigo;nome;destinacao\n700;Boa;eliminacao\n701;Ruim;talvez\n";
        $this->como($this->admin)->post('/acervo/estrutura/classes/importar', ['planilha' => UploadedFile::fake()->createWithContent('ruim.csv', $ruim)])
            ->assertSessionHasErrors('planilha');
        $this->assertFalse(Classe::query()->where('orgao_id', $this->ros->id)->where('codigo', '700')->exists(), 'Tudo ou nada.');
    }

    public function test_classe_em_uso_so_muda_o_nome(): void
    {
        $usada = Classe::query()->where('orgao_id', $this->ros->id)->whereHas('dossies')->firstOrFail();
        $destinacao = $usada->destinacao;

        $this->como($this->admin)->put(route('estrutura.classe.atualizar', $usada), ['nome' => 'Nome novo', 'destinacao' => $destinacao === 'eliminacao' ? 'guarda_permanente' : 'eliminacao'])
            ->assertSessionHasNoErrors();
        $usada->refresh();
        $this->assertSame('Nome novo', $usada->nome);
        $this->assertSame($destinacao, $usada->destinacao);
    }
}
