<?php

namespace App\Models;

use App\Models\Concerns\WorkspaceScoped;
use Illuminate\Database\Eloquent\Model;

class SystemSetting extends Model
{
    use WorkspaceScoped;

    protected $fillable = ['workspace_id', 'key', 'value'];
}
