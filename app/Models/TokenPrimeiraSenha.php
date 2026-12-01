<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Link de primeira senha do admin (S-21). Guarda só o hash do token.
 */
class TokenPrimeiraSenha extends Model
{
    protected $table = 'tokens_primeira_senha';

    protected $fillable = ['user_id', 'token_hash', 'expira_em', 'usado_em'];

    protected function casts(): array
    {
        return [
            'expira_em' => 'datetime',
            'usado_em' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
