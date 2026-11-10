<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Card extends Model
{
    protected $table = 'cards';

    protected $fillable = ['column_id', 'user_id', 'title', 'description', 'position'];

    protected $casts = [
        'id' => 'integer',
        'column_id' => 'integer',
        'user_id' => 'integer',
        'position' => 'integer',
    ];

    public function column(): BelongsTo
    {
        return $this->belongsTo(BoardColumn::class, 'column_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function toApi(): array
    {
        $description = $this->description;

        return [
            'id' => (int) $this->getKey(),
            'column_id' => (int) $this->column_id,
            'user_id' => $this->user_id !== null ? (int) $this->user_id : null,
            'title' => (string) $this->title,
            'description' => is_string($description) ? $description : null,
            'position' => (int) $this->position,
            'created_at' => (string) $this->created_at,
            'updated_at' => $this->updated_at !== null ? (string) $this->updated_at : null,
        ];
    }
}
