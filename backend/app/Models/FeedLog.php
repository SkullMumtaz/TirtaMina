<?php

namespace App\Models;

use Database\Factories\FeedLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeedLog extends Model
{
    /** @use HasFactory<FeedLogFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'pond_id',
        'source',
        'duration_s',
        'est_grams',
        'result',
        'reason',
        'fed_at',
        'command_id',
    ];

    protected function casts(): array
    {
        return [
            'duration_s' => 'integer',
            'est_grams' => 'float',
            'fed_at' => 'datetime',
        ];
    }

    public function pond(): BelongsTo
    {
        return $this->belongsTo(Pond::class);
    }

    public function command(): BelongsTo
    {
        return $this->belongsTo(Command::class);
    }
}
