<?php

namespace App\Exceptions;

use DomainException;

/**
 * Violação de uma regra de negócio com efeito legal (especificação, seção 10):
 * contagem de folhas divergente, metadado do Decreto vazio, volume certificado alterado,
 * descarte de documento permanente, modo de separação trocado depois da abertura etc.
 * A mensagem é escrita para o usuário final, em português.
 */
class RegraArquivistica extends DomainException
{
}
