<?php

namespace Database\Seeders;

use App\Models\Caixa;
use App\Models\Classe;
use App\Models\Lote;
use App\Models\Dossie;
use App\Models\Fundo;
use App\Models\Orgao;
use App\Models\Pagina;
use App\Models\Peca;
use App\Models\Serie;
use App\Models\Volume;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Processos FICTÍCIOS de demonstração, os mesmos do protótipo (Tela do Processo, busca e conferência):
 * dossiê › volumes › peças › páginas. A numeração segue o papel; verso em branco a cada 5 folhas (sem imagem),
 * verso escrito a cada 9 e plantas a 600 dpi na posição original. Volumes certificados vêm com os 13
 * metadados do Decreto e um hash de demonstração; os em conferência ficam sem hash.
 */
class DossiesSeeder extends Seeder
{
    /** [código, número, sigla da secretaria, classe, sigilo, dado pessoal, interessado, assunto, ano, volumes] */
    public const PROCESSOS = [
        ['PA-0123-2014', '0123/2014', 'SEMECT', '030.2', 'restrito', false, 'Construtora Fictícia Norte Ltda.', 'Reforma da Escola Municipal Dom Pedro II', 2014, [
            [1, 1, 230, 230, 'certificado', 'Ana Pereira', [['Autuação', 1, 1], ['Requerimento da secretaria', 2, 4], ['Projeto básico', 5, 38], ['Planta baixa da escola', 39, 39, 'planta'], ['Parecer jurídico', 40, 47], ['Edital de licitação', 48, 110], ['Propostas recebidas', 111, 200], ['Ata de julgamento', 201, 230]]],
            [2, 231, 430, 200, 'certificado', 'Ana Pereira', [['Contrato nº 14/2014', 231, 260], ['Ordens de serviço', 261, 300], ['Medições da obra', 301, 420], ['Termo de recebimento definitivo', 421, 430]]],
        ]],
        ['PA-0310-2017', '0310/2017', 'SEFIN', '030.2', 'restrito', false, 'Distribuidora Fictícia de Alimentos Ltda.', 'Contratação de merenda escolar', 2017, [
            [1, 1, 150, 150, 'certificado', 'Rita Moraes', [['Autuação', 1, 1], ['Termo de referência', 2, 20], ['Pesquisa de preços', 21, 45], ['Parecer jurídico', 46, 52], ['Contrato nº 31/2017', 53, 80], ['Notas fiscais e atestos', 81, 150]]],
        ]],
        ['PA-0458-2019', '0458/2019', 'SEINFRA', '040.3', 'publico', false, 'José Fictício Ribeiro', 'Alvará de construção residencial, Rua das Palmeiras', 2019, [
            [1, 1, 86, 85, 'em_conferencia', 'Ana Pereira', [['Requerimento', 1, 3], ['Documentos do imóvel', 4, 20], ['Planta de situação', 21, 21, 'planta'], ['Planta baixa', 22, 22, 'planta'], ['Memorial descritivo', 23, 40], ['Parecer técnico', 41, 60], ['Alvará expedido', 61, 86]]],
        ]],
        ['PA-0077-2012', '0077/2012', 'SEMAD', '020.1', 'sigiloso', true, 'Servidor fictício, matrícula 0000', 'Processo administrativo disciplinar', 2012, [
            [1, 1, 120, 120, 'certificado', 'Rita Moraes', [['Portaria de instauração', 1, 2], ['Termos de depoimento', 3, 60], ['Relatório da comissão', 61, 100], ['Decisão', 101, 120]]],
        ]],
        ['PA-0512-2020', '0512/2020', 'SEMAS', '060.3', 'restrito', true, 'Ana Fictícia dos Santos', 'Concessão de benefício eventual', 2020, [
            [1, 1, 40, 40, 'em_conferencia', 'Davi Lima', [['Requerimento', 1, 2], ['Documentos pessoais', 3, 15], ['Parecer social', 16, 30], ['Decisão', 31, 40]]],
        ]],
    ];

    /** Estações fictícias, as mesmas do protótipo. */
    public const ESTACOES = ['Estação de digitalização 1', 'Estação de digitalização 2', 'Estação offline (Saúde)'];

    public function run(): void
    {
        $orgao = Orgao::query()->where('sigla', 'ROS')->firstOrFail();
        $fundos = Fundo::query()->where('orgao_id', $orgao->id)->get()->keyBy('sigla');

        foreach (self::PROCESSOS as [$codigo, $numero, $sigla, $codClasse, $sigilo, $pii, $interessado, $assunto, $ano, $volumes]) {
            $classe = Classe::query()->where('codigo', $codClasse)
                ->where(fn ($q) => $q->whereNull('orgao_id')->orWhere('orgao_id', $orgao->id))->firstOrFail();
            $fundo = $fundos[$sigla];

            $dossie = Dossie::query()->updateOrCreate(['codigo' => $codigo], [
                'orgao_id' => $orgao->id, 'fundo_id' => $fundo->id, 'classe_id' => $classe->id,
                'natureza' => 'processo', 'numero' => $numero, 'ano' => $ano,
                'interessado' => $interessado, 'assunto' => $assunto, 'sigilo' => $sigilo,
                'contem_dado_pessoal' => $pii, 'contem_dado_saude' => false, 'legal_hold' => false,
            ]);
            if ($dossie->volumes()->exists()) {
                continue; // já semeado: volumes certificados não podem ser recriados
            }

            // Caixa com endereço físico e o lote que digitalizou o processo (seção 13, itens 4 e 6).
            $ordem = array_search($codigo, array_column(self::PROCESSOS, 0), true);
            $caixa = Caixa::query()->updateOrCreate(['codigo' => 'CX-'.$codigo], [
                'serie_id' => Serie::query()->where('fundo_id', $fundo->id)->value('id'),
                'orgao_id' => $orgao->id, 'fundo_id' => $fundo->id, 'codigo_qr' => 'cx:CX-'.$codigo, 'situacao' => 'no_arquivo',
                'deposito' => 'Arquivo Público Municipal, Depósito 1', 'estante' => 'E'.($ordem + 1), 'prateleira' => 'P'.(($ordem % 3) + 1), 'posicao' => (string) ($ordem * 2 + 1),
            ]);
            $dossie->update(['caixa_id' => $caixa->id]);
            $inicio = Carbon::parse('2026-10-'.str_pad((string) (6 + $ordem), 2, '0', STR_PAD_LEFT).' 08:00');
            $lote = Lote::query()->updateOrCreate(['codigo' => sprintf('LT-2026-%04d', $ordem + 1)], [
                'caixa_id' => $caixa->id, 'estacao' => self::ESTACOES[$ordem % count(self::ESTACOES)], 'modo_separacao' => 'separadores',
                'fundo_id' => $fundo->id, 'classe_id' => $classe->id, 'ano_inicial' => $ano, 'ano_final' => $ano, 'status' => 'encerrado',
                'paginas' => array_sum(array_map(fn ($v) => $v[3], $volumes)), 'aberto_em' => $inicio, 'encerrado_em' => $inicio->copy()->addMinutes(45 + 20 * count($volumes)),
            ]);

            foreach ($volumes as [$n, $de, $ate, $lidas, $status, $resp, $pecas]) {
                $certificado = $status === 'certificado';
                $temPlanta = collect($pecas)->contains(fn ($p) => ($p[3] ?? null) === 'planta');
                $volume = Volume::query()->create([
                    'dossie_id' => $dossie->id, 'numero_volume' => $n, 'lote_id' => $lote->id,
                    'folha_inicial' => $de, 'folha_final' => $ate, 'folhas_declaradas' => $ate - $de + 1, 'folhas_lidas' => $lidas,
                    'status' => 'capturado',
                    'meta_assunto' => $assunto, 'meta_autor' => $fundo->nome,
                    'meta_data_digitalizacao' => Carbon::parse('2026-10-14'), 'meta_local_digitalizacao' => 'Arquivo Público Municipal de Rosário – MA',
                    'meta_identificador' => 'ROS-'.$codigo.'-V'.$n, 'meta_responsavel_digitalizacao' => $resp,
                    'meta_titulo' => 'Processo '.$numero.', volume '.$n, 'meta_tipo_documental' => 'Processo administrativo',
                    'meta_classe' => $classe->rotulo(), 'meta_data_producao_original' => (string) $ano,
                    'meta_destinacao_prevista' => $classe->permanente() ? 'Guarda permanente' : 'Eliminação',
                    'meta_genero' => $temPlanta ? 'Textual e cartográfico' : 'Textual', 'meta_prazo_guarda' => $classe->prazoGuarda(),
                    'ocr_motor' => 'OCRmyPDF 16 + Tesseract 5 (demonstração)', 'ocr_idioma' => 'por', 'ocr_em' => Carbon::parse('2026-10-14'),
                ]);

                foreach ($pecas as $p) {
                    Peca::query()->create(['volume_id' => $volume->id, 'titulo' => $p[0], 'pagina_inicial' => $p[1], 'pagina_final' => $p[2], 'origem' => 'separador']);
                }
                foreach (array_chunk($this->paginas($volume, $numero, $assunto, $interessado, $pecas, $de, $de + $lidas - 1), 200) as $bloco) {
                    Pagina::query()->insert($bloco);
                }

                if ($certificado) {
                    $hash = hash('sha256', 'demonstracao:'.$codigo.':'.$n);
                    $volume->forceFill([
                        'hash_sha256' => $hash, 'status' => 'certificado', 'certificado_em' => Carbon::parse('2026-10-20'),
                        'carimbo_tempo' => Carbon::parse('2026-10-20'), 'caminho_objeto' => 'bruto/'.$codigo.'/volume-'.$n.'.pdf', 'caminho_pdfa' => 'acervo/'.$codigo.'/volume-'.$n.'.pdf',
                        'assinatura_info' => ['tipo' => 'demonstração', 'observacao' => 'Assinatura fictícia de dados de demonstração'],
                    ])->save();
                } else {
                    $volume->update(['status' => $status]);
                }
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function paginas(Volume $volume, string $numero, string $assunto, string $interessado, array $pecas, int $de, int $ultima): array
    {
        $linhas = [];
        $ordem = 0;
        $agora = now();
        for ($f = $de; $f <= $ultima; $f++) {
            $peca = collect($pecas)->first(fn ($p) => $f >= $p[1] && $f <= $p[2]) ?? ['', 0, 0];
            $planta = ($peca[3] ?? null) === 'planta';
            $ordem++;
            $linhas[] = ['volume_id' => $volume->id, 'ordem_no_pdf' => $ordem, 'numero_folha' => $f, 'lado' => 'frente', 'verso_em_branco' => false,
                'texto_ocr' => $planta ? null : "{$peca[0]}. Processo {$numero}: {$assunto}. Interessado: {$interessado}. Folha {$f}.",
                'confianca_ocr' => $planta ? null : (86 + ($f * 37) % 13) / 100, 'perfil_imagem' => $planta ? 'planta' : 'txt-pb',
                'created_at' => $agora, 'updated_at' => $agora];
            if ($planta) {
                continue;
            }
            if ($f % 9 === 0) {
                $ordem++;
                $linhas[] = ['volume_id' => $volume->id, 'ordem_no_pdf' => $ordem, 'numero_folha' => $f, 'lado' => 'verso', 'verso_em_branco' => false,
                    'texto_ocr' => "{$peca[0]} (continuação). Processo {$numero}. Folha {$f}, verso.", 'confianca_ocr' => 0.9, 'perfil_imagem' => 'txt-pb',
                    'created_at' => $agora, 'updated_at' => $agora];
            } elseif ($f % 5 === 0) {
                $linhas[] = ['volume_id' => $volume->id, 'ordem_no_pdf' => null, 'numero_folha' => $f, 'lado' => 'verso', 'verso_em_branco' => true,
                    'texto_ocr' => null, 'confianca_ocr' => null, 'perfil_imagem' => null, 'created_at' => $agora, 'updated_at' => $agora];
            }
        }

        return $linhas;
    }
}
