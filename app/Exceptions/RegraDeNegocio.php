<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Uma regra do escopo impediu a operação. A mensagem é em português e pode
 * ser mostrada diretamente na tela.
 */
class RegraDeNegocio extends RuntimeException {}
