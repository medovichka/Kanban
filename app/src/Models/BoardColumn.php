<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoardColumn extends Model
{
    protected $table = 'columns';

    protected $fillable = ['board_id', 'title', 'position'];

    protected $casts = [
        'id' => 'integer',
        'board_id' => 'integer',
        'position' => 'integer',
    ];

    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class, 'board_id');
    }

    public function toApi(): array
    {
        return [
            'id' => (int) $this->getKey(),
            'board_id' => (int) $this->board_id,
            'title' => (string) $this->title,
            'position' => (int) $this->position,
            'created_at' => (string) $this->created_at,
            'updated_at' => $this->updated_at !== null ? (string) $this->updated_at : null,
        ];
    }
}
