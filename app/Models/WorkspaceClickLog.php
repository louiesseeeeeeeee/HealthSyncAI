<?php

namespace App\Models;


use App\Models\Concerns\BelongsToCampus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkspaceClickLog extends Model
{
    
    use BelongsToCampus;

    public string $campusScopeRelation = 'user';
protected $fillable = [
        'user_id',
        'role',
        'campus',
        'action_type',
        'element_label',
        'page_url',
        'metadata',
    ];

    protected $casts = [
        'metadata' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
