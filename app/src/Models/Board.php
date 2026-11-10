<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Board extends Model
{
    protected $table = 'boards';

    protected $fillable = ['group_id', 'user_id', 'title'];

    protected $casts = [
        'id' => 'integer',
        'group_id' => 'integer',
        'user_id' => 'integer',
        'columns_count' => 'integer',
    ];

    public function columns(): HasMany
    {
        return $this->hasMany(BoardColumn::class, 'board_id')->orderBy('position')->orderBy('id');
    }

    public function toApi(): array
    {
        $data = [
            'id' => (int) $this->getKey(),
            'group_id' => $this->group_id !== null ? (int) $this->group_id : null,
            'title' => (string) $this->title,
            'created_at' => (string) $this->created_at,
            'updated_at' => $this->updated_at !== null ? (string) $this->updated_at : null,
        ];

        if (array_key_exists('columns_count', $this->attributes)) {
            $data['columns_count'] = (int) $this->attributes['columns_count'];
        }

        return $data;
    }
}
