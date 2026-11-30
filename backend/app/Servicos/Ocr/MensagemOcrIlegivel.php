<?php

namespace App\Servicos\Ocr;

use RuntimeException;

/**
 * A fila respondeu, mas a mensagem não é um JSON de resultado. Só este caso vai para a auditoria e deixa a
 * fila seguir. Fila fora do ar (Redis sem conexão) é outra coisa: o comando para sem gravar na auditoria.
 */
class MensagemOcrIlegivel extends RuntimeException
{
}
