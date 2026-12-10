<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class ChatRead extends Model
{
    use BelongsToSchool;

    protected $fillable = ['chat_thread_id', 'user_id', 'last_read_post_id'];
}
