<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class LoginCode extends Model
{
    use BelongsToSchool;

    protected $hidden = ['code_hash'];

    protected $fillable = ['phone', 'code_hash', 'attempts', 'expires_at', 'used_at', 'ip_address'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime'];
    }
}
